<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Kernel;

use Drupal\ai_assistant_api\Entity\AiAssistant;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\Core\Config\Action\ConfigActionException;
use Drupal\KernelTests\KernelTestBase;
use Drupal\key\Entity\Key;
use Drupal\openintranet_ai_assistant\Chat\AssistantAvailabilityInterface;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the config actions the recipes use.
 */
#[Group('openintranet_ai_assistant')]
#[RunTestsInSeparateProcesses]
final class SetupAssistantTest extends KernelTestBase {

  /**
   * The assistant config name.
   */
  private const string ASSISTANT = 'ai_assistant_api.ai_assistant.openintranet_assistant';

  /**
   * The environment variable the test provider's key reads.
   */
  private const string ENV = 'OPENINTRANET_AI_ASSISTANT_TEST_PROVIDER_KEY';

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
    putenv(self::ENV);

    foreach (['employee' => 'Employee', 'authenticated' => 'Authenticated', 'anonymous' => 'Anonymous'] as $id => $label) {
      Role::create(['id' => $id, 'label' => $label])->save();
    }

    $path = $this->container->get('extension.list.module')->getPath('openintranet_ai_assistant');
    $data = Yaml::decode((string) file_get_contents($path . '/config/optional/ai_assistant_api.ai_assistant.openintranet_assistant.yml'));
    unset($data['dependencies']);
    AiAssistant::create($data)->save();
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    putenv(self::ENV);
    parent::tearDown();
  }

  /**
   * Tests the roles action.
   */
  public function testRoles(): void {
    $this->apply('setOpenIntranetAssistantRoles', 'employee, authenticated');

    $this->assertSame(['employee' => 'employee', 'authenticated' => 'authenticated'], AiAssistant::load('openintranet_assistant')->get('roles'));
    $this->assertTrue(Role::load('employee')->hasPermission('use openintranet assistant'));
    $this->assertTrue(Role::load('employee')->hasPermission('access deepchat api'));

    foreach (['employee,missing', 'anonymous', ' , '] as $roles) {
      try {
        $this->apply('setOpenIntranetAssistantRoles', $roles);
        $this->fail('The action accepted invalid roles: ' . $roles);
      }
      catch (ConfigActionException) {
      }
    }

    $this->assertFalse(Role::load('anonymous')->hasPermission('use openintranet assistant'));
  }

  /**
   * Tests that an empty roles value keeps the roles, or picks signed-in users.
   */
  public function testEmptyRolesKeepTheRoles(): void {
    $this->apply('setOpenIntranetAssistantRoles', '');
    $this->assertSame(['authenticated' => 'authenticated'], AiAssistant::load('openintranet_assistant')->get('roles'));

    $this->apply('setOpenIntranetAssistantRoles', 'employee');
    $this->apply('setOpenIntranetAssistantRoles', ' ');
    $this->assertSame(['employee' => 'employee'], AiAssistant::load('openintranet_assistant')->get('roles'));
    $this->assertFalse(Role::load('authenticated')->hasPermission('use openintranet assistant'));
  }

  /**
   * Tests that roles left unchecked on the assistant form are not served.
   */
  public function testUncheckedRolesAreNotServed(): void {
    Role::load('anonymous')->grantPermission('use openintranet assistant')->save();
    AiAssistant::load('openintranet_assistant')
      ->set('roles', ['anonymous' => 0, 'authenticated' => 0, 'employee' => 'employee'])
      ->save();

    $this->apply('setOpenIntranetAssistantRoles', '');
    $this->assertSame(['employee' => 'employee'], AiAssistant::load('openintranet_assistant')->get('roles'));
    $this->assertFalse(Role::load('anonymous')->hasPermission('access deepchat api'));

    $this->apply('setOpenIntranetAssistantRoles', 'employee');
    $this->assertTrue(Role::load('anonymous')->hasPermission('use openintranet assistant'));
  }

  /**
   * Tests that dropped roles lose the chat unless another assistant has them.
   */
  public function testNarrowingRolesRevokesTheChat(): void {
    $this->apply('setOpenIntranetAssistantRoles', 'employee, authenticated');
    $this->apply('setOpenIntranetAssistantRoles', 'employee');

    $this->assertTrue(Role::load('employee')->hasPermission('use openintranet assistant'));
    $this->assertFalse(Role::load('authenticated')->hasPermission('use openintranet assistant'));
    $this->assertFalse(Role::load('authenticated')->hasPermission('access deepchat api'));
    $this->assertTrue(Role::load('employee')->hasPermission('access deepchat api'));

    AiAssistant::load('openintranet_assistant')->createDuplicate()
      ->set('id', 'other')
      ->set('roles', ['authenticated' => 'authenticated'])
      ->save();
    $this->apply('setOpenIntranetAssistantRoles', 'employee, authenticated');
    $this->apply('setOpenIntranetAssistantRoles', 'employee');
    $this->assertTrue(Role::load('authenticated')->hasPermission('access deepchat api'));
  }

  /**
   * Tests that a failed roles run changes nothing and a repeat is harmless.
   */
  public function testRolesFailureAndRerun(): void {
    $this->apply('setOpenIntranetAssistantRoles', 'employee');
    $this->apply('setOpenIntranetAssistantRoles', 'employee');
    $this->assertSame(['employee' => 'employee'], AiAssistant::load('openintranet_assistant')->get('roles'));

    try {
      $this->apply('setOpenIntranetAssistantRoles', 'authenticated,missing');
      $this->fail('The action accepted a missing role.');
    }
    catch (ConfigActionException) {
    }

    $this->assertSame(['employee' => 'employee'], AiAssistant::load('openintranet_assistant')->get('roles'));
    $this->assertFalse(Role::load('authenticated')->hasPermission('use openintranet assistant'));
    $this->assertTrue(Role::load('employee')->hasPermission('use openintranet assistant'));
  }

  /**
   * Tests a provider that declares its key setting and default models.
   */
  public function testProviderDefaults(): void {
    $this->apply('setupOpenIntranetAssistantProvider', ['provider' => 'openai', 'model' => '', 'api_key_env' => '']);

    $key = Key::load('openintranet_ai_openai');
    $this->assertSame('env', $key->get('key_provider'));
    $this->assertSame('OPENAI_API_KEY', $key->get('key_provider_settings')['env_variable']);
    $this->assertArrayNotHasKey('key_value', $key->get('key_provider_settings'));
    $this->assertSame('openintranet_ai_openai', $this->config('ai_provider_openai.settings')->get('api_key'));
    $this->assertSame('api_key', $this->config('openintranet_ai_assistant.settings')->get('provider_key_settings.openai'));

    /** @var \Drupal\ai\Plugin\ProviderProxy&\Drupal\ai\AiProviderInterface $provider */
    $provider = $this->container->get('ai.provider')->createInstance('openai');
    $expected = $provider->getSetupData()['default_models']['chat_with_tools'];
    $this->assertNotSame('', $expected);

    $default = $this->config('ai.settings')->get('default_providers.chat_with_tools');
    $this->assertSame('openai', $default['provider_id']);
    $this->assertSame($expected, $default['model_id']);
    $this->assertSame($expected, $this->config('ai.settings')->get('default_providers.chat.model_id'));

    $assistant = AiAssistant::load('openintranet_assistant');
    $this->assertSame('openai', $assistant->get('llm_provider'));
    $this->assertSame($expected, $assistant->get('llm_model'));
  }

  /**
   * Tests a chosen model and variable, an existing default and a re-run.
   */
  public function testExplicitValuesAndRerun(): void {
    $this->config('ai.settings')->set('default_providers.chat_with_tools', [
      'provider_id' => 'other',
      'model_id' => 'other-model',
    ])->save();
    $values = ['provider' => 'openai', 'model' => 'gpt-test', 'api_key_env' => 'INTRANET_OPENAI_KEY'];

    $this->apply('setupOpenIntranetAssistantProvider', $values);
    $this->apply('setupOpenIntranetAssistantProvider', $values);

    $this->assertSame('INTRANET_OPENAI_KEY', Key::load('openintranet_ai_openai')->get('key_provider_settings')['env_variable']);
    $this->assertCount(1, Key::loadMultiple());
    $this->assertSame('other', $this->config('ai.settings')->get('default_providers.chat_with_tools.provider_id'));
    $this->assertSame('gpt-test', AiAssistant::load('openintranet_assistant')->get('llm_model'));
  }

  /**
   * Tests a provider that declares nothing: no key setting, no default model.
   */
  public function testProviderWithoutSetupData(): void {
    $values = [
      'provider' => 'oi_test',
      'model' => '',
      'api_key_env' => self::ENV,
      'key_setting' => 'token',
    ];

    try {
      $this->apply('setupOpenIntranetAssistantProvider', $values);
      $this->fail('The action accepted a provider without a model.');
    }
    catch (ConfigActionException $e) {
      $this->assertStringContainsString('names no default model', $e->getMessage());
    }

    $this->apply('setupOpenIntranetAssistantProvider', ['model' => 'oi-test-model'] + $values);

    $this->assertSame('openintranet_ai_oi_test', $this->config('openintranet_ai_assistant_test.settings')->get('token'));
    $this->assertSame('token', $this->config('openintranet_ai_assistant.settings')->get('provider_key_settings.oi_test'));
    $this->assertSame('oi-test-model', AiAssistant::load('openintranet_assistant')->get('llm_model'));

    $availability = $this->container->get(AssistantAvailabilityInterface::class);
    $result = $availability->access('openintranet_assistant');
    $this->assertInstanceOf(AccessResultReasonInterface::class, $result);
    $this->assertTrue($result->isForbidden());
    $this->assertStringContainsString('key is empty', (string) $result->getReason());

    putenv(self::ENV . '=test-secret');
    $this->assertTrue($availability->access('openintranet_assistant')->isAllowed());
  }

  /**
   * Tests that an unknown provider fails before anything changes.
   */
  public function testUnknownProvider(): void {
    try {
      $this->apply('setupOpenIntranetAssistantProvider', ['provider' => 'nope', 'model' => 'x', 'api_key_env' => '']);
      $this->fail('The action accepted an unknown provider.');
    }
    catch (ConfigActionException) {
    }

    $this->assertSame([], Key::loadMultiple());
    $this->assertSame('__default__', AiAssistant::load('openintranet_assistant')->get('llm_provider'));
  }

  /**
   * Applies an action to the assistant.
   *
   * @param string $action
   *   The config action plugin ID.
   * @param mixed $value
   *   The value passed to the action.
   */
  private function apply(string $action, mixed $value): void {
    $this->container->get('plugin.manager.config_action')->applyAction($action, self::ASSISTANT, $value);
  }

}
