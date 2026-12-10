<?php

/**
 * @file
 * Idempotent seed script for BrandHub Knowledge Base.
 *
 * Seeds 10 products, 20 articles, and 15 FAQs.
 * Run via: drush php:script scripts/seed-content.php.
 */

declare(strict_types=1);

use Drupal\Core\File\FileSystemInterface;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\search_api\Entity\Index;
use Drupal\taxonomy\Entity\Term;

/**
 * Loads or creates a taxonomy term by name and vocabulary.
 */
function brandhub_seed_term(string $vid, string $name): Term {
  $storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
  $existing = $storage->loadByProperties(['vid' => $vid, 'name' => $name]);
  if ($existing !== []) {
    $term = reset($existing);
    assert($term instanceof Term);
    return $term;
  }

  $term = Term::create(['vid' => $vid, 'name' => $name]);
  $term->save();
  return $term;
}

/**
 * Loads or creates a Media Image entity stored via public:// (S3FS).
 */
function brandhub_seed_media(string $label, int $r, int $g, int $b): Media {
  $storage = \Drupal::entityTypeManager()->getStorage('media');
  $existing = $storage->loadByProperties(['bundle' => 'image', 'name' => $label]);
  if ($existing !== []) {
    $media = reset($existing);
    assert($media instanceof Media);
    return $media;
  }

  $img = imagecreatetruecolor(640, 360);
  $bg = imagecolorallocate($img, $r, $g, $b);
  $fg = imagecolorallocate($img, 255, 255, 255);
  imagefill($img, 0, 0, $bg);
  imagestring($img, 5, 24, 170, $label, $fg);
  ob_start();
  imagepng($img);
  $png = (string) ob_get_clean();
  imagedestroy($img);

  $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($label)) ?: 'image';
  $fs = \Drupal::service('file_system');
  $dir = 'public://seed';
  $fs->prepareDirectory($dir, FileSystemInterface::CREATE_DIRECTORY);
  $uri = $fs->saveData($png, $dir . '/' . $slug . '.png', FileSystemInterface::EXISTS_REPLACE);

  $file = File::create(['uri' => $uri, 'status' => 1]);
  $file->save();

  $media = Media::create([
    'bundle' => 'image',
    'name' => $label,
    'status' => 1,
    'field_media_image' => [
      'target_id' => $file->id(),
      'alt' => $label . ' hero graphic',
    ],
  ]);
  $media->save();
  return $media;
}

/**
 * Creates a published node if a matching bundle/title does not already exist.
 *
 * @param array<string, mixed> $values
 *   Entity field values.
 */
function brandhub_seed_node(array $values): bool {
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $existing = $storage->loadByProperties([
    'type' => $values['type'],
    'title' => $values['title'],
  ]);
  if ($existing !== []) {
    return FALSE;
  }

  $node = Node::create($values + [
    'uid' => 1,
    'status' => 1,
    'moderation_state' => 'published',
  ]);
  $node->save();
  return TRUE;
}

$productNames = [
  'Solar Analytics',
  'BrandHub Core',
  'Edge Gateway',
  'GridPulse Monitor',
  'CloudSync Bridge',
  'VoltTrack Pro',
  'EcoMeter API',
  'SunCast AI',
  'MicroGrid Hub',
  'PowerVault Edge',
];

$topicNames = [
  'Getting Started',
  'Security',
  'Integrations',
  'Troubleshooting',
  'API Reference',
  'Deployment',
];

$productTerms = [];
foreach ($productNames as $name) {
  $productTerms[] = brandhub_seed_term('product', $name);
}

$topicTerms = [];
foreach ($topicNames as $name) {
  $topicTerms[] = brandhub_seed_term('topic', $name);
}

$mediaItems = [];
$palette = [
  [18, 78, 120],
  [24, 110, 95],
  [54, 79, 107],
  [63, 114, 175],
  [34, 87, 122],
  [56, 163, 165],
  [43, 45, 66],
  [29, 53, 87],
  [69, 123, 157],
  [42, 157, 143],
];

foreach ($productNames as $index => $name) {
  [$r, $g, $b] = $palette[$index % count($palette)];
  $mediaItems[] = brandhub_seed_media($name . ' Overview', $r, $g, $b);
}

$created = ['product' => 0, 'article' => 0, 'faq' => 0];

