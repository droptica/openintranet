<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Document;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Retrieval\Summary\SummaryBuilderBase;
use Drupal\openintranet_ai_assistant\Retrieval\Text;
use Drupal\openintranet_ai_assistant\Retrieval\ViewableTextInterface;
use Drupal\openintranet_documents\OiDocumentInterface;

/**
 * Describes a document: title, folder, description and file name.
 */
final class DocumentSummaryBuilder extends SummaryBuilderBase {

  /**
   * Maximum length of the description.
   */
  private const int DESCRIPTION_LENGTH = 300;

  /**
   * The document field with its description.
   */
  private const string DESCRIPTION_FIELD = 'description';

  /**
   * The document field with its file.
   */
  private const string FILE_FIELD = 'file';

  /**
   * The document field with the time of its last change.
   */
  private const string CHANGED_FIELD = 'changed';

  /**
   * The document field with its folder.
   */
  private const string FOLDER_FIELD = 'folder';

  /**
   * The route of the page of a folder.
   */
  private const string FOLDER_ROUTE = 'openintranet_documents.folder.view';

  /**
   * The route parameter of that route.
   */
  private const string FOLDER_PARAMETER = 'oi_folder';

  /**
   * Constructs the builder.
   *
   * @param \Drupal\openintranet_ai_assistant\Retrieval\ViewableTextInterface $viewableText
   *   The viewable text reader.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   */
  public function __construct(
    private readonly ViewableTextInterface $viewableText,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function applies(ContentEntityInterface $entity): bool {
    return $entity instanceof OiDocumentInterface;
  }

  /**
   * {@inheritdoc}
   */
  public function build(ContentEntityInterface $entity, AccountInterface $account): array {
    assert($entity instanceof OiDocumentInterface);
    $description = $this->viewableText->text($entity, self::DESCRIPTION_FIELD, $account);
    $file = $this->viewableText->field($entity, self::FILE_FIELD, $account) ? $entity->getFile() : NULL;

    return [
      'id' => (int) $entity->id(),
      'title' => $entity->getTitle(),
      'folder' => $this->folder($entity, $account),
      'description' => NULL === $description ? NULL : Text::truncate($description, self::DESCRIPTION_LENGTH),
      'file' => $file?->getFilename(),
      'updated' => $this->day($this->viewableText->field($entity, self::CHANGED_FIELD, $account), $this->dateFormatter),
      'url' => $this->url($entity),
    ];
  }

  /**
   * The document's folder path and page, up to the first hidden parent.
   *
   * @param \Drupal\openintranet_documents\OiDocumentInterface $document
   *   The document.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account whose view access applies.
   *
   * @return array{path: string, url: string}|null
   *   The folder, or NULL when the document has none the account may view.
   */
  private function folder(OiDocumentInterface $document, AccountInterface $account): ?array {
    $folder = NULL === $this->viewableText->field($document, self::FOLDER_FIELD, $account) ? NULL : $document->getFolder();

    if (
      NULL === $folder
      || FALSE === $folder->access(Assistant::VIEW_OPERATION, $account)
    ) {
      return NULL;
    }

    $names = [];

    for ($current = $folder; NULL !== $current && TRUE === $current->access(Assistant::VIEW_OPERATION, $account); $current = $current->getParent()) {
      array_unshift($names, $current->getName());
    }

    return [
      'path' => implode(' / ', $names),
      'url' => Url::fromRoute(self::FOLDER_ROUTE, [self::FOLDER_PARAMETER => $folder->id()])->toString(),
    ];
  }

}
