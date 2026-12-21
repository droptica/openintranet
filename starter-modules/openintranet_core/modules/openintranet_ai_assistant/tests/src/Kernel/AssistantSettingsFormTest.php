<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Kernel;

use Drupal\ai_assistant_api\Entity\AiAssistant;
use Drupal\Core\Form\FormState;
use Drupal\Core\Url;
use Drupal\key\Entity\Key;
use Drupal\openintranet_ai_assistant\Form\AssistantSettingsForm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the assistant settings form.
 */
#[Group('openintranet_ai_assistant')]
#[RunTestsInSeparateProcesses]
final class AssistantSettingsFormTest extends AssistantKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['ai_agents'];

  /**
   * Tests access, saving and validation.
   */
  public function testForm(): void {
    $this->container->get('router.builder')->rebuild();
    $url = Url::fromRoute('openintranet_ai_assistant.settings');

    $this->assertFalse($url->access($this->createEmployee()));
    $this->assertTrue($url->access($this->createEmployee(['administer openintranet assistant'])));

    $form = $this->container->get('form_builder')->getForm(AssistantSettingsForm::class);
    $this->assertStringContainsString('The chat is hidden', (string) $form['status']['#markup']);
    $this->assertContains('config:ai_assistant_api.ai_assistant.openintranet_assistant', $form['#cache']['tags']);
    $this->assertContains('user.permissions', $form['#cache']['contexts']);

    $form_state = (new FormState())->setValues([
      'flood_limit' => 50,
      'flood_window' => 1800,
      'max_continue_rounds' => 2,
      'suggestions' => "  Who is new?\r\n\r\nWhere is the canteen?  \n",
      'stream' => 1,
    ]);
    $this->container->get('form_builder')->submitForm(AssistantSettingsForm::class, $form_state);

    $this->assertSame([], $form_state->getErrors());
    $this->assertSame(['Who is new?', 'Where is the canteen?'], $this->config('openintranet_ai_assistant.settings')->get('suggestions'));
    $settings = $this->config('openintranet_ai_assistant.settings');
    $this->assertSame(50, $settings->get('flood_limit'));
    $this->assertSame(1800, $settings->get('flood_window'));
    $this->assertSame(2, $settings->get('max_continue_rounds'));
    $this->assertTrue($settings->get('stream'));

    $form_state = (new FormState())->setValues([
      'flood_limit' => 50,
      'flood_window' => 1800,
      'max_continue_rounds' => 2,
      'suggestions' => 'Who is new?',
      'stream' => NULL,
    ]);
    $this->container->get('form_builder')->submitForm(AssistantSettingsForm::class, $form_state);
    $this->assertSame([], $form_state->getErrors());
    $this->assertFalse($this->config('openintranet_ai_assistant.settings')->get('stream'));

    $form_state = (new FormState())->setValues([
      'flood_limit' => 0,
      'flood_window' => 1800,
      'max_continue_rounds' => 2,
    ]);
    $this->container->get('form_builder')->submitForm(AssistantSettingsForm::class, $form_state);

    $this->assertArrayHasKey('flood_limit', $form_state->getErrors());
    $this->assertSame(50, $this->container->get('config.storage')->read('openintranet_ai_assistant.settings')['flood_limit']);
  }

  /**
   * Tests that more than four suggested questions are rejected.
   */
  public function testTooManySuggestions(): void {
    $form_state = (new FormState())->setValues([
      'flood_limit' => 30,
      'flood_window' => 3600,
      'max_continue_rounds' => 3,
      'suggestions' => "One?\nTwo?\nThree?\nFour?\nFive?",
    ]);
    $this->container->get('form_builder')->submitForm(AssistantSettingsForm::class, $form_state);

    $this->assertSame('Enter at most 4 questions.', strip_tags((string) ($form_state->getErrors()['suggestions'] ?? '')));
    $this->assertCount(4, $this->container->get('config.storage')->read('openintranet_ai_assistant.settings')['suggestions']);
  }

  /**
   * Tests that out-of-range limits are rejected and nothing is saved.
   *
   * @param string $field
   *   The field expected to carry the error.
   * @param int $value
   *   The invalid value.
   */
  #[DataProvider('invalidLimits')]
  public function testInvalidLimit(string $field, int $value): void {
    $form_state = (new FormState())->setValues([
      'flood_limit' => 50,
      'flood_window' => 1800,
      'max_continue_rounds' => 2,
      $field => $value,
    ]);
    $this->container->get('form_builder')->submitForm(AssistantSettingsForm::class, $form_state);

    $this->assertArrayHasKey($field, $form_state->getErrors());
    $stored = $this->container->get('config.storage')->read('openintranet_ai_assistant.settings');
    $this->assertSame(30, $stored['flood_limit']);
    $this->assertSame(3600, $stored['flood_window']);
    $this->assertSame(3, $stored['max_continue_rounds']);
  }

  /**
   * Tests that the schema rejects limits that would block every message.
   *
   * @param string $field
   *   The setting.
   * @param int|null $value
   *   The invalid value.
   */
  #[DataProvider('invalidStoredLimits')]
  public function testInvalidStoredLimit(string $field, ?int $value): void {
    $data = $this->config('openintranet_ai_assistant.settings')->getRawData();
    $data[$field] = $value;
    $violations = $this->container->get('config.typed')
      ->createFromNameAndData('openintranet_ai_assistant.settings', $data)
      ->validate();

    $this->assertSame([$field], array_values(array_unique(array_map(
      static fn($violation): string => $violation->getPropertyPath(),
      iterator_to_array($violations),
    ))));
  }

  /**
   * Provides stored limits the schema rejects.
   *
   * @return array<string, array{string, int|null}>
   *   The setting and the value.
   */
  public static function invalidStoredLimits(): array {
    return [
      'no messages' => ['flood_limit', 0],
      'missing limit' => ['flood_limit', NULL],
      'window below one minute' => ['flood_window', 59],
      'more than ten extra steps' => ['max_continue_rounds', 11],
    ];
  }

  /**
   * Provides invalid limits.
   *
   * @return array<string, array{string, int}>
   *   The field and the value.
   */
  public static function invalidLimits(): array {
    return [
      'window below one minute' => ['flood_window', 59],
      'more than ten extra steps' => ['max_continue_rounds', 11],
      'negative extra steps' => ['max_continue_rounds', -1],
    ];
  }

  /**
   * Tests the status line once a provider can answer.
   */
  public function testStatusWithWorkingProvider(): void {
    $env = 'OPENINTRANET_AI_ASSISTANT_FORM_TEST_KEY';
    putenv($env . '=secret');
    Key::create([
      'id' => 'openintranet_ai_oi_test',
      'label' => 'Test key',
      'key_type' => 'authentication',
      'key_provider' => 'env',
      'key_provider_settings' => ['env_variable' => $env, 'base64_encoded' => FALSE, 'strip_line_breaks' => TRUE],
    ])->save();
    $this->config('openintranet_ai_assistant_test.settings')->set('token', 'openintranet_ai_oi_test')->save();
    $this->config('openintranet_ai_assistant.settings')->set('provider_key_settings.oi_test', 'token')->save();
    $assistant = $this->container->get('entity_type.manager')->getStorage('ai_assistant')->load('openintranet_assistant');
    $this->assertInstanceOf(AiAssistant::class, $assistant);
    $assistant->set('llm_provider', 'oi_test')->set('llm_model', 'oi-test-model')->save();

    try {
      $form = $this->container->get('form_builder')->getForm(AssistantSettingsForm::class);
      $this->assertStringContainsString('The assistant is available.', (string) $form['status']['#markup']);
    }
    finally {
      putenv($env);
    }
  }

}
