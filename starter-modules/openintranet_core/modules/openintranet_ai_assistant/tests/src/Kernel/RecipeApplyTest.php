<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Kernel;

use Drupal\ai_assistant_api\Entity\AiAssistant;
use Drupal\block\Entity\Block;
use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Recipe\InputCollectorInterface;
use Drupal\Core\Recipe\Recipe;
use Drupal\Core\Recipe\RecipeRunner;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\key\Entity\Key;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Tests applying the assistant recipes.
 */
#[Group('openintranet_ai_assistant')]
#[RunTestsInSeparateProcesses]
final class RecipeApplyTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user'];

  /**
   * {@inheritdoc}
   *
   * Contrib modules the recipe installs ship settings without a schema.
   */
  // phpcs:ignore DrupalPractice.Objects.StrictSchemaDisabled.StrictConfigSchema
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installConfig('user');
    $this->config('core.menu.static_menu_link_overrides')->set('definitions', [])->save();
    Role::create(['id' => 'employee', 'label' => 'Employee'])->save();
    $this->container->get('theme_installer')->install(['openintranet_theme']);
    $this->config('system.site')
      ->set('langcode', 'en')
      ->set('name', 'Test')
      ->set('mail', 'test@example.com')
      ->set('uuid', $this->container->get(UuidInterface::class)->generate())
      ->save();
  }

  /**
   * Tests the OpenAI recipe with its defaults.
   */
  public function testOpenAiDefaults(): void {
    $this->apply('openintranet_ai_assistant_openai');

    $this->assertProviderApplied('openai', 'gpt-5.6-terra', 'OPENAI_API_KEY');
    $this->assertSame(['authenticated' => 'authenticated'], AiAssistant::load('openintranet_assistant')->get('roles'));
    $this->assertTrue(Role::load('authenticated')->hasPermission('use openintranet assistant'));
    $this->assertNotNull(Block::load('openintranet_theme_ai_assistant'));
    $this->assertNotNull($this->container->get('entity_type.manager')->getStorage('ai_agent')->load('openintranet_assistant'));
  }

  /**
   * Tests chosen roles, model and variable.
   */
  public function testOpenAiInputs(): void {
    $this->apply('openintranet_ai_assistant_openai', [
      'openintranet_ai_assistant.roles' => 'employee',
      'openintranet_ai_assistant_openai.model' => 'gpt-test',
      'openintranet_ai_assistant_openai.api_key_env' => 'INTRANET_OPENAI_KEY',
    ]);

    $this->assertProviderApplied('openai', 'gpt-test', 'INTRANET_OPENAI_KEY');
    $this->assertSame(['employee' => 'employee'], AiAssistant::load('openintranet_assistant')->get('roles'));
    $this->assertTrue(Role::load('employee')->hasPermission('use openintranet assistant'));
    $this->assertFalse(Role::load('authenticated')->hasPermission('use openintranet assistant'));
  }

  /**
   * Tests the Anthropic recipe with its defaults.
   */
  public function testAnthropicDefaults(): void {
    $this->apply('openintranet_ai_assistant_anthropic');

    $this->assertProviderApplied('anthropic', 'claude-sonnet-5-5', 'ANTHROPIC_API_KEY');
  }

  /**
   * Tests the amazee.io recipe with a key variable, which needs no trial.
   */
  public function testAmazeeioWithVariable(): void {
    $this->apply('openintranet_ai_assistant_amazeeio', ['openintranet_ai_assistant_amazeeio.api_key_env' => 'AMAZEE_KEY']);

    $this->assertProviderApplied('amazeeio', 'chat', 'AMAZEE_KEY');
  }

  /**
   * Tests that another provider recipe switches the provider, not the roles.
   */
  public function testSwitchProvider(): void {
    $this->apply('openintranet_ai_assistant_openai', [
      'openintranet_ai_assistant.roles' => 'employee',
    ]);
    $this->apply('openintranet_ai_assistant_anthropic');

    $assistant = AiAssistant::load('openintranet_assistant');
    $this->assertSame(['employee' => 'employee'], $assistant->get('roles'));
    $this->assertSame('anthropic', $assistant->get('llm_provider'));
    $this->assertSame('claude-sonnet-5-5', $assistant->get('llm_model'));
    $this->assertNotNull(Key::load('openintranet_ai_openai'));
    $this->assertNotNull(Key::load('openintranet_ai_anthropic'));
  }

  /**
   * Tests that the key itself is refused where a variable name is expected.
   *
   * @param string $recipe
   *   The provider recipe.
   */
  #[DataProvider('providerRecipes')]
  public function testKeyInsteadOfVariableName(string $recipe): void {
    try {
      $this->apply($recipe, [$recipe . '.api_key_env' => 'sk-abc']);
      $this->fail('The recipe accepted an API key as the variable name.');
    }
    catch (ValidationFailedException $e) {
      $this->assertSame('sk-abc', $e->getValue()->getValue());
      $this->assertStringContainsString('name of the environment variable', (string) $e->getViolations()->get(0)->getMessage());
    }

    $this->assertFalse($this->container->get('module_handler')->moduleExists('openintranet_ai_assistant'));
  }

  /**
   * Provides the provider recipes.
   *
   * @return array<string, array{string}>
   *   Recipe names.
   */
  public static function providerRecipes(): array {
    return [
      'openai' => ['openintranet_ai_assistant_openai'],
      'anthropic' => ['openintranet_ai_assistant_anthropic'],
      'amazeeio' => ['openintranet_ai_assistant_amazeeio'],
    ];
  }

  /**
   * Asserts the assistant, defaults and key of an applied provider recipe.
   *
   * @param string $provider
   *   The provider ID.
   * @param string $model
   *   The expected model.
   * @param string $variable
   *   The expected environment variable of the key.
   */
  private function assertProviderApplied(string $provider, string $model, string $variable): void {
    $assistant = AiAssistant::load('openintranet_assistant');
    $this->assertSame($provider, $assistant->get('llm_provider'));
    $this->assertSame($model, $assistant->get('llm_model'));

    $key = Key::load('openintranet_ai_' . $provider);
    $this->assertSame('env', $key->get('key_provider'));
    $this->assertSame($variable, $key->get('key_provider_settings')['env_variable']);
    $this->assertSame($key->id(), $this->config('ai_provider_' . $provider . '.settings')->get('api_key'));

    $defaults = $this->config('ai.settings')->get('default_providers');
    foreach (['chat', 'chat_with_tools'] as $operation_type) {
      $this->assertSame($provider, $defaults[$operation_type]['provider_id'], $operation_type);
      $this->assertSame($model, $defaults[$operation_type]['model_id'], $operation_type);
    }
  }

  /**
   * Applies a recipe with the given inputs.
   *
   * @param string $recipe
   *   The recipe directory name.
   * @param array<string, string> $inputs
   *   Input values keyed by "recipe.input"; the rest use their defaults.
   */
  private function apply(string $recipe, array $inputs = []): void {
    $collector = $this->createMock(InputCollectorInterface::class);
    $collector->method('collectValue')->willReturnCallback(
      static fn(string $name, DataDefinitionInterface $definition, mixed $default): mixed => $inputs[$name] ?? $default,
    );
    $path = dirname($this->root) . '/recipes/' . $recipe;

    if (FALSE === is_dir($path)) {
      $this->markTestSkipped('The recipe is not installed next to the site: ' . $path);
    }

    $applied = Recipe::createFromDirectory($path);
    $applied->input->collectAll($collector);
    RecipeRunner::processRecipe($applied);
  }

}
