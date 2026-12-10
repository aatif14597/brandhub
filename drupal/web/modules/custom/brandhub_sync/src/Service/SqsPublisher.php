<?php

declare(strict_types=1);

namespace Drupal\brandhub_sync\Service;

use Aws\S3\S3Client;
use Aws\Sqs\SqsClient;
use Drupal\brandhub_sync\Contract\PublisherInterface;
use Psr\Log\LoggerInterface;

/**
 * Publishes content.changed events to AWS SQS with S3 claim-check > 200 KB.
 */
final class SqsPublisher implements PublisherInterface {

  private const CLAIM_CHECK_BYTES = 204800;

  /**
   * Lazily initialized SQS client.
   *
   * @var \Aws\Sqs\SqsClient|null
   */
  private ?SqsClient $sqsClient = NULL;

  /**
   * Lazily initialized S3 client.
   *
   * @var \Aws\S3\S3Client|null
   */
  private ?S3Client $s3Client = NULL;

  public function __construct(
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function publish(array $payload): void {
    $queueUrl = (string) getenv('SQS_CONTENT_QUEUE_URL');
    if ($queueUrl === '') {
      $this->logger->warning('SQS_CONTENT_QUEUE_URL is not set; skipping publish for @id.', [
        '@id' => $payload['id'] ?? 'unknown',
      ]);
      return;
    }

    $encoded = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if (strlen($encoded) > self::CLAIM_CHECK_BYTES) {
      $payload = $this->offloadBodyToS3($payload);
      $encoded = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    $this->getSqsClient()->sendMessage([
      'QueueUrl' => $queueUrl,
      'MessageBody' => $encoded,
    ]);

    $this->logger->info('Published @status event for @id (v@version) to SQS.', [
      '@status' => $payload['status'] ?? 'unknown',
      '@id' => $payload['id'] ?? 'unknown',
      '@version' => $payload['version'] ?? 0,
    ]);
  }

  /**
   * Stores large payloads in S3 and replaces body fields with a pointer.
   *
   * @param array<string, mixed> $payload
   *   Original event payload.
   *
   * @return array<string, mixed>
   *   Lightweight payload containing claimCheck pointer.
   */
  private function offloadBodyToS3(array $payload): array {
    $bucket = (string) getenv('S3_CLAIM_CHECK_BUCKET');
    if ($bucket === '') {
      throw new \RuntimeException('Payload exceeds 200 KB but S3_CLAIM_CHECK_BUCKET is not set.');
    }

    $id = (string) ($payload['id'] ?? 'unknown');
    $version = (string) ($payload['version'] ?? '0');
    $key = sprintf('claim-check/%s-v%s.json', str_replace(':', '-', $id), $version);

    $bodyData = json_encode([
      'bodyHtml' => $payload['bodyHtml'] ?? '',
      'plainText' => $payload['plainText'] ?? '',
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $this->getS3Client()->putObject([
      'Bucket' => $bucket,
      'Key' => $key,
      'Body' => $bodyData,
      'ContentType' => 'application/json',
    ]);

    $payload['bodyHtml'] = '';
    $payload['plainText'] = '';
    $payload['claimCheck'] = [
      'bucket' => $bucket,
      'key' => $key,
    ];

    return $payload;
  }

  /**
   * Returns or creates the AWS SQS client.
   */
  private function getSqsClient(): SqsClient {
    if ($this->sqsClient === NULL) {
      $this->sqsClient = new SqsClient($this->buildAwsConfig());
    }
    return $this->sqsClient;
  }

  /**
   * Returns or creates the AWS S3 client.
   */
  private function getS3Client(): S3Client {
    if ($this->s3Client === NULL) {
      $config = $this->buildAwsConfig();
      if (!empty($config['endpoint'])) {
        $config['use_path_style_endpoint'] = TRUE;
      }
      $this->s3Client = new S3Client($config);
    }
    return $this->s3Client;
  }

  /**
   * Builds AWS SDK client configuration from environment variables.
   *
   * @return array<string, mixed>
   *   SDK client configuration array.
   */
  private function buildAwsConfig(): array {
    $config = [
      'version' => 'latest',
      'region' => getenv('AWS_REGION') ?: 'us-east-1',
    ];

    $endpoint = getenv('AWS_ENDPOINT_URL');
    if (is_string($endpoint) && $endpoint !== '') {
      $config['endpoint'] = $endpoint;
    }

    return $config;
  }

}