// 10 Products.
foreach ($productNames as $i => $name) {
  $added = brandhub_seed_node([
    'type' => 'product',
    'title' => $name,
    'field_summary' => $name . ' delivers real-time telemetry, automated alerts, and enterprise governance for BrandHub teams.',
    'body' => [
      'value' => '<p><strong>' . $name . '</strong> is part of the BrandHub platform suite. It integrates directly with your cloud pipeline to provide live visibility, role-based controls, and resilient event delivery.</p><ul><li>Zero-downtime configuration updates</li><li>CloudFront CDN media delivery</li><li>Automated audit logging</li></ul>',
      'format' => 'basic_html',
    ],
    'field_product' => ['target_id' => $productTerms[$i]->id()],
    'field_hero_image' => ['target_id' => $mediaItems[$i]->id()],
  ]);
  if ($added) {
    $created['product']++;
  }
}

// 20 Articles.
$articleTemplates = [
  'Quickstart Configuration Guide',
  'Role-Based Access and Editorial Approval',
  'Integrating Outbound Webhooks and SQS',
  'Optimizing Media Assets with CloudFront',
  'Troubleshooting Event Delivery Delays',
  'Understanding Idempotency and Schema Versions',
  'Deploying Updates with Zero Downtime',
  'Monitoring Queue Depth and DLQ Alarms',
  'Best Practices for Structured Taxonomies',
  'Hardening Credentials with Environment Variables',
];

for ($i = 0; $i < 20; $i++) {
  $productIdx = $i % 10;
  $topicA = $topicTerms[$i % count($topicTerms)];
  $topicB = $topicTerms[($i + 2) % count($topicTerms)];
  $productName = $productNames[$productIdx];
  $suffix = $articleTemplates[$i % count($articleTemplates)];
  $title = sprintf('%s: %s (%d)', $productName, $suffix, $i + 1);

  $added = brandhub_seed_node([
    'type' => 'article',
    'title' => $title,
    'field_summary' => sprintf('Step-by-step guide covering %s for %s deployments.', strtolower($suffix), $productName),
    'body' => [
      'value' => sprintf('<p>This knowledge base article explains <strong>%s</strong> for <em>%s</em>.</p><p>Follow the documented configuration checklist, verify environment variables, and confirm changes propagate through the unified search pipeline within 60 seconds.</p>', $suffix, $productName),
      'format' => 'basic_html',
    ],
    'field_product' => ['target_id' => $productTerms[$productIdx]->id()],
    'field_topics' => [
      ['target_id' => $topicA->id()],
      ['target_id' => $topicB->id()],
    ],
    'field_hero_image' => ['target_id' => $mediaItems[$productIdx]->id()],
  ]);
  if ($added) {
    $created['article']++;
  }
}

// 15 FAQs.
$faqQuestions = [
  'How quickly do published articles appear in the unified portal?',
  'What happens when a content item is unpublished or archived?',
  'Are draft revisions ever visible to visitors or sent to AWS?',
  'How does BrandHub handle articles larger than 200 KB?',
  'Where are uploaded product images stored?',
  'How do editors submit content for publisher approval?',
  'Can I re-sync all published Drupal content after recovery?',
  'Why does Search API use the database backend?',
  'How are HTML bodies sanitized before display?',
  'Which roles can publish vs. draft content?',
  'How are product and topic filters kept consistent?',
  'What happens if a malformed event reaches the pipeline?',
  'Can the Drupal setup be reproduced from Git alone?',
  'How are database and AWS credentials configured?',
  'How do image style thumbnails work with S3FS?',
];

foreach ($faqQuestions as $i => $question) {
  $productIdx = $i % 10;
  $topic = $topicTerms[$i % count($topicTerms)];
  $added = brandhub_seed_node([
    'type' => 'faq',
    'title' => $question,
    'field_summary' => sprintf('Answer for %s regarding %s.', $productNames[$productIdx], $topic->label()),
    'body' => [
      'value' => sprintf('<p>For <strong>%s</strong>, BrandHub enforces editorial workflow rules, stores media in S3 via S3FS, and publishes normalized events to SQS only when the default revision is in the <code>Published</code> state.</p>', $productNames[$productIdx]),
      'format' => 'basic_html',
    ],
    'field_product' => ['target_id' => $productTerms[$productIdx]->id()],
    'field_topics' => [['target_id' => $topic->id()]],
  ]);
  if ($added) {
    $created['faq']++;
  }
}

$index = Index::load('knowledge_base_index');
if ($index instanceof Index) {
  $index->indexItems();
}

echo sprintf(
  "Seed complete. Created %d products, %d articles, %d FAQs.\n",
  $created['product'],
  $created['article'],
  $created['faq']
);
