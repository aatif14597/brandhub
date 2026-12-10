<?php

declare(strict_types=1);

namespace Drupal\brandhub_sync\Service;

use Drupal\brandhub_sync\Contract\PublisherInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\node\NodeInterface;

/**
 * Coordinates moderation filtering, node mapping, and event publishing.
 */
final class SyncManager {

  public function __construct(
    private readonly ModerationEvaluator $moderationEvaluator,
    private readonly NodeMapper $nodeMapper,
    private readonly PublisherInterface $publisher,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Handles a node insert, update, or delete lifecycle event.
   */
  public function handleNodeChange(NodeInterface $node, string $operation, ?NodeInterface $original = NULL): void {
    $status = $this->moderationEvaluator->evaluate($node, $operation, $original);
    if ($status === NULL) {
      return;
    }

    $payload = $this->nodeMapper->map($node, $status);
    $this->publisher->publish($payload);
  }

  /**
   * Re-publishes all currently published Product, Article, and FAQ nodes.
   */
  public function resyncAll(): int {
    $storage = $this->entityTypeManager->getStorage('node');
    $nids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', ModerationEvaluator::SYNCED_BUNDLES, 'IN')
      ->condition('status', NodeInterface::PUBLISHED)
      ->sort('nid', 'ASC')
      ->execute();

    if ($nids === []) {
      return 0;
    }

    $count = 0;
    foreach ($storage->loadMultiple($nids) as $node) {
      if ($node instanceof NodeInterface) {
        $payload = $this->nodeMapper->map($node, 'published');
        $this->publisher->publish($payload);
        $count++;
      }
    }

    return $count;
  }

}
