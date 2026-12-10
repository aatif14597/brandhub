<?php

declare(strict_types=1);

namespace Drupal\brandhub_sync\Service;

use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\file\FileInterface;
use Drupal\media\MediaInterface;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\TermInterface;
use Drupal\user\UserInterface;

/**
 * Maps Drupal nodes into the BrandHub unified content schema.
 */
final class NodeMapper {

  private const SCHEMA_VERSION = '1.0';

  public function __construct(
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
  ) {}

  /**
   * Maps a node and status into a content.changed payload.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node to map.
   * @param string $status
   *   Target status ('published' or 'removed').
   *
   * @return array<string, mixed>
   *   The normalized content.changed payload.
   */
  public function map(NodeInterface $node, string $status): array {
    $id = 'dr:' . $node->id();
    $updatedAt = gmdate('c', (int) $node->getChangedTime());
    $version = (int) $node->getRevisionId();

    if ($status === 'removed') {
      return [
        'event' => 'content.changed',
        'schemaVersion' => self::SCHEMA_VERSION,
        'id' => $id,
        'source' => 'drupal',
        'type' => $node->bundle(),
        'status' => 'removed',
        'updatedAt' => $updatedAt,
        'version' => $version,
      ];
    }

    $bodyHtml = $node->hasField('body') ? (string) ($node->get('body')->value ?? '') : '';
    $plainText = trim((string) preg_replace('/\s+/', ' ', strip_tags($bodyHtml)));
    $rawSummary = $node->hasField('field_summary') ? trim((string) ($node->get('field_summary')->value ?? '')) : '';
    $summary = $rawSummary !== '' ? $rawSummary : mb_substr($plainText, 0, 160);

    $tags = $this->extractTermNames($node, 'field_topics');
    $productList = $this->extractTermNames($node, 'field_product');
    $product = $productList[0] ?? NULL;
    $heroImage = $this->extractHeroImageUrl($node);
    $owner = $node->get('uid')->entity;
    $author = $owner instanceof UserInterface ? ($owner->getDisplayName() ?: 'BrandHub Team') : 'BrandHub Team';

    $canonical = [
      'id' => $id,
      'source' => 'drupal',
      'type' => $node->bundle(),
      'title' => (string) $node->label(),
      'summary' => $summary,
      'bodyHtml' => $bodyHtml,
      'plainText' => $plainText,
      'tags' => $tags,
      'product' => $product,
      'author' => $author,
      'heroImage' => $heroImage,
      'status' => 'published',
    ];

    $hash = hash('sha256', (string) json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    return $canonical + [
      'event' => 'content.changed',
      'schemaVersion' => self::SCHEMA_VERSION,
      'publishedAt' => gmdate('c', (int) $node->getCreatedTime()),
      'updatedAt' => $updatedAt,
      'version' => $version,
      'hash' => $hash,
    ];
  }

  /**
   * Extracts referenced taxonomy term labels from an entity reference field.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The source node.
   * @param string $fieldName
   *   The entity reference field machine name.
   *
   * @return string[]
   *   Referenced term names.
   */
  private function extractTermNames(NodeInterface $node, string $fieldName): array {
    if (!$node->hasField($fieldName)) {
      return [];
    }

    $names = [];
    foreach ($node->get($fieldName)->referencedEntities() as $entity) {
      if ($entity instanceof TermInterface) {
        $names[] = (string) $entity->label();
      }
    }

    return $names;
  }

  /**
   * Extracts the absolute URL for field_hero_image if present.
   */
  private function extractHeroImageUrl(NodeInterface $node): ?string {
    if (!$node->hasField('field_hero_image')) {
      return NULL;
    }

    foreach ($node->get('field_hero_image')->referencedEntities() as $media) {
      if ($media instanceof MediaInterface && $media->hasField('field_media_image')) {
        foreach ($media->get('field_media_image')->referencedEntities() as $file) {
          if ($file instanceof FileInterface && $file->getFileUri() !== NULL) {
            return $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri());
          }
        }
      }
    }

    return NULL;
  }

}
