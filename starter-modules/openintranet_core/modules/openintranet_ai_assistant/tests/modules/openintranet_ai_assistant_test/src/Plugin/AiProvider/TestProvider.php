<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant_test\Plugin\AiProvider;

use Drupal\ai\Attribute\AiProvider;
use Drupal\ai\Base\AiProviderClientBase;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatInterface;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\OperationType\Chat\ChatOutput;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A provider that declares no setup data and keeps its key in "token".
 */
#[AiProvider(
  id: 'oi_test',
  label: new TranslatableMarkup('Open Intranet test provider'),
)]
final class TestProvider extends AiProviderClientBase implements ChatInterface {

  /**
   * {@inheritdoc}
   */
  public function getConfig(): ImmutableConfig {
    return $this->configFactory->get('openintranet_ai_assistant_test.settings');
  }

  /**
   * {@inheritdoc}
   */
  public function getApiDefinition(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getModelSettings(string $model_id, array $generalConfig = []): array {
    return $generalConfig;
  }

  /**
   * {@inheritdoc}
   */
  public function getConfiguredModels(?string $operation_type = NULL, array $capabilities = []): array {
    return ['oi-test-model' => 'Test model'];
  }

  /**
   * {@inheritdoc}
   */
  public function isUsable(?string $operation_type = NULL, array $capabilities = []): bool {
    return '' !== (string) $this->getConfig()->get('token');
  }

  /**
   * {@inheritdoc}
   */
  public function getSupportedOperationTypes(): array {
    return ['chat'];
  }

  /**
   * {@inheritdoc}
   */
  public function setAuthentication(mixed $authentication): void {
  }

  /**
   * Returns a fixed reply.
   *
   * @param array<mixed>|string|\Drupal\ai\OperationType\Chat\ChatInput $input
   *   The chat input.
   * @param string $model_id
   *   The model ID.
   * @param array<string> $tags
   *   Extra tags.
   *
   * @return \Drupal\ai\OperationType\Chat\ChatOutput
   *   The canned test reply.
   */
  public function chat(array|string|ChatInput $input, string $model_id, array $tags = []): ChatOutput {
    return new ChatOutput(new ChatMessage('assistant', 'Test reply'), [], []);
  }

}
