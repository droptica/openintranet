<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Unit;

use Drupal\ai_provider_amazeeio\TrialAccess\ProgressReporterFactoryInterface;
use Drupal\ai_provider_amazeeio\TrialAccess\ProgressReporterInterface;
use Drupal\ai_provider_amazeeio\TrialAccess\TrialAccountProvisionerFactoryInterface;
use Drupal\ai_provider_amazeeio\TrialAccess\TrialAccountProvisionerInterface;
use Drupal\ai_provider_amazeeio\TrialAccess\TrialAccountProvisioningResult;
use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\openintranet_ai_assistant\Setup\AmazeeTrialSetup;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the amazee.io trial setup.
 */
#[CoversClass(AmazeeTrialSetup::class)]
#[Group('openintranet_ai_assistant')]
final class AmazeeTrialSetupTest extends UnitTestCase {

  /**
   * Tests which providers it handles.
   */
  public function testApplies(): void {
    $logger = $this->createMock(LoggerChannelInterface::class);
    $setup = new AmazeeTrialSetup(
      $logger,
      $this->getConfigFactoryStub(),
      $this->createMock(TrialAccountProvisionerFactoryInterface::class),
      $this->createMock(ProgressReporterFactoryInterface::class),
    );

    $this->assertTrue($setup->applies('amazeeio'));
    $this->assertFalse($setup->applies('openai'));
    $this->assertFalse((new AmazeeTrialSetup($logger, $this->getConfigFactoryStub()))->applies('amazeeio'));
  }

  /**
   * Tests that a failed provisioning is logged, not thrown.
   */
  public function testFailureIsLogged(): void {
    $provisioner = $this->createMock(TrialAccountProvisionerInterface::class);
    $provisioner->method('provision')->willThrowException(new \RuntimeException('At capacity'));
    $provisioners = $this->createMock(TrialAccountProvisionerFactoryInterface::class);
    $provisioners->method('create')->willReturn($provisioner);
    $reporters = $this->createMock(ProgressReporterFactoryInterface::class);
    $reporters->method('forCurrentRuntime')->willReturn($this->createMock(ProgressReporterInterface::class));
    $logger = $this->createMock(LoggerChannelInterface::class);
    $logger->expects($this->once())->method('warning');

    $this->assertFalse((new AmazeeTrialSetup($logger, $this->getConfigFactoryStub(), $provisioners, $reporters))->setUp());
  }

  /**
   * Tests that a provisioned trial points the provider at its key.
   */
  public function testSuccess(): void {
    $provisioner = $this->createMock(TrialAccountProvisionerInterface::class);
    $provisioner->expects($this->once())->method('provision')->willReturn(TrialAccountProvisioningResult::Provisioned);
    $provisioners = $this->createMock(TrialAccountProvisionerFactoryInterface::class);
    $provisioners->method('create')->willReturn($provisioner);
    $reporters = $this->createMock(ProgressReporterFactoryInterface::class);
    $reporters->method('forCurrentRuntime')->willReturn($this->createMock(ProgressReporterInterface::class));

    $settings = $this->createMock(Config::class);
    $settings->expects($this->once())->method('set')->with('api_key', 'amazeeio_ai')->willReturnSelf();
    $settings->expects($this->once())->method('save');
    $config_factory = $this->createMock(ConfigFactoryInterface::class);
    $config_factory->method('getEditable')->with('ai_provider_amazeeio.settings')->willReturn($settings);

    $this->assertTrue((new AmazeeTrialSetup($this->createMock(LoggerChannelInterface::class), $config_factory, $provisioners, $reporters))->setUp());
  }

}
