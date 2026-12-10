<?php

declare(strict_types=1);

namespace Drupal\Tests\brandhub_sync\Kernel;

use Drupal\brandhub_sync\Contract\PublisherInterface;
use Drupal\brandhub_sync\Service\FakePublisher;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\user\Entity\User;
use Drupal\workflows\Entity\Workflow;

/**
 * Verifies node mapping, moderation filtering, and resync behavior.
 *
 * @group brandhub_sync
 */
class BrandhubSyncKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'file',
    'image',
    'media',
    'node',
    'taxonomy',
    'workflows',
    'content_moderation',
    'brandhub_sync',
  ];

  /**
   * In-memory publisher fake.
   */
  private FakePublisher $publisher;

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->register('brandhub_sync.fake_publisher', FakePublisher::class)
      ->setPublic(TRUE);
    $container->setAlias(PublisherInterface::class, 'brandhub_sync.fake_publisher')
      ->setPublic(TRUE);
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('content_moderation_state');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'node', 'taxonomy', 'filter', 'workflows', 'content_moderation']);

    $author = User::create(['name' => 'editor1', 'status' => 1]);
    $author->save();

    Vocabulary::create(['vid' => 'product', 'name' => 'Product'])->save();
    Vocabulary::create(['vid' => 'topic', 'name' => 'Topic'])->save();

    foreach (['article' => 'Article', 'product' => 'Product', 'faq' => 'FAQ'] as $id => $label) {
      $type = NodeType::create(['type' => $id, 'name' => $label]);
      $type->save();
      node_add_body_field($type);
    }

    $this->createTextField('field_summary', ['article', 'product', 'faq']);
    $this->createTaxonomyField('field_product', 'product', 1, ['article', 'product', 'faq']);
    $this->createTaxonomyField('field_topics', 'topic', -1, ['article', 'faq']);

    $workflow = Workflow::create([
      'id' => 'editorial',
      'label' => 'Editorial',
      'type' => 'content_moderation',
      'type_settings' => [
        'states' => [
          'draft' => ['label' => 'Draft', 'weight' => -5, 'published' => FALSE, 'default_revision' => FALSE],
          'in_review' => ['label' => 'In review', 'weight' => 0, 'published' => FALSE, 'default_revision' => FALSE],
          'published' => ['label' => 'Published', 'weight' => 5, 'published' => TRUE, 'default_revision' => TRUE],
          'archived' => ['label' => 'Archived', 'weight' => 10, 'published' => FALSE, 'default_revision' => TRUE],
        ],
        'transitions' => [
          'create_new_draft' => [
            'label' => 'Create New Draft',
            'from' => ['draft', 'in_review', 'published'],
            'to' => 'draft',
            'weight' => 0,
          ],
          'submit_for_review' => [
            'label' => 'Submit for Review',
            'from' => ['draft'],
            'to' => 'in_review',
            'weight' => 1,
          ],
          'publish' => [
            'label' => 'Publish',
            'from' => ['draft', 'in_review', 'published'],
            'to' => 'published',
            'weight' => 2,
          ],
          'archive' => [
            'label' => 'Archive',
            'from' => ['published'],
            'to' => 'archived',
            'weight' => 3,
          ],
        ],
        'entity_types' => [
          'node' => ['article', 'product', 'faq'],
        ],
        'default_moderation_state' => 'draft',
      ],
    ]);
    $workflow->save();

    $publisher = $this->container->get('brandhub_sync.fake_publisher');
    assert($publisher instanceof FakePublisher);
    $this->publisher = $publisher;
  }

  /**
   * Tests draft ignoring, publish emission, forward draft safety, and removal.
   */
  public function testModerationLifecycleAndMapping(): void {
    $productTerm = Term::create(['vid' => 'product', 'name' => 'Solar Analytics']);
    $productTerm->save();
    $topicTerm = Term::create(['vid' => 'topic', 'name' => 'Security']);
    $topicTerm->save();

    // 1. Creating a Draft sends nothing.
    $node = Node::create([
      'type' => 'article',
      'title' => 'Securing Solar Analytics',
      'uid' => 1,
      'body' => ['value' => '<p>Follow least privilege <strong>guidelines</strong>.</p>', 'format' => 'plain_text'],
      'field_product' => ['target_id' => $productTerm->id()],
      'field_topics' => [['target_id' => $topicTerm->id()]],
      'moderation_state' => 'draft',
    ]);
    $node->save();
    $this->assertCount(0, $this->publisher->getMessages());

    // 2. Moving to In review sends nothing.
    $node->set('moderation_state', 'in_review');
    $node->save();
    $this->assertCount(0, $this->publisher->getMessages());

    // 3. Publishing emits exactly one normalized published event.
    $node->set('moderation_state', 'published');
    $node->save();
    $messages = $this->publisher->getMessages();
    $this->assertCount(1, $messages);
    $payload = $messages[0];
    $this->assertSame('dr:' . $node->id(), $payload['id']);
    $this->assertSame('drupal', $payload['source']);
    $this->assertSame('article', $payload['type']);
    $this->assertSame('published', $payload['status']);
    $this->assertSame('Solar Analytics', $payload['product']);
    $this->assertSame(['Security'], $payload['tags']);
    $this->assertSame('Follow least privilege guidelines.', $payload['summary']);
    $this->assertNotEmpty($payload['hash']);
    $this->assertSame('1.0', $payload['schemaVersion']);

    // 4. Forward Draft revision on a Published node must NOT emit removed.
    $this->publisher->reset();
    $node->set('title', 'Securing Solar Analytics v2 draft');
    $node->set('moderation_state', 'draft');
    $node->save();
    $this->assertCount(0, $this->publisher->getMessages());

    // 5. Archiving the published node emits a removed event.
    $publishedNode = Node::load($node->id());
    assert($publishedNode instanceof Node);
    $publishedNode->set('moderation_state', 'archived');
    $publishedNode->save();
    $messages = $this->publisher->getMessages();
    $this->assertCount(1, $messages);
    $this->assertSame('removed', $messages[0]['status']);
    $this->assertSame('dr:' . $node->id(), $messages[0]['id']);
  }

  /**
   * Tests deleting a published node emits removed and resync ignores drafts.
   */
  public function testDeleteAndResync(): void {
    $publishedFaq = Node::create([
      'type' => 'faq',
      'title' => 'How often does BrandHub sync?',
      'body' => ['value' => '<p>Within one minute of publishing.</p>'],
      'field_summary' => 'Sync happens in under 60 seconds.',
      'moderation_state' => 'published',
    ]);
    $publishedFaq->save();

    $draftProduct = Node::create([
      'type' => 'product',
      'title' => 'Unpublished Product',
      'moderation_state' => 'draft',
    ]);
    $draftProduct->save();

    // Resync should only send the 1 published FAQ.
    $this->publisher->reset();
    $count = $this->container->get('brandhub_sync.sync_manager')->resyncAll();
    $this->assertSame(1, $count);
    $this->assertCount(1, $this->publisher->getMessages());
    $this->assertSame('Sync happens in under 60 seconds.', $this->publisher->getMessages()[0]['summary']);

    // Deleting a draft sends nothing; deleting a published node sends removed.
    $this->publisher->reset();
    $draftProduct->delete();
    $this->assertCount(0, $this->publisher->getMessages());

    $publishedFaq->delete();
    $this->assertCount(1, $this->publisher->getMessages());
    $this->assertSame('removed', $this->publisher->getMessages()[0]['status']);
  }

  /**
   * Helper to create a plain long text field across bundles.
   *
   * @param string $fieldName
   *   Machine name of the field.
   * @param string[] $bundles
   *   Node bundles to attach the field to.
   */
  private function createTextField(string $fieldName, array $bundles): void {
    FieldStorageConfig::create([
      'field_name' => $fieldName,
      'entity_type' => 'node',
      'type' => 'string_long',
    ])->save();

    foreach ($bundles as $bundle) {
      FieldConfig::create([
        'field_name' => $fieldName,
        'entity_type' => 'node',
        'bundle' => $bundle,
        'label' => $fieldName,
      ])->save();
    }
  }

  /**
   * Helper to create a taxonomy reference field across bundles.
   *
   * @param string $fieldName
   *   Machine name of the field.
   * @param string $vocabulary
   *   Target vocabulary ID.
   * @param int $cardinality
   *   Field cardinality (-1 for unlimited).
   * @param string[] $bundles
   *   Node bundles to attach the field to.
   */
  private function createTaxonomyField(string $fieldName, string $vocabulary, int $cardinality, array $bundles): void {
    FieldStorageConfig::create([
      'field_name' => $fieldName,
      'entity_type' => 'node',
      'type' => 'entity_reference',
      'cardinality' => $cardinality,
      'settings' => ['target_type' => 'taxonomy_term'],
    ])->save();

    foreach ($bundles as $bundle) {
      FieldConfig::create([
        'field_name' => $fieldName,
        'entity_type' => 'node',
        'bundle' => $bundle,
        'label' => $fieldName,
        'settings' => [
          'handler' => 'default:taxonomy_term',
          'handler_settings' => ['target_bundles' => [$vocabulary => $vocabulary]],
        ],
      ])->save();
    }
  }

}
