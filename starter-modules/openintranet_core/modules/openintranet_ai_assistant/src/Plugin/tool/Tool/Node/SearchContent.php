<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Plugin\tool\Tool\Node;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Plugin\tool\Tool\AssistantToolBase;
use Drupal\openintranet_ai_assistant\Retrieval\IndexSearchInterface;
use Drupal\openintranet_ai_assistant\Retrieval\MatchExcerptInterface;
use Drupal\openintranet_ai_assistant\Retrieval\Node\NodeSummaryBuilder;
use Drupal\openintranet_ai_assistant\Retrieval\Text;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Searches site content with the site search index.
 */
#[Tool(
  id: self::ID,
  label: new TranslatableMarkup('Search content'),
  description: new TranslatableMarkup('Searches intranet pages, news and Knowledge Base articles the user may read. Pass a few keywords, not a sentence. Returns title, content type, date, url and the text around the match. Use load_content to read one result in full.'),
  operation: ToolOperation::Read,
  permission: Assistant::PERMISSION,
  input_definitions: [
    'query' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Query'),
      description: new TranslatableMarkup('Keywords, in the language of the content.'),
    ),
    'content_type' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Content type'),
      description: new TranslatableMarkup('Optional machine name to search only one type: "article" (news), "knowledge_base_page" or "page".'),
      required: FALSE,
    ),
    'limit' => new InputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Limit'),
      description: new TranslatableMarkup('Number of results, @default by default, at most @max.', [
        '@default' => self::DEFAULT_LIMIT,
        '@max' => self::MAX_LIMIT,
      ]),
      required: FALSE,
    ),
  ],
)]
final class SearchContent extends AssistantToolBase {

  /**
   * The Search API index of site content.
   */
  private const string INDEX = 'db_index_content';

  /**
   * The plugin ID of the tool.
   */
  private const string ID = 'openintranet_ai_assistant:search_content';

  /**
   * The index search.
   */
  protected IndexSearchInterface $search;

  /**
   * The search hit check.
   */
  protected MatchExcerptInterface $matchExcerpt;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->search = $container->get(IndexSearchInterface::class);
    $instance->matchExcerpt = $container->get(MatchExcerptInterface::class);

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $query = $this->text($values, 'query');
    $words = Text::words($query);

    if ([] === $words) {
      return ExecutableResult::failure(new TranslatableMarkup('Pass at least one keyword of @count or more letters.', ['@count' => Text::MIN_SHORT_WORD_LENGTH]));
    }

    $limit = $this->limit($values);
    $conditions = [];

    if ('' !== (string) ($values['content_type'] ?? '')) {
      $conditions[] = [NodeSummaryBuilder::TYPE_FIELD, (string) $values['content_type']];
    }

    $entities = $this->search->search(self::INDEX, $query, $this->currentUser, $limit * self::CANDIDATE_FACTOR, $conditions);
    $rows = $this->rows($entities, $limit, function (ContentEntityInterface $entity) use ($words): ?array {
      $excerpt = $this->matchExcerpt->find($entity, $words, $this->currentUser);

      return NULL === $excerpt ? NULL : ['summary' => NULL, 'match' => $excerpt];
    });

    return $this->output->rows($rows, new TranslatableMarkup('No content matches "@query". Try other keywords or another language before saying nothing exists.', [
      '@query' => $query,
    ]));
  }

}
