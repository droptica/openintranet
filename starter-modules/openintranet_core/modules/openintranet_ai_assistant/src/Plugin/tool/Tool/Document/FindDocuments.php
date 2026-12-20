<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Plugin\tool\Tool\Document;

use Drupal\Core\Database\Connection;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Plugin\tool\Tool\AssistantToolBase;
use Drupal\openintranet_ai_assistant\Retrieval\Text;
use Drupal\openintranet_documents\OiDocumentInterface;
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
  id: 'openintranet_ai_assistant:find_documents',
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
   * Library matches fetched per page.
   */
  private const int PAGE = 100;

  /**
   * Most library matches checked before giving up.
   */
  private const int MAX_CANDIDATES = 1000;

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
    $instance->database = $container->get('database');
    $instance->documentManager = $container->get('openintranet_documents.document_manager');

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $query = trim((string) $values['query']);

    if ([] === Text::words($query)) {
      return ExecutableResult::failure(new TranslatableMarkup('Pass a word of @count or more letters.', ['@count' => Text::MIN_WORD_LENGTH]));
    }

    $rows = $this->rows($this->candidates($query), $this->limit($values), fn(OiDocumentInterface $document): ?array => TRUE === $this->isFolderViewable($document) ? [] : NULL);

    return $this->output->rows($rows, new TranslatableMarkup('No document matches "@query".', [
      '@query' => $query,
    ]));
  }

  /**
   * Yields the library's matches page by page.
   *
   * @return \Generator<\Drupal\openintranet_documents\OiDocumentInterface>
   *   The matching documents, by title.
   */
  private function candidates(string $query): \Generator {
    $pattern = $this->database->escapeLike($query);

    for ($offset = 0; $offset < self::MAX_CANDIDATES; $offset += self::PAGE) {
      $page = $this->documentManager->search($pattern, self::PAGE, $offset);

      foreach ($page['results'] as $document) {
        if ($document instanceof OiDocumentInterface) {
          yield $document;
        }
      }

      if ($page['total'] <= $offset + self::PAGE) {
        return;
      }
    }
  }

  /**
   * Whether the document's folder, if any, is active and viewable.
   */
  private function isFolderViewable(OiDocumentInterface $document): bool {
    $folder = $document->getFolder();

    return NULL === $folder
      || (
        TRUE === $folder->isActive()
        && TRUE === $folder->access('view', $this->currentUser)
      );
  }

}
