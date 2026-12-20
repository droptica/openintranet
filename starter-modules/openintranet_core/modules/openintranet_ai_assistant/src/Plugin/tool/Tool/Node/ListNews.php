<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Plugin\tool\Tool\Node;

use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;

/**
 * Lists the latest news.
 */
#[Tool(
  id: 'openintranet_ai_assistant:list_news',
  label: new TranslatableMarkup('List news'),
  description: new TranslatableMarkup('Lists the latest intranet news, newest first, with date, summary and url. Use search_content to find news about a topic.'),
  operation: ToolOperation::Read,
  permission: Assistant::PERMISSION,
  input_definitions: [
    'limit' => new InputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Limit'),
      description: new TranslatableMarkup('Number of news items, @default by default, at most @max.', [
        '@default' => self::DEFAULT_LIMIT,
        '@max' => self::MAX_LIMIT,
      ]),
      required: FALSE,
    ),
  ],
)]
final class ListNews extends NodeListToolBase {

  /**
   * {@inheritdoc}
   */
  protected function bundle(): string {
    return 'article';
  }

  /**
   * {@inheritdoc}
   */
  protected function alterQuery(QueryInterface $query, array $values): void {
    $query->sort('created', 'DESC');
  }

  /**
   * {@inheritdoc}
   */
  protected function emptyMessage(array $values): TranslatableMarkup {
    return new TranslatableMarkup('There are no news items.');
  }

}
