<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Plugin\tool\Tool\Document;

use Drupal\Core\Database\Connection;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Plugin\tool\Tool\AssistantToolBase;
use Drupal\openintranet_ai_assistant\Retrieval\Text;
use Drupal\openintranet_documents\Service\OiDocumentManagerInterface;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Finds documents the way the document library search does.
 */
#[Tool(
  id: self::ID,
  label: new TranslatableMarkup('Find documents'),
  description: new TranslatableMarkup('Finds documents in the library by title, description or file name. Returns title, folder (path and the url of its page), description, file name and url. Pass one or two words: the text must appear as written.'),
  operation: ToolOperation::Read,
  permission: Assistant::PERMISSION,
  input_definitions: [
    'query' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Query'),
      description: new TranslatableMarkup('A word or phrase from the title, description or file name.'),
    ),
    'limit' => new InputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Limit'),
      description: new TranslatableMarkup('Number of documents, @default by default, at most @max.', [
        '@default' => self::DEFAULT_LIMIT,
        '@max' => self::MAX_LIMIT,
      ]),
      required: FALSE,
    ),
  ],
)]
final class FindDocuments extends AssistantToolBase {

  /**
   * Most library matches checked.
   */
  private const int MAX_CANDIDATES = 1000;

  /**
   * The plugin ID of the tool.
   */
  private const string ID = 'openintranet_ai_assistant:find_documents';

  /**
   * The ID of the database service.
   */
  private const string DATABASE_SERVICE = 'database';

  /**
   * The ID of the document manager service.
   */
  private const string DOCUMENT_MANAGER_SERVICE = 'openintranet_documents.document_manager';

  /**
   * The entry of a document search with its documents.
   */
  private const string RESULTS = 'results';

  /**
   * The document manager.
   */
  protected OiDocumentManagerInterface $documentManager;

  /**
   * The database connection.
   */
  protected Connection $database;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->database = $container->get(self::DATABASE_SERVICE);
    $instance->documentManager = $container->get(self::DOCUMENT_MANAGER_SERVICE);

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $query = $this->text($values, 'query');

    if ([] === Text::words($query)) {
      return ExecutableResult::failure(new TranslatableMarkup('Pass a word of @count or more letters.', ['@count' => Text::MIN_SHORT_WORD_LENGTH]));
    }

    $matches = $this->documentManager->search($this->database->escapeLike($query), self::MAX_CANDIDATES);
    $rows = $this->rows($matches[self::RESULTS], $this->limit($values));

    return $this->output->rows($rows, new TranslatableMarkup('No document matches "@query".', [
      '@query' => $query,
    ]));
  }

}
