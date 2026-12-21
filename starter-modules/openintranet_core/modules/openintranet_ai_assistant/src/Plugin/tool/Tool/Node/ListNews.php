<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Plugin\tool\Tool\Node;

use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Retrieval\Node\NodeSummaryBuilder;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;

/**
 * Lists the latest news.
 */
#[Tool(
  id: self::ID,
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
   * The plugin ID of the tool.
   */
  private const string ID = 'openintranet_ai_assistant:list_news';

  /**
   * The content type of news items.
   */
  private const string ARTICLE_BUNDLE = 'article';

  /**
   * The sort direction that puts the newest first.
   */
  private const string DESCENDING = 'DESC';

  /**
   * {@inheritdoc}
   */
  protected function bundle(): string {
    return self::ARTICLE_BUNDLE;
  }

  /**
   * {@inheritdoc}
   */
  protected function alterQuery(QueryInterface $query, array $values): void {
    $query->sort(NodeSummaryBuilder::CREATED_FIELD, self::DESCENDING);
  }

  /**
   * {@inheritdoc}
   */
  protected function emptyMessage(array $values): TranslatableMarkup {
    return new TranslatableMarkup('There are no news items.');
  }

}
