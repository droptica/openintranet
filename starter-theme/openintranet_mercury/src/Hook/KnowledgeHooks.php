<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury\Hook;

use Drupal\Component\Utility\Unicode;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Knowledge area preprocess: the document browser (openintranet_documents).
 */
final class KnowledgeHooks {

  use StringTranslationTrait;

  /**
   * Phosphor icon and type label per file extension.
   */
  protected const FILE_TYPES = [
    'pdf' => ['file-pdf', 'PDF'],
    'doc' => ['file-doc', 'Word'],
    'docx' => ['file-doc', 'Word'],
    'odt' => ['file-doc', 'Text'],
    'xls' => ['file-xls', 'Excel'],
    'xlsx' => ['file-xls', 'Excel'],
    'ods' => ['file-xls', 'Spreadsheet'],
    'csv' => ['file-csv', 'CSV'],
    'ppt' => ['file-ppt', 'PowerPoint'],
    'pptx' => ['file-ppt', 'PowerPoint'],
    'jpg' => ['file-image', 'Image'],
    'jpeg' => ['file-image', 'Image'],
    'png' => ['file-image', 'Image'],
    'gif' => ['file-image', 'Image'],
    'webp' => ['file-image', 'Image'],
    'svg' => ['file-image', 'Image'],
    'zip' => ['file-zip', 'Archive'],
    'rar' => ['file-zip', 'Archive'],
    '7z' => ['file-zip', 'Archive'],
    'gz' => ['file-zip', 'Archive'],
    'txt' => ['file-text', 'Text'],
  ];

