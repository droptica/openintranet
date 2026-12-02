<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury\Hook;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\file\FileInterface;
use Drupal\image\ImageStyleInterface;
use Drupal\user\UserInterface;
use Drupal\views\ViewExecutable;

/**
 * People area: user templates, directory, organization chart.
 *
 * Prepares plain values (name, initials, picture, position, contact data) so
 * the user templates can hand them to the person-card and avatar components.
 */
final class PeopleHooks {

  use StringTranslationTrait;
  use UserNameTrait;

  /**
   * Image style used for profile pictures in cards and the profile summary.
   */
  protected const PICTURE_STYLE = 'user_profile';

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected RendererInterface $renderer,
    protected FileUrlGeneratorInterface $fileUrlGenerator,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for user.
   *
   * Display name, initials, picture, position and contact data as plain
   * values. Every value respects field and entity access, and the access
   * results are added as cacheable dependencies. Field values are given only
   * when the field is shown in the view mode's display (Manage display), as
   * the old theme's content-based templates did; the name is always given
   * (it is the person's display name) and the e-mail address follows core's
   * "view user email addresses" permission.
   */
  #[Hook('preprocess_user')]
  public function preprocessUser(array &$variables): void {
    $account = $variables['user'] ?? NULL;
    if (!$account instanceof UserInterface) {
      return;
    }
    $this->renderer->addCacheableDependency($variables, $account);
    $display = EntityViewDisplay::collectRenderDisplay($account, (string) ($variables['elements']['#view_mode'] ?? 'full'));
    $this->renderer->addCacheableDependency($variables, $display);
    $shown = static fn (string $field_name): bool => $display->getComponent($field_name) !== NULL;

    $name_cacheability = new CacheableMetadata();
    $name_parts = $this->userNameParts($account, $name_cacheability);
    $display_name = $this->userFullName($account, $name_cacheability);
    $this->renderer->addCacheableDependency($variables, $name_cacheability);
    $variables['profile_display_name'] = $display_name;
    $initials = implode('', array_map(static fn (string $part): string => mb_substr($part, 0, 1), $name_parts));
    $variables['profile_initials'] = mb_strtoupper($initials !== '' ? $initials : mb_substr($display_name, 0, 1));
    $variables['profile_url'] = $account->isAnonymous() ? NULL : $account->toUrl()->toString();

    // Core's 'view user email addresses' permission, or the account owner.
    $variables['profile_email'] = $this->fieldAccess($variables, $account, 'mail') ? $account->getEmail() : NULL;

    $variables['profile_picture'] = $shown('user_picture') ? $this->picture($variables, $account) : NULL;
    $variables['profile_position'] = $shown('field_name') && $this->fieldAccess($variables, $account, 'field_name')
      ? trim((string) $account->get('field_name')->value) ?: NULL
      : NULL;

    $variables['profile_phone'] = NULL;
    if ($shown('field_phone') && $this->fieldAccess($variables, $account, 'field_phone')) {
      $phone = trim((string) $account->get('field_phone')->value);
      if ($phone !== '') {
        $variables['profile_phone'] = [
          'label' => $phone,
          'href' => 'tel:' . preg_replace('/[^\d+]/', '', $phone),
        ];
      }
    }

    $variables['profile_department'] = $shown('field_department') ? $this->referenceLabel($variables, $account, 'field_department') : NULL;
    $variables['profile_office'] = $shown('field_office') ? $this->referenceLabel($variables, $account, 'field_office') : NULL;

    $variables['profile_manager'] = NULL;
    if ($shown('field_manager') && $this->fieldAccess($variables, $account, 'field_manager')) {
      $manager = $account->get('field_manager')->entity;
      if ($manager instanceof UserInterface) {
        $access = $manager->access('view', NULL, TRUE);
        $this->renderer->addCacheableDependency($variables, $access);
        $this->renderer->addCacheableDependency($variables, $manager);
        if ($access->isAllowed()) {
          $manager_cacheability = new CacheableMetadata();
          $variables['profile_manager'] = [
            'name' => $this->userFullName($manager, $manager_cacheability),
            'url' => $manager->toUrl()->toString(),
          ];
          $this->renderer->addCacheableDependency($variables, $manager_cacheability);
        }
      }
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for username.
   *
   * Shows "First Last" instead of the login name wherever core prints a
   * username (comments, submitted lines, revision authors).
   */
  #[Hook('preprocess_username')]
  public function preprocessUsername(array &$variables): void {
    $account = $variables['account'] ?? NULL;
    if (!$account instanceof UserInterface || $account->isAnonymous()) {
      return;
    }
    $cacheability = new CacheableMetadata();
    $parts = $this->userNameParts($account, $cacheability);
    if ($parts) {
      $variables['name'] = implode(' ', $parts);
    }
    $this->renderer->addCacheableDependency($variables, $account);
    $this->renderer->addCacheableDependency($variables, $cacheability);
  }

  /**
   * Implements hook_form_FORM_ID_alter() for views_exposed_form.
   *
   * The directory filters get visible labels: a select that only says
   * "- Any -" does not tell sighted users what it filters.
   */
  #[Hook('form_views_exposed_form_alter')]
  public function formViewsExposedFormAlter(array &$form, FormStateInterface $form_state): void {
    $view = $form_state->get('view');
    if (!$view instanceof ViewExecutable || $view->id() !== 'employee_directory_view') {
      return;
    }
    foreach (['search', 'field_department', 'field_office'] as $key) {
      if (isset($form[$key])) {
        $form[$key]['#title_display'] = 'before';
      }
    }
    if (isset($form['search'])) {
      $form['search']['#attributes']['placeholder'] = $this->t('Name, job title or keyword');
    }
    $form['#attributes']['class'][] = 'directory-filters';
    $form['#attributes']['role'] = 'search';
    $form['#attributes']['aria-label'] = $this->t('Filter people');
  }

  /**
   * Implements hook_preprocess_HOOK() for views_style_views_organization_chart.
   *
   * Builds a nested list of the reporting lines from the view result: the
   * chart is a picture drawn by JavaScript, the list is the text alternative
   * (keyboard, screen readers, small screens, no JavaScript).
   */
  #[Hook('preprocess_views_style_views_organization_chart')]
  public function preprocessOrganizationChart(array &$variables): void {
    $view = $variables['view'] ?? NULL;
    if (!$view instanceof ViewExecutable) {
      return;
    }
    $people = [];
    $children = [];
    foreach ($view->result as $row) {
      $account = $row->_entity ?? NULL;
      if (!$account instanceof UserInterface) {
        continue;
      }
      $this->renderer->addCacheableDependency($variables, $account);
      $id = (int) $account->id();
      $position = $this->fieldAccess($variables, $account, 'field_name') ? trim((string) $account->get('field_name')->value) : '';
      $name_cacheability = new CacheableMetadata();
      $people[$id] = [
        'name' => $this->userFullName($account, $name_cacheability),
        'url' => $account->toUrl()->toString(),
        'position' => $position !== '' ? $position : NULL,
        'children' => [],
      ];
      $this->renderer->addCacheableDependency($variables, $name_cacheability);
      $manager_id = $this->fieldAccess($variables, $account, 'field_manager') ? (int) $account->get('field_manager')->target_id : 0;
      $children[$manager_id !== $id ? $manager_id : 0][] = $id;
    }

    // People whose manager is not in the result are the top of the tree.
    $roots = [];
    foreach ($children as $manager_id => $ids) {
      if ($manager_id === 0 || !isset($people[$manager_id])) {
        array_push($roots, ...$ids);
      }
    }
    $build = function (array $ids, int $depth) use (&$build, $people, $children): array {
      $items = [];
      foreach ($ids as $id) {
        $item = $people[$id];
        // Cycles in the manager data would recurse forever.
        $item['children'] = $depth < 20 ? $build($children[$id] ?? [], $depth + 1) : [];
        $items[] = $item;
      }
      return $items;
    };
    $variables['org_tree'] = $build($roots, 0);

    // The widest level decides how wide the chart has to be to stay legible.
    $widest = 1;
    $level = $roots;
    while ($level) {
      $widest = max($widest, count($level));
      $next = [];
      foreach ($level as $id) {
        array_push($next, ...($children[$id] ?? []));
      }
      $level = $next;
    }
    // About 8rem per person keeps a name and a job title readable.
    $variables['org_chart_min_width'] = max(48, $widest * 8);
  }

  /**
   * Checks view access to a field and records the access cacheability.
   */
  protected function fieldAccess(array &$variables, ContentEntityInterface $entity, string $field_name): bool {
    if (!$entity->hasField($field_name) || $entity->get($field_name)->isEmpty()) {
      return FALSE;
    }
    $access = $entity->get($field_name)->access('view', NULL, TRUE);
    if ($access instanceof AccessResultInterface) {
      $this->renderer->addCacheableDependency($variables, $access);
      return $access->isAllowed();
    }
    return (bool) $access;
  }

  /**
   * Returns the label of a referenced entity the current user may view.
   */
  protected function referenceLabel(array &$variables, UserInterface $account, string $field_name): ?string {
    if (!$this->fieldAccess($variables, $account, $field_name)) {
      return NULL;
    }
    $entity = $account->get($field_name)->entity;
    if (!$entity instanceof ContentEntityInterface) {
      return NULL;
    }
    $access = $entity->access('view', NULL, TRUE);
    $this->renderer->addCacheableDependency($variables, $access);
    $this->renderer->addCacheableDependency($variables, $entity);
    return $access->isAllowed() ? (string) $entity->label() : NULL;
  }

  /**
   * Returns the uploaded picture as a Canvas image shape, or NULL.
   *
   * The field's default image (a generic silhouette) is ignored on purpose:
   * the avatar component shows the person's initials instead.
   *
   * @return array{src: string, alt: string, width: int, height: int}|null
   *   The image, alt left empty because the name is always printed next to
   *   the picture.
   */
  protected function picture(array &$variables, UserInterface $account): ?array {
    if (!$this->fieldAccess($variables, $account, 'user_picture')) {
      return NULL;
    }
    $item = $account->get('user_picture')->first();
    $file = $item?->get('entity')->getValue();
    if (!$file instanceof FileInterface) {
      return NULL;
    }
    $width = (int) $item->get('width')->getValue();
    $height = (int) $item->get('height')->getValue();
    $this->renderer->addCacheableDependency($variables, $file);
    $style = $this->entityTypeManager->getStorage('image_style')->load(self::PICTURE_STYLE);
    $uri = $file->getFileUri();
    if (!$style instanceof ImageStyleInterface) {
      return [
        'src' => $this->fileUrlGenerator->generateString($uri),
        'alt' => '',
        'width' => $width,
        'height' => $height,
      ];
    }
    $this->renderer->addCacheableDependency($variables, $style);
    $dimensions = ['width' => $width, 'height' => $height];
    $style->transformDimensions($dimensions, $uri);
    return [
      'src' => $this->fileUrlGenerator->transformRelative($style->buildUrl($uri)),
      'alt' => '',
      'width' => (int) $dimensions['width'],
      'height' => (int) $dimensions['height'],
    ];
  }

}
