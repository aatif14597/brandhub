<?php

declare(strict_types=1);

namespace Drupal\brandhub_sync\Contract;

/**
 * Publishes normalized BrandHub content events.
 */
interface PublisherInterface {

  /**
   * Publishes a content.changed payload.
   *
   * @param array<string, mixed> $payload
   *   The content.changed message array.
   */
  public function publish(array $payload): void;

}
