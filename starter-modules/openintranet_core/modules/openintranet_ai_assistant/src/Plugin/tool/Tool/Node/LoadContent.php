<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Plugin\tool\Tool\Node;

use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\NodeInterface;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Plugin\tool\Tool\AssistantToolBase;
use Drupal\openintranet_ai_assistant\Retrieval\Text;
use Drupal\openintranet_ai_assistant\Retrieval\ViewableTextInterface;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Reads one page, news item, event or Knowledge Base article.
 */
#[Tool(
  id: self::ID,
  label: new TranslatableMarkup('Load content'),
  description: new TranslatableMarkup('Reads the full text of one page, news item, event or Knowledge Base article by its id (from search_content, list_news or list_events). Use it before answering from the content of a page.'),
  operation: ToolOperation::Read,
  permission: Assistant::PERMISSION,
  input_definitions: [
    'id' => new InputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('ID'),
      description: new TranslatableMarkup('The content id.'),
    ),
  ],
)]
final class LoadContent extends AssistantToolBase {

  /**
   * Most characters of text returned.
   */
  private const int TEXT_LENGTH = 8000;

  /**
   * The plugin ID of the tool.
   */
  private const string ID = 'openintranet_ai_assistant:load_content';

  /**
   * The node field with its title.
   */
  private const string TITLE_FIELD = 'title';

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The entity repository.
   */
  protected EntityRepositoryInterface $entityRepository;

  /**
   * The viewable text reader.
   */
  protected ViewableTextInterface $viewableText;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->entityTypeManager = $container->get(self::ENTITY_TYPE_MANAGER_SERVICE);
    $instance->entityRepository = $container->get(self::ENTITY_REPOSITORY_SERVICE);
    $instance->viewableText = $container->get(ViewableTextInterface::class);

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $node = $this->entityTypeManager->getStorage(self::NODE_ENTITY_TYPE)->load((int) $values['id']);

    $nodes = $node instanceof NodeInterface ? [$this->entityRepository->getTranslationFromContext($node)] : [];
    $rows = $this->rows($nodes, 1, function (NodeInterface $node): array {
      $texts = $this->viewableText->texts($node, $this->currentUser);
      unset($texts[self::TITLE_FIELD]);

      return [
        'summary' => NULL,
        'text' => Text::truncate(implode("\n\n", $texts), self::TEXT_LENGTH),
      ];
    });

    if ([] === $rows) {
      return ExecutableResult::failure(new TranslatableMarkup('No content with id @id is available to this user.', [
        '@id' => (int) $values['id'],
      ]));
    }

    return $this->output->item($rows[0]);
  }

}
