<?php

declare(strict_types=1);

namespace Drupal\brandhub_sync\Drush\Commands;

use Drupal\brandhub_sync\Service\SyncManager;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for BrandHub synchronization.
 */
final class BrandhubResyncCommands extends DrushCommands {

  use AutowireTrait;

  public function __construct(
    private readonly SyncManager $syncManager,
  ) {
    parent::__construct();
  }

  /**
   * Re-sends all published Product, Article, and FAQ content to SQS.
   */
  #[CLI\Command(name: 'brandhub:resync', aliases: ['bh:resync'])]
  #[CLI\Usage(name: 'drush brandhub:resync', description: 'Re-sends all published Product, Article, and FAQ nodes to SQS.')]
  public function resync(): void {
    $count = $this->syncManager->resyncAll();
    $this->logger()->success(dt('Synced @count published item(s) to BrandHub SQS.', [
      '@count' => $count,
    ]));
  }

}