  public function __construct(
    protected AccountProxyInterface $currentUser,
    protected DateFormatterInterface $dateFormatter,
    protected RendererInterface $renderer,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for oi_documents_browser.
   *
   * Plain values for the theme's browser template: links, access-checked
   * edit links, file type, size and dates, so Twig needs no entity methods.
   */
  #[Hook('preprocess_oi_documents_browser')]
  public function preprocessDocumentsBrowser(array &$variables): void {
    // Dates are formatted in the user's time zone.
    $variables['#cache']['contexts'][] = 'timezone';
    $variables['#cache']['contexts'][] = 'user.permissions';
    $variables['can_add_folder'] = $this->currentUser->hasPermission('create oi_folder');
    $variables['can_add_document'] = $this->currentUser->hasPermission('create oi_document');

    $variables['folder_items'] = [];
    foreach ($variables['folders'] ?? [] as $folder) {
      if (!$folder instanceof EntityInterface) {
        continue;
      }
      $this->renderer->addCacheableDependency($variables, $folder);
      $stats = $variables['folder_stats'][$folder->id()] ?? [];
      $variables['folder_items'][] = [
        'id' => $folder->id(),
        'name' => $folder->label(),
        'url' => Url::fromRoute('openintranet_documents.folder.view', ['oi_folder' => $folder->id()])->toString(),
        'edit_url' => $this->editUrl($folder, 'entity.oi_folder.edit_modal', 'oi_folder', $variables),
        'folders' => (int) ($stats['folders'] ?? 0),
        'documents' => (int) ($stats['documents'] ?? 0),
      ] + $this->changed($folder);
    }

    $variables['document_items'] = [];
    foreach ($variables['documents'] ?? [] as $document) {
      if (!$document instanceof EntityInterface) {
        continue;
      }
      $this->renderer->addCacheableDependency($variables, $document);
      $file = method_exists($document, 'getFile') ? $document->getFile() : NULL;
      $extension = $file ? mb_strtolower(pathinfo($file->getFilename(), PATHINFO_EXTENSION)) : '';
      [$icon, $type] = $this->fileType($extension);
      $variables['document_items'][] = [
        'id' => $document->id(),
        'title' => $document->label(),
        'url' => $document->toUrl()->toString(),
        'download_url' => Url::fromRoute('openintranet_documents.download', ['oi_document' => $document->id()])->toString(),
        'edit_url' => $this->editUrl($document, 'entity.oi_document.edit_modal', 'oi_document', $variables),
        'filename' => $file?->getFilename(),
        'size' => $file && $file->getSize() ? (string) ByteSizeMarkup::create((int) $file->getSize()) : NULL,
        'icon' => $icon,
        'type' => $type,
      ] + $this->changed($document);
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for oi_documents_search.
   *
   * One flat list of folder and document results with plain values.
   */
  #[Hook('preprocess_oi_documents_search')]
  public function preprocessDocumentsSearch(array &$variables): void {
    // Dates are formatted in the user's time zone.
    $variables['#cache']['contexts'][] = 'timezone';
    $variables['result_items'] = [];
    foreach ($variables['results'] ?? [] as $result) {
      $entity = $result['entity'] ?? NULL;
      if (!$entity instanceof EntityInterface) {
        continue;
      }
      $this->renderer->addCacheableDependency($variables, $entity);
      $is_folder = ($result['type'] ?? '') === 'folder';
      $parent = $is_folder
        ? (method_exists($entity, 'getParent') ? $entity->getParent() : NULL)
        : (method_exists($entity, 'getFolder') ? $entity->getFolder() : NULL);
      if ($parent instanceof EntityInterface) {
        $this->renderer->addCacheableDependency($variables, $parent);
      }
      $description = method_exists($entity, 'getDescription') ? trim((string) $entity->getDescription()) : '';
      $item = [
        'is_folder' => $is_folder,
        'name' => $entity->label(),
        'url' => $is_folder
          ? Url::fromRoute('openintranet_documents.folder.view', ['oi_folder' => $entity->id()])->toString()
          : $entity->toUrl()->toString(),
        'description' => $description !== '' ? Unicode::truncate($description, 140, TRUE, TRUE) : NULL,
        'parent' => $parent instanceof EntityInterface ? $parent->label() : NULL,
        'icon' => 'folder',
        'type' => (string) $this->t('Folder'),
        'size' => NULL,
      ] + $this->changed($entity);
      if (!$is_folder) {
        $file = method_exists($entity, 'getFile') ? $entity->getFile() : NULL;
        $extension = $file ? mb_strtolower(pathinfo($file->getFilename(), PATHINFO_EXTENSION)) : '';
        [$item['icon'], $item['type']] = $this->fileType($extension);
        $item['size'] = $file && $file->getSize() ? (string) ByteSizeMarkup::create((int) $file->getSize()) : NULL;
      }
      $variables['result_items'][] = $item;
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for oi_document_view.
   *
   * Access-checked edit link and the file type icon for the theme template.
   */
  #[Hook('preprocess_oi_document_view')]
  public function preprocessDocumentView(array &$variables): void {
    $document = $variables['document'] ?? NULL;
    $variables['edit_url'] = NULL;
    $variables['file_type_icon'] = 'file';
    $variables['file_type_label'] = NULL;
    if (!$document instanceof EntityInterface) {
      return;
    }
    $access = $document->access('update', NULL, TRUE);
    $this->renderer->addCacheableDependency($variables, $access);
    if ($access->isAllowed()) {
      $variables['edit_url'] = Url::fromRoute('entity.oi_document.edit_form', ['oi_document' => $document->id()])->toString();
    }
    $extension = mb_strtolower((string) ($variables['file_info']['extension'] ?? ''));
    if ($extension !== '') {
      [$variables['file_type_icon'], $variables['file_type_label']] = $this->fileType($extension);
    }
  }

  /**
   * Returns the icon and type label for a file extension.
   *
   * @return array{0: string, 1: string}
   *   The Phosphor icon id and the type label.
   */
  protected function fileType(string $extension): array {
    if (isset(self::FILE_TYPES[$extension])) {
      [$icon, $label] = self::FILE_TYPES[$extension];
      // Product names and acronyms stay as they are; generic words are
      // translated (literal t() calls, so the strings are extractable).
      $label = match ($label) {
        'Text' => (string) $this->t('Text'),
        'Spreadsheet' => (string) $this->t('Spreadsheet'),
        'Image' => (string) $this->t('Image'),
        'Archive' => (string) $this->t('Archive'),
        default => $label,
      };
      return [$icon, $label];
    }
    return ['file', $extension !== '' ? mb_strtoupper($extension) : (string) $this->t('Link')];
  }

  /**
   * Returns the modal edit URL when the user may update the entity.
   */
  protected function editUrl(EntityInterface $entity, string $route, string $parameter, array &$variables): ?string {
    $access = $entity->access('update', NULL, TRUE);
    $this->renderer->addCacheableDependency($variables, $access);
    return $access->isAllowed() ? Url::fromRoute($route, [$parameter => $entity->id()])->toString() : NULL;
  }

  /**
   * Returns the changed date as display text and ISO 8601.
   *
   * @return array{changed: string|null, changed_iso: string|null}
   *   The formatted dates.
   */
  protected function changed(EntityInterface $entity): array {
    if (!method_exists($entity, 'getChangedTime')) {
      return ['changed' => NULL, 'changed_iso' => NULL];
    }
    $time = (int) $entity->getChangedTime();
    return [
      'changed' => $this->dateFormatter->format($time, 'event_date_long'),
      'changed_iso' => $this->dateFormatter->format($time, 'custom', 'c'),
    ];
  }

}
