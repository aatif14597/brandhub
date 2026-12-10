<?php

declare(strict_types=1);

namespace Drupal\brandhub_sync\Service;

use Drupal\node\NodeInterface;

/**
 * Determines whether a node change should emit published, removed, or nothing.
 */
final class ModerationEvaluator {

  /**
   * Bundles managed by BrandHub.
   *
   * @var string[]
   */
  public const SYNCED_BUNDLES = ['product', 'article', 'faq'];

  /**
   * Evaluates a node lifecycle operation.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node being saved or deleted.
   * @param string $operation
   *   One of 'insert', 'update', or 'delete'.
   * @param \Drupal\node\NodeInterface|null $original
   *   The previous saved node for updates, if available.
   *
   * @return string|null
   *   'published', 'removed', or NULL if the change should be ignored.
   */
  public function evaluate(NodeInterface $node, string $operation, ?NodeInterface $original = NULL): ?string {
    if (!in_array($node->bundle(), self::SYNCED_BUNDLES, TRUE)) {
      return NULL;
    }

    if ($operation === 'delete') {
      return $node->isPublished() ? 'removed' : NULL;
    }

    // Ignore forward Draft / In review revisions on an already-published node.
    if (!$node->isDefaultRevision()) {
      return NULL;
    }

    if ($node->isPublished()) {
      return 'published';
    }

    $wasPublished = $original instanceof NodeInterface && $original->isPublished();
    return $wasPublished ? 'removed' : NULL;
  }

}
