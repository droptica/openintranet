<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Kernel;

use Drupal\ai_assistant_api\Entity\AiAssistant;
use Drupal\block\Entity\Block;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\key\Entity\Key;
use Drupal\openintranet_ai_assistant\Chat\AssistantAvailabilityInterface;
use Drupal\openintranet_ai_assistant\Hook\AssistantHooks;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the chat is hidden until a provider can answer.
 */
#[Group('openintranet_ai_assistant')]
#[RunTestsInSeparateProcesses]
final class AssistantAvailabilityTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * The environment variable the test key reads.
   */
  private const string ENV = 'OPENINTRANET_AI_ASSISTANT_TEST_KEY';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'block',
    'key',
    'ai',
    'ai_assistant_api',
    'ai_chatbot',
    'ai_provider_openai',
    'openintranet_ai_assistant',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installConfig(['ai', 'ai_provider_openai', 'openintranet_ai_assistant']);
    $this->container->get('theme_installer')->install(['stark']);
    putenv(self::ENV);
    $this->createUser();
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    putenv(self::ENV);
    parent::tearDown();
  }

  /**
   * Tests each step from no assistant to a usable provider.
   */
  public function testAvailability(): void {
    $this->assertReason('does not exist');
    $this->assertContains('config:ai_assistant_list', $this->cacheTags());

    $assistant = $this->createAssistant();
    $this->assertReason('No AI provider');

    $assistant->set('llm_provider', 'openai')->save();
    $this->assertReason('No model is set');

    $assistant->set('llm_model', 'gpt-test')->save();
    $this->assertReason('not set up');

    Key::create([
      'id' => 'openintranet_ai_openai',
      'label' => 'OpenAI',
      'key_type' => 'authentication',
      'key_provider' => 'env',
      'key_provider_settings' => ['env_variable' => self::ENV, 'base64_encoded' => FALSE, 'strip_line_breaks' => TRUE],
    ])->save();
    $this->config('ai_provider_openai.settings')->set('api_key', 'openintranet_ai_openai')->save();
    $this->assertReason('key is empty');

    putenv(self::ENV . '=sk-test');
    $this->assertTrue($this->availability()->access('openintranet_assistant')->isAllowed());
    $this->assertSame(0, $this->cacheMaxAge());

    Key::load('openintranet_ai_openai')
      ->set('key_provider', 'config')
      ->set('key_provider_settings', ['key_value' => 'sk-test'])
      ->save();
    $this->assertSame(-1, $this->cacheMaxAge());
  }

  /**
   * Tests the block access hook.
   */
  public function testBlockAccess(): void {
    $this->createAssistant()->set('llm_provider', 'openai')->set('llm_model', 'gpt-test')->save();
    $block = Block::create([
      'id' => 'chat',
      'theme' => 'stark',
      'region' => 'content',
      'plugin' => 'ai_deepchat_block',
      'settings' => [
        'chat_processor_plugin' => 'ai_assistant_api_processor',
        'plugin_configuration' => ['assistant_id' => 'openintranet_assistant'],
      ],
    ]);
    $block->save();
    $employee = $this->createUser(['use openintranet assistant', 'access deepchat api']);
    $visitor = $this->createUser(['access deepchat api']);

    $this->assertFalse($block->access('view', $employee), 'Hidden while the provider has no key.');

    Key::create([
      'id' => 'openintranet_ai_openai',
      'label' => 'OpenAI',
      'key_type' => 'authentication',
      'key_provider' => 'env',
      'key_provider_settings' => ['env_variable' => self::ENV, 'base64_encoded' => FALSE, 'strip_line_breaks' => TRUE],
    ])->save();
    $this->config('ai_provider_openai.settings')->set('api_key', 'openintranet_ai_openai')->save();
    putenv(self::ENV . '=sk-test');
    $this->container->get('entity_type.manager')->getAccessControlHandler('block')->resetCache();

    $this->assertTrue($block->access('view', $employee));
    $this->assertFalse($block->access('view', $visitor), 'Hidden without the assistant permission.');
  }

  /**
   * Tests that the site default provider and model are used when asked for.
   */
  public function testDefaultProvider(): void {
    $this->createAssistant();
    $this->config('ai.settings')->set('default_providers.chat', ['provider_id' => '', 'model_id' => ''])->save();
    $this->assertReason('No AI provider');

    $this->config('ai.settings')->set('default_providers.chat', ['provider_id' => 'openai', 'model_id' => ''])->save();
    $this->assertReason('No model is set');

    $this->config('ai.settings')->set('default_providers.chat', ['provider_id' => 'openai', 'model_id' => 'gpt-test'])->save();
    $this->createUsableKey();

    $result = $this->availability()->access('openintranet_assistant');
    $this->assertTrue($result->isAllowed());
    $this->assertInstanceOf(CacheableDependencyInterface::class, $result);
    $this->assertContains('config:ai.settings', $result->getCacheTags());
  }

  /**
   * Tests that a disabled assistant is unavailable.
   */
  public function testDisabledAssistant(): void {
    $assistant = $this->createAssistant();
    $assistant->set('llm_provider', 'openai')->set('llm_model', 'gpt-test')->save();
    $this->createUsableKey();
    $this->assertTrue($this->availability()->access('openintranet_assistant')->isAllowed());

    $assistant->disable()->save();

    $this->assertReason('disabled');
    $tags = $this->cacheTags();
    $this->assertContains('config:ai_assistant_list', $tags);
    $this->assertContains('config:ai_assistant_api.ai_assistant.openintranet_assistant', $tags);
  }

  /**
   * Tests a key setting that points at a key that was deleted.
   */
  public function testMissingKeyEntity(): void {
    $this->createAssistant()->set('llm_provider', 'openai')->set('llm_model', 'gpt-test')->save();
    $this->config('ai_provider_openai.settings')->set('api_key', 'ghost_key')->save();

    $this->assertReason('key does not exist');
  }

  /**
   * Tests a provider that is not installed.
   */
  public function testUnknownProvider(): void {
    $this->createAssistant()->set('llm_provider', 'nope')->set('llm_model', 'gpt-test')->save();

    $this->assertReason('not installed');
  }

  /**
   * Tests the cacheability of the block access result.
   */
  public function testBlockAccessCacheability(): void {
    $assistant = $this->createAssistant()->set('llm_provider', 'openai')->set('llm_model', 'gpt-test');
    $assistant->save();
    $this->createUsableKey();
    $employee = $this->createUser(['use openintranet assistant']);
    $visitor = $this->createUser();
    $hooks = $this->container->get(AssistantHooks::class);

    $for_visitor = $hooks->blockAccess($this->chatBlock('openintranet_assistant'), 'view', $visitor);
    $this->assertTrue($for_visitor->isForbidden());
    $this->assertContains('user.permissions', $for_visitor->getCacheContexts());

    $for_employee = $hooks->blockAccess($this->chatBlock('openintranet_assistant'), 'view', $employee);
    $this->assertTrue($for_employee->isNeutral());
    $this->assertContains('user.permissions', $for_employee->getCacheContexts());
    $this->assertSame([], array_diff($assistant->getCacheTags(), $for_employee->getCacheTags()));
  }

  /**
   * Tests that other blocks and operations are left alone.
   */
  public function testBlockAccessIgnoresOthers(): void {
    $hooks = $this->container->get(AssistantHooks::class);
    $visitor = $this->createUser();

    $other_assistant = $hooks->blockAccess($this->chatBlock('someone_else'), 'view', $visitor);
    $this->assertTrue($other_assistant->isNeutral());
    $this->assertSame([], $other_assistant->getCacheContexts());

    foreach (['update', 'delete'] as $operation) {
      $this->assertTrue($hooks->blockAccess($this->chatBlock('openintranet_assistant'), $operation, $visitor)->isNeutral(), $operation);
    }
  }

  /**
   * Builds an unsaved deepchat block for an assistant.
   *
   * @param string $assistant_id
   *   The assistant config entity ID.
   *
   * @return \Drupal\block\Entity\Block
   *   The unsaved block.
   */
  private function chatBlock(string $assistant_id): Block {
    return Block::create([
      'id' => 'chat_' . $assistant_id,
      'theme' => 'stark',
      'region' => 'content',
      'plugin' => 'ai_deepchat_block',
      'settings' => [
        'chat_processor_plugin' => 'ai_assistant_api_processor',
        'plugin_configuration' => ['assistant_id' => $assistant_id],
      ],
    ]);
  }

  /**
   * Gives OpenAI a key whose environment variable holds a value.
   */
  private function createUsableKey(): void {
    Key::create([
      'id' => 'openintranet_ai_openai',
      'label' => 'OpenAI',
      'key_type' => 'authentication',
      'key_provider' => 'env',
      'key_provider_settings' => ['env_variable' => self::ENV, 'base64_encoded' => FALSE, 'strip_line_breaks' => TRUE],
    ])->save();
    $this->config('ai_provider_openai.settings')->set('api_key', 'openintranet_ai_openai')->save();
    putenv(self::ENV . '=sk-test');
  }

  /**
   * Creates the assistant from the module's shipped config.
   *
   * @return \Drupal\ai_assistant_api\Entity\AiAssistant
   *   The saved assistant.
   */
  private function createAssistant(): AiAssistant {
    $path = $this->container->get('extension.list.module')->getPath('openintranet_ai_assistant');
    $data = Yaml::decode((string) file_get_contents($path . '/config/optional/ai_assistant_api.ai_assistant.openintranet_assistant.yml'));
    unset($data['dependencies']);
    $assistant = AiAssistant::create($data);
    $assistant->save();

    return $assistant;
  }

  /**
   * Returns the cache tags of the assistant's access result.
   *
   * @return string[]
   *   The cache tags.
   */
  private function cacheTags(): array {
    $result = $this->availability()->access('openintranet_assistant');
    $this->assertInstanceOf(CacheableDependencyInterface::class, $result);

    return $result->getCacheTags();
  }

  /**
   * Returns the max-age of the assistant's availability.
   *
   * @return int
   *   The max-age in seconds; -1 is permanent.
   */
  private function cacheMaxAge(): int {
    $result = $this->availability()->access('openintranet_assistant');
    $this->assertInstanceOf(CacheableDependencyInterface::class, $result);

    return $result->getCacheMaxAge();
  }

  /**
   * Asserts that the assistant is unavailable for the given reason.
   *
   * @param string $reason
   *   The text the denial reason must contain.
   */
  private function assertReason(string $reason): void {
    $result = $this->availability()->access('openintranet_assistant');

    $this->assertInstanceOf(AccessResultReasonInterface::class, $result);
    $this->assertTrue($result->isForbidden());
    $this->assertStringContainsString($reason, (string) $result->getReason());
  }

  /**
   * Returns the availability service.
   *
   * @return \Drupal\openintranet_ai_assistant\Chat\AssistantAvailabilityInterface
   *   The availability service.
   */
  private function availability(): AssistantAvailabilityInterface {
    return $this->container->get(AssistantAvailabilityInterface::class);
  }

}
