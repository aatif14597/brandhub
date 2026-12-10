<?php

declare(strict_types=1);

namespace Drupal\brandhub_sync\Service;

use Drupal\brandhub_sync\Contract\PublisherInterface;

/**
 * In-memory publisher fake used by automated tests.
 */
final class FakePublisher implements PublisherInterface {

  /**
   * Captured payloads in publish order.
   *
   * @var array<int, array<string, mixed>>
   */
  private array $messages = [];

  /**
   * {@inheritdoc}
   */
  public function publish(array $payload): void {
    $this->messages[] = $payload;
  }

  /**
   * Returns all captured messages.
   *
   * @return array<int, array<string, mixed>>
   *   The list of captured event payloads.
   */
  public function getMessages(): array {
    return $this->messages;
  }

  /**
   * Clears captured messages between assertions.
   */
  public function reset(): void {
    $this->messages = [];
  }

}
