<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\key\Entity\Key;
use Drupal\openintranet_ai_assistant\Setup\EnvKeyProvisioner;
use Drupal\openintranet_ai_assistant\Setup\KeylessSetupInterface;
use Drupal\openintranet_ai_assistant\Setup\ProviderConfigurator;
use Drupal\openintranet_ai_assistant\Setup\ProviderKeySettings;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Tests connecting a provider to its key and model.
 */
#[Group('openintranet_ai_assistant')]
#[RunTestsInSeparateProcesses]
final class ProviderConfiguratorTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'key',
    'ai',
    'ai_assistant_api',
    'ai_chatbot',
    'ai_provider_openai',
    'openintranet_ai_assistant',
    'openintranet_ai_assistant_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installConfig(['ai', 'ai_provider_openai', 'openintranet_ai_assistant', 'openintranet_ai_assistant_test']);
  }

  /**
   * Tests a keyless setup that applies: it runs once and no key is created.
   */
  public function testKeylessSetupThatApplies(): void {
    $keyless = $this->createMock(KeylessSetupInterface::class);
    $keyless->method('applies')->with('openai')->willReturn(TRUE);
    $keyless->expects($this->once())->method('setUp')->willReturn(TRUE);

    $model = $this->configurator([$keyless])->configure('openai', '', '');

    $this->assertSame($this->declaredModel(), $model);
    $this->assertSame([], Key::loadMultiple());
    $this->assertNull($this->config('openintranet_ai_assistant.settings')->get('provider_key_settings.openai'));
    $this->assertSame('', (string) $this->config('ai_provider_openai.settings')->get('api_key'));
  }

  /**
   * Tests that a failed keyless setup stops the recipe.
   */
  public function testFailedKeylessSetup(): void {
    $keyless = $this->createMock(KeylessSetupInterface::class);
    $keyless->method('applies')->willReturn(TRUE);
    $keyless->method('setUp')->willReturn(FALSE);

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('could not be set up without a key');
    $this->configurator([$keyless])->configure('openai', '', '');
  }

  /**
   * Tests that a key an administrator moved to another provider is kept.
   */
  public function testKeyOnAnotherProviderIsKept(): void {
    Key::create([
      'id' => 'openintranet_ai_openai',
      'label' => 'OpenAI key',
      'key_type' => 'authentication',
      'key_provider' => 'config',
      'key_provider_settings' => ['key_value' => 'from-config'],
    ])->save();

    $this->configurator([])->configure('openai', 'gpt-test', 'OPENAI_API_KEY');

    $this->assertSame('config', Key::load('openintranet_ai_openai')->get('key_provider'));
  }

  /**
   * Tests that a keyless setup that declines leads to the default variable.
   */
  public function testKeylessSetupThatDoesNotApply(): void {
    $keyless = $this->createMock(KeylessSetupInterface::class);
    $keyless->expects($this->once())->method('applies')->with('openai')->willReturn(FALSE);
    $keyless->expects($this->never())->method('setUp');

    $model = $this->configurator([$keyless])->configure('openai', '', '');

    $key = Key::load('openintranet_ai_openai');
    $this->assertSame('OPENAI_API_KEY', $key->get('key_provider_settings')['env_variable']);
    $this->assertSame('env', $key->get('key_provider'));
    $this->assertSame('openintranet_ai_openai', $this->config('ai_provider_openai.settings')->get('api_key'));
    $this->assertSame('api_key', $this->config('openintranet_ai_assistant.settings')->get('provider_key_settings.openai'));
    $this->assertSame($this->declaredModel(), $model);
  }

  /**
   * Tests that a given variable never asks the keyless setups.
   */
  public function testGivenVariableSkipsKeylessSetup(): void {
    $keyless = $this->createMock(KeylessSetupInterface::class);
    $keyless->expects($this->never())->method('applies');
    $keyless->expects($this->never())->method('setUp');

    $this->configurator([$keyless])->configure('openai', 'gpt-test', 'MY_KEY');

    $this->assertSame('MY_KEY', Key::load('openintranet_ai_openai')->get('key_provider_settings')['env_variable']);
  }

  /**
   * Tests that an empty variable is logged, a set one is not.
   */
  public function testEmptyVariableIsLogged(): void {
    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->once())->method('warning')->with($this->stringContains('is empty'));
    $this->configurator([], $logger)->configure('openai', 'gpt-test', 'OI_TEST_UNSET_KEY');

    putenv('OI_TEST_SET_KEY=sk-test');
    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->never())->method('warning');
    $this->configurator([], $logger)->configure('openai', 'gpt-test', 'OI_TEST_SET_KEY');
    putenv('OI_TEST_SET_KEY');
  }

  /**
   * Tests that the model comes from the provider's tool-calling default.
   */
  public function testModelDefault(): void {
    $model = $this->configurator()->configure('openai', '', 'K');

    $this->assertSame($this->declaredModel(), $model);
    $this->assertSame($model, $this->config('ai.settings')->get('default_providers.chat_with_tools.model_id'));
    $this->assertSame($model, $this->config('ai.settings')->get('default_providers.chat.model_id'));
    $this->assertSame('openai', $this->config('ai.settings')->get('default_providers.chat.provider_id'));
  }

  /**
   * Tests that an explicit key setting overrides the provider's.
   */
  public function testExplicitKeySettingWins(): void {
    $this->configurator()->configure('openai', 'gpt-test', 'K', 'host');

    $this->assertSame('openintranet_ai_openai', $this->config('ai_provider_openai.settings')->get('host'));
    $this->assertNotSame('openintranet_ai_openai', $this->config('ai_provider_openai.settings')->get('api_key'));
    $this->assertSame('host', $this->config('openintranet_ai_assistant.settings')->get('provider_key_settings.openai'));
  }

  /**
   * Tests that an unknown provider fails before anything changes.
   */
  public function testUnknownProvider(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('The AI provider "nope" is not installed.');

    try {
      $this->configurator()->configure('nope', 'm', 'K');
    }
    finally {
      $this->assertSame([], Key::loadMultiple());
    }
  }

  /**
   * Tests a provider that declares no model when none is given.
   */
  public function testNoDefaultModel(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('names no default model');

    try {
      $this->configurator()->configure('oi_test', '', 'K', 'token');
    }
    finally {
      $this->assertNull($this->config('ai.settings')->get('default_providers.chat.provider_id'));
    }
  }

  /**
   * Returns the model the OpenAI provider declares for tool calling.
   *
   * @return string
   *   The model ID.
   */
  private function declaredModel(): string {
    /** @var \Drupal\ai\Plugin\ProviderProxy&\Drupal\ai\AiProviderInterface $provider */
    $provider = $this->container->get('ai.provider')->createInstance('openai');
    $model = $provider->getSetupData()['default_models']['chat_with_tools'];
    $this->assertNotSame('', $model);

    return $model;
  }

  /**
   * Builds the configurator on the real services.
   *
   * @param \Drupal\openintranet_ai_assistant\Setup\KeylessSetupInterface[] $keyless
   *   The keyless setups.
   * @param \Psr\Log\LoggerInterface|null $logger
   *   The logger, or NULL for one that drops everything.
   *
   * @return \Drupal\openintranet_ai_assistant\Setup\ProviderConfigurator
   *   The configurator.
   */
  private function configurator(array $keyless = [], ?LoggerInterface $logger = NULL): ProviderConfigurator {
    return new ProviderConfigurator(
      $this->container->get('ai.provider'),
      $this->container->get('config.factory'),
      new EnvKeyProvisioner($this->container->get('entity_type.manager')),
      new ProviderKeySettings($this->container->get('config.factory')),
      $logger ?? new NullLogger(),
      $keyless,
    );
  }

}
