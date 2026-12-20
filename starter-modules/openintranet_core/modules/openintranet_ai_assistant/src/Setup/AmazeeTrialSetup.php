<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Setup;

use Drupal\ai_provider_amazeeio\TrialAccess\ProgressReporterFactoryInterface;
use Drupal\ai_provider_amazeeio\TrialAccess\TrialAccountProvisionerFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;

/**
 * Provisions an amazee.io trial account when no key variable is given.
 */
final class AmazeeTrialSetup implements KeylessSetupInterface {

  /**
   * The amazee.io provider plugin ID.
   */
  public const string PROVIDER = 'amazeeio';

  /**
   * Constructs the setup. The factories are NULL without the amazee.io module.
   */
  public function __construct(
    private readonly LoggerChannelInterface $logger,
    private readonly ?TrialAccountProvisionerFactoryInterface $provisionerFactory = NULL,
    private readonly ?ProgressReporterFactoryInterface $progressReporterFactory = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function applies(string $provider_id): bool {
    return self::PROVIDER === $provider_id
      && NULL !== $this->provisionerFactory
      && NULL !== $this->progressReporterFactory;
  }

  /**
   * {@inheritdoc}
   */
  public function setUp(): bool {
    assert(NULL !== $this->provisionerFactory && NULL !== $this->progressReporterFactory);

    try {
      $this->provisionerFactory->create($this->progressReporterFactory->forCurrentRuntime())->provision();
    }
    catch (\Throwable $e) {
      $this->logger->warning('Could not provision an amazee.io trial account: @message', [
        '@message' => $e->getMessage(),
      ]);

      return FALSE;
    }

    return TRUE;
  }

}
