<?php

declare(strict_types=1);

namespace Drupal\Tests\brandhub_sync\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\views\Entity\View;

/**
 * Verifies anonymous listing pages only expose published content.
 *
 * @group brandhub_sync
 */
class BrandhubListingsFunctionalTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'views',
    'taxonomy',
    'media',
    'workflows',
    'content_moderation',
    'brandhub_sync',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'product', 'name' => 'Product']);

    View::create([
      'id' => 'products_listing',
      'label' => 'Products',
      'base_table' => 'node_field_data',
      'base_field' => 'nid',
      'display' => [
        'default' => [
          'id' => 'default',
          'display_title' => 'Default',
          'display_plugin' => 'default',
          'position' => 0,
          'display_options' => [
            'title' => 'Products',
            'access' => [
              'type' => 'perm',
              'options' => ['perm' => 'access content'],
            ],
            'cache' => ['type' => 'tag'],
            'query' => ['type' => 'views_query'],
            'pager' => ['type' => 'none'],
            'style' => ['type' => 'default'],
            'row' => ['type' => 'fields'],
            'fields' => [
              'title' => [
                'id' => 'title',
                'table' => 'node_field_data',
                'field' => 'title',
                'entity_type' => 'node',
                'entity_field' => 'title',
                'plugin_id' => 'field',
              ],
            ],
            'filters' => [
              'status' => [
                'id' => 'status',
                'table' => 'node_field_data',
                'field' => 'status',
                'entity_type' => 'node',
                'entity_field' => 'status',
                'plugin_id' => 'boolean',
                'value' => '1',
                'group' => 1,
              ],
              'type' => [
                'id' => 'type',
                'table' => 'node_field_data',
                'field' => 'type',
                'entity_type' => 'node',
                'entity_field' => 'type',
                'plugin_id' => 'bundle',
                'value' => ['product' => 'product'],
              ],
            ],
          ],
        ],
        'page_1' => [
          'id' => 'page_1',
          'display_title' => 'Page',
          'display_plugin' => 'page',
          'position' => 1,
          'display_options' => [
            'path' => 'products',
          ],
        ],
      ],
    ])->save();

    \Drupal::service('router.builder')->rebuild();
  }

  /**
   * Tests /products renders published items and hides unpublished drafts.
   */
  public function testPublishedProductsAppearInListing(): void {
    $this->drupalCreateNode([
      'type' => 'product',
      'title' => 'Solar Analytics Pro',
      'status' => 1,
    ]);
    $this->drupalCreateNode([
      'type' => 'product',
      'title' => 'Secret Draft Product',
      'status' => 0,
    ]);

    $this->drupalGet('/products');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Solar Analytics Pro');
    $this->assertSession()->pageTextNotContains('Secret Draft Product');
  }

}
