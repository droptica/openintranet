<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Document;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\openintranet_ai_assistant\Retrieval\Summary\SummaryBuilderBase;
use Drupal\openintranet_ai_assistant\Retrieval\Text;
use Drupal\openintranet_ai_assistant\Retrieval\ViewableTextInterface;
use Drupal\openintranet_documents\OiDocumentInterface;
use Drupal\openintranet_documents\OiFolderInterface;

/**
 * Describes a document: title, folder, description and file name.
 */
final class DocumentSummaryBuilder extends SummaryBuilderBase {

  /**
   * Maximum length of the description.
   */
  private const int DESCRIPTION_LENGTH = 300;

  /**
   * Constructs the builder.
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
    $description = $this->viewableText->text($entity, 'description', $account);
    $file = $this->viewableText->field($entity, 'file', $account) ? $entity->getFile() : NULL;

    return [
      'id' => (int) $entity->id(),
      'title' => $entity->getTitle(),
      'folder' => $this->folder($entity, $account),
      'description' => NULL === $description ? NULL : Text::truncate($description, self::DESCRIPTION_LENGTH),
      'file' => $file?->getFilename(),
      'updated' => $this->date($entity, 'changed', $account),
      'url' => $this->url($entity),
    ];
  }

  /**
   * The document's folder path and page, up to the first hidden parent.
   *
   * @return array{path: string, url: string}|null
   *   The folder, or NULL when the document has none the account may view.
   */
  private function folder(OiDocumentInterface $document, AccountInterface $account): ?array {
    $folder = NULL === $this->viewableText->field($document, 'folder', $account) ? NULL : $document->getFolder();

    if (
      NULL === $folder
      || FALSE === $this->isFolderViewable($folder, $account)
    ) {
      return NULL;
    }

    $names = [];

    for ($current = $folder; NULL !== $current && TRUE === $this->isFolderViewable($current, $account); $current = $current->getParent()) {
      array_unshift($names, $current->getName());
    }

    return [
      'path' => implode(' / ', $names),
      'url' => Url::fromRoute('openintranet_documents.folder.view', ['oi_folder' => $folder->id()])->toString(),
    ];
  }

  /**
   * Whether the folder is active and the account may view it.
   */
  private function isFolderViewable(OiFolderInterface $folder, AccountInterface $account): bool {
    return TRUE === $folder->isActive()
      && TRUE === $folder->access('view', $account);
  }

  /**
   * Formats a timestamp field the account may view as a date.
   */
  private function date(ContentEntityInterface $entity, string $field_name, AccountInterface $account): ?string {
    $items = $this->viewableText->field($entity, $field_name, $account);

    if (NULL === $items) {
      return NULL;
    }

    return $this->dateFormatter->format((int) $items->value, 'custom', 'Y-m-d');
  }

}
