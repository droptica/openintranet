<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury\Hook;

use Drupal\address\AddressInterface;
use Drupal\block_content\BlockContentInterface;
use Drupal\comment\CommentInterface;
use Drupal\comment\CommentingStatus;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Database\Connection;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\link\LinkItemInterface;
use Drupal\node\NodeInterface;
use Drupal\openintranet_mercury\RenderCallbacks;
use Drupal\user\UserInterface;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\Render\ViewsRenderPipelineMarkup;
use Drupal\views\ViewExecutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Data preprocess ported from openintranet_theme.theme.
 *
 * Template-agnostic: these hooks only prepare variables, so ported templates
 * can rely on the same variable names as in openintranet_theme.
 */
final class ContentHooks {

  use KnowledgeTrait;
  use NewsCardTrait;
  use ShellBlockTrait;
  use StringTranslationTrait;
  use UserNameTrait;

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected RendererInterface $renderer,
    protected AccountProxyInterface $currentUser,
    protected Connection $database,
    protected DateFormatterInterface $dateFormatter,
    protected FileUrlGeneratorInterface $fileUrlGenerator,
    #[Autowire(service: 'service_container')]
    protected ContainerInterface $container,
  ) {}

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(array &$form): void {
    if (isset($form['search_api_fulltext'])) {
      $form['search_api_fulltext']['#attributes']['placeholder'] = $this->t('Search');
    }
    $this->alterHeaderSearchForm($form);
    $this->alterSearchPageForm($form);
  }

  /**
   * Implements hook_views_pre_render().
   */
  #[Hook('views_pre_render')]
  public function viewsPreRender(ViewExecutable $view): void {
    if ($view->id() === 'search_content') {
      $view->setTitle((string) $this->t('@title (@count)', [
        '@title' => $view->getTitle(),
        '@count' => $view->total_rows,
      ]));
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for views_view.
   */
  #[Hook('preprocess_views_view')]
  public function preprocessViewsView(array &$variables): void {
    // "More" links render as a full-width light button (see src/main.css).
    if (!empty($variables['more'])) {
      $variables['more']['#options']['attributes']['class'] = ['button', 'button--secondary', 'w-full'];
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for views_view_grid_responsive.
   */
  #[Hook('preprocess_views_view_grid_responsive')]
  public function preprocessViewsViewGridResponsive(array &$variables): void {
    if ($variables['view']->id() === 'news') {
      $this->newsListEagerImages($variables);
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for views_view_unformatted.
   */
  #[Hook('preprocess_views_view_unformatted')]
  public function preprocessViewsViewUnformatted(array &$variables): void {
    $view = $variables['view'] ?? NULL;
    if (!$view instanceof ViewExecutable) {
      return;
    }
    if ($view->id() === 'events_listing') {
      $this->eventListEagerImage($variables);
      $this->eventListGroups($variables, $view);
    }
    elseif ($view->id() === 'latest_user_comments') {
      $this->commentTargets($variables, $view);
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for views_view_field.
   *
   * The events calendar prints "date + place or online text" in one rewritten
   * field (views.view.events_calendar, "nothing"); an event that hides its
   * location keeps only the date part.
   */
  #[Hook('preprocess_views_view_field')]
  public function preprocessViewsViewField(array &$variables): void {
    $field = $variables['field'] ?? NULL;
    if (!$field instanceof FieldPluginBase || $field->view->id() !== 'events_calendar' || ($field->options['id'] ?? NULL) !== 'nothing') {
      return;
    }
    if ($this->eventLocationHidden($field->getEntity($variables['row']))) {
      // Already rendered and sanitised by Views (token of the date field).
      $variables['output'] = ViewsRenderPipelineMarkup::create((string) ($field->last_tokens['{{ field_event_date_1 }}'] ?? ''));
    }
  }

  /**
   * The first event card's image (desktop LCP) loads eagerly.
   *
   * One card per row; the image is hidden below md, where the eager request
   * costs one small srcset candidate. No fetchpriority: on phones the page
   * heading is the LCP.
   */
  protected function eventListEagerImage(array &$variables): void {
    $first = array_key_first($variables['rows'] ?? []);
    if ($first === NULL) {
      return;
    }
    $variables['rows'][$first]['content'] = [
      'row' => $variables['rows'][$first]['content'],
      '#post_render' => [[RenderCallbacks::class, 'eagerFirstImage']],
      '#oi_fetchpriority' => FALSE,
    ];
  }

  /**
   * Adds month and day group data to the rows of the events listing.
   *
   * The new looks print a heading where the month or the day changes
   * (views-view-unformatted--events-listing.html.twig): row.event_group
   * (month_key, month_label, day_key, day_label, datetime) and
   * event_month_counts (events per month_key).
   */
  protected function eventListGroups(array &$variables, ViewExecutable $view): void {
    $variables['#cache']['contexts'][] = 'timezone';
    $variables['event_month_counts'] = [];
    foreach (array_keys($variables['rows'] ?? []) as $index) {
      $node = $view->result[$index]->_entity ?? NULL;
      if (!$node instanceof NodeInterface || !$node->hasField('field_event_date') || !$node->get('field_event_date')->start_date) {
        continue;
      }
      $start = $node->get('field_event_date')->start_date->getTimestamp();
      $month_key = $this->dateFormatter->format($start, 'custom', 'Y-m');
      $variables['rows'][$index]['event_group'] = [
        'month_key' => $month_key,
        'month_label' => $this->dateFormatter->format($start, 'custom', 'F Y'),
        'day_key' => $this->dateFormatter->format($start, 'custom', 'Y-m-d'),
        'day_label' => $this->dateFormatter->format($start, 'custom', 'l, j F'),
        'datetime' => $this->dateFormatter->format($start, 'custom', 'c'),
      ];
      $variables['event_month_counts'][$month_key] = ($variables['event_month_counts'][$month_key] ?? 0) + 1;
    }
  }

  /**
   * Names the commented content above each comment of "Latest comments".
   *
   * The profile block lists the user's comments; row.commented (title, url)
   * links to the content each was posted on. The comment keeps its default
   * view mode: a per-view comment template would share the comment's render
   * cache entry with the node page.
   */
  protected function commentTargets(array &$variables, ViewExecutable $view): void {
    foreach (array_keys($variables['rows'] ?? []) as $index) {
      $comment = $view->result[$index]->_entity ?? NULL;
      if (!$comment instanceof CommentInterface) {
        continue;
      }
      $commented = $comment->getCommentedEntity();
      if (!$commented instanceof EntityInterface) {
        continue;
      }
      $access = $commented->access('view', NULL, TRUE);
      $this->renderer->addCacheableDependency($variables, $access);
      $this->renderer->addCacheableDependency($variables, $commented);
      if (!$access->isAllowed()) {
        continue;
      }
      $url = $commented->toUrl()->toString(TRUE);
      $this->renderer->addCacheableDependency($variables, $url);
      $variables['rows'][$index]['commented'] = [
        'title' => $commented->label(),
        'url' => $url->getGeneratedUrl(),
      ];
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for block.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    // The account menu shows the current user's name and picture. Vary per
    // user instead of max-age 0, which disabled the Dynamic Page Cache.
    if (($variables['plugin_id'] ?? NULL) === 'system_menu_block:account') {
      $account = $this->entityTypeManager->getStorage('user')->load($this->currentUser->id());
      $variables['#cache']['contexts'][] = 'user';
      if ($account instanceof UserInterface) {
        $this->renderer->addCacheableDependency($variables, $account);
        // Plain strings: on the user edit page the shared user object's field
        // values are not usable from Twig while the form is built.
        $name_cacheability = new CacheableMetadata();
        $variables['current_user_display_name'] = $this->userFullName($account, $name_cacheability);
        $this->addAccountMenuAvatar($variables, $account, $name_cacheability);
        $this->renderer->addCacheableDependency($variables, $name_cacheability);
      }
    }

    // Banner CTA and quick action: link URL and title from the field values.
    $block_content = $variables['content']['#block_content'] ?? NULL;
    if (!$block_content instanceof BlockContentInterface) {
      return;
    }
    $this->renderer->addCacheableDependency($variables, $block_content);
    foreach (['field_banner_cta' => 'banner_cta', 'field_quick_action' => 'quick_action'] as $field_name => $variable) {
      if (!$block_content->hasField($field_name) || $block_content->get($field_name)->isEmpty()) {
        continue;
      }
      $link = $block_content->get($field_name)->first();
      if (!$link instanceof LinkItemInterface) {
        continue;
      }
      $url = $link->getUrl()->toString(TRUE);
      $this->renderer->addCacheableDependency($variables, $url);
      $variables[$variable] = [
        'url' => $url->getGeneratedUrl(),
        'title' => $link->get('title')->getString() ?: $this->t('See more'),
      ];
    }
    if ($block_content->bundle() === 'banner_block') {
      $variables['banner_image'] = $this->bannerImage($block_content, $variables);
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for node.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    if (!$node instanceof NodeInterface) {
      return;
    }

    // Revision authors are listed with the submitted information of the full
    // view only (node.html.twig); teasers would pay a query per card. Who
    // edited a node is revision history: only users who may open the
    // revisions see it, and forward drafts (newer than the shown revision)
    // are never listed.
    if (!empty($variables['display_submitted']) && $variables['view_mode'] === 'full') {
      $variables['revision_authors'] = [];
      $revision_access = $node->access('view all revisions', NULL, TRUE);
      $this->renderer->addCacheableDependency($variables, $revision_access);
      $uids = [];
      if ($revision_access->isAllowed()) {
        $uids = $this->database->select('node_revision', 'nr')
          ->fields('nr', ['revision_uid'])
          ->condition('nr.nid', $node->id())
          ->condition('nr.vid', (int) $node->getRevisionId(), '<=')
          ->distinct()
          ->execute()
          ->fetchCol();
      }
      // Render arrays keep the authors' cache metadata.
      if ($uids) {
        $view_builder = $this->entityTypeManager->getViewBuilder('user');
        foreach ($this->entityTypeManager->getStorage('user')->loadMultiple($uids) as $user) {
          $access = $user->access('view', NULL, TRUE);
          $this->renderer->addCacheableDependency($variables, $access);
          if ($access->isAllowed()) {
            $variables['revision_authors'][] = $view_builder->view($user, 'compact');
          }
        }
      }
    }

    // Comment counter: only when comments are enabled and shown on the full
    // display, so hiding comments in Manage display hides the counter too.
    $variables['comment_count'] = NULL;
    $full_display = EntityViewDisplay::collectRenderDisplay($node, 'full');
    $this->renderer->addCacheableDependency($variables, $full_display);
    foreach ($node->getFieldDefinitions() as $field_name => $definition) {
      if ($definition->getType() !== 'comment' || !$full_display->getComponent($field_name)) {
        continue;
      }
      $comments = $node->get($field_name);
      if ((int) $comments->status !== CommentingStatus::Hidden->value) {
        $variables['comment_count'] = (int) $comments->comment_count;
      }
      break;
    }

    if ($node->bundle() === 'event') {
      $this->eventPrivacy($variables, $node);
      if (in_array($variables['view_mode'], ['teaser', 'block_teaser'], TRUE)) {
        $this->eventCard($variables, $node);
      }
    }
    $this->newsCard($variables, $node);

    $must_read = $node->hasField('field_mark_as_must_read')
      && !$node->get('field_mark_as_must_read')->isEmpty()
      && (bool) $node->get('field_mark_as_must_read')->getString();
    if (!$must_read && isset($variables['content']['flag_read'])) {
      $variables['content']['flag_read']['#access'] = FALSE;
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for field.
   *
   * A one-day event shows its date once with the start and end times.
   */
  #[Hook('preprocess_field')]
  public function preprocessField(array &$variables): void {
    if ($variables['field_name'] !== 'field_event_date' || $variables['element']['#entity_type'] !== 'node') {
      return;
    }
    $variables['#cache']['contexts'][] = 'timezone';
    foreach ($variables['element']['#items'] as $delta => $item) {
      if (!$item->start_date || !$item->end_date || !isset($variables['items'][$delta])) {
        continue;
      }
      $start = $item->start_date->getTimestamp();
      $end = $item->end_date->getTimestamp();
      if ($this->dateFormatter->format($start, 'custom', 'Y-m-d') !== $this->dateFormatter->format($end, 'custom', 'Y-m-d')) {
        continue;
      }
      $variables['items'][$delta]['single_day'] = [
        'date' => $this->dateFormatter->format($start, 'event_date_long'),
        'start' => $this->dateFormatter->format($start, 'event_time'),
        'end' => $this->dateFormatter->format($end, 'event_time'),
        'start_datetime' => $this->dateFormatter->format($start, 'custom', 'c'),
        'end_datetime' => $this->dateFormatter->format($end, 'custom', 'c'),
      ];
    }
  }

  /**
   * Honours the event's "Hide location" flag in every view mode.
   *
   * Sets event_is_online, event_hide_location and event_online_text (NULL
   * when hidden or not viewable). A hidden location also hides the address,
   * the online event text and the map: the map field puts the coordinates
   * into drupalSettings, so it must not render at all.
   */
  protected function eventPrivacy(array &$variables, NodeInterface $node): void {
    $variables['event_is_online'] = $node->hasField('field_event_online') && (bool) $node->get('field_event_online')->value;
    $variables['event_hide_location'] = $this->eventLocationHidden($node);
    $variables['event_online_text'] = NULL;
    if ($variables['event_hide_location']) {
      foreach (['field_event_location', 'field_event_online_text', 'field_map_location'] as $field_name) {
        if (isset($variables['content'][$field_name])) {
          $variables['content'][$field_name]['#access'] = FALSE;
        }
      }
      return;
    }
    if ($variables['event_is_online'] && $node->hasField('field_event_online_text') && !$node->get('field_event_online_text')->isEmpty()) {
      $access = $node->get('field_event_online_text')->access('view', NULL, TRUE);
      $this->renderer->addCacheableDependency($variables, $access);
      if ($access->isAllowed()) {
        $variables['event_online_text'] = trim((string) $node->get('field_event_online_text')->value) ?: NULL;
      }
    }
  }

  /**
   * Whether an event hides its location (address, online text, map).
   */
  protected function eventLocationHidden(?EntityInterface $entity): bool {
    return $entity instanceof NodeInterface
      && $entity->hasField('field_hide_location')
      && (bool) $entity->get('field_hide_location')->value;
  }

  /**
   * Prepares the event card variables (month, day, time, location).
   */
  protected function eventCard(array &$variables, NodeInterface $node): void {
    $variables['event_date'] = NULL;
    $variables['event_location'] = NULL;
    $variables['event_place'] = NULL;
    $variables['event_image'] = NULL;
    $variables['#cache']['contexts'][] = 'timezone';
    $display = EntityViewDisplay::collectRenderDisplay($node, $variables['view_mode']);

    // Plain image props, so the card prints one link (the title) instead of
    // the formatter's linked thumbnail.
    if ($display->getComponent('field_background_image')) {
      $variables['event_image'] = $this->newsCardImage($variables, $node) ?: NULL;
    }

    if ($display->getComponent('field_event_date') && $node->get('field_event_date')->start_date) {
      $start = $node->get('field_event_date')->start_date->getTimestamp();
      $end_date = $node->get('field_event_date')->end_date;
      $end = $end_date ? $end_date->getTimestamp() : NULL;
      $variables['event_date'] = [
        'month' => $this->dateFormatter->format($start, 'event_month'),
        'day' => $this->dateFormatter->format($start, 'event_day'),
        'time' => $this->dateFormatter->format($start, 'event_time'),
        'datetime' => $this->dateFormatter->format($start, 'custom', 'c'),
        // The events listing of the new looks.
        'weekday' => $this->dateFormatter->format($start, 'custom', 'l'),
        'weekday_short' => $this->dateFormatter->format($start, 'custom', 'D'),
        'end_time' => $end && $end !== $start && $this->dateFormatter->format($start, 'custom', 'Y-m-d') === $this->dateFormatter->format($end, 'custom', 'Y-m-d')
          ? $this->dateFormatter->format($end, 'event_time')
          : NULL,
      ];
    }

    // The location field also covers the online event text, which
    // eventPrivacy() has already checked (hide flag, field access).
    if (!$display->getComponent('field_event_location') || $variables['event_hide_location']) {
      return;
    }
    if ($variables['event_is_online']) {
      $variables['event_location'] = $variables['event_online_text'];
      return;
    }
    $access = $node->get('field_event_location')->access('view', NULL, TRUE);
    $this->renderer->addCacheableDependency($variables, $access);
    $address = $node->get('field_event_location')->first();
    if (!$address instanceof AddressInterface || !$access->isAllowed()) {
      return;
    }
    // The address module is optional for the theme: a typed constructor
    // dependency would break every page when it is not installed.
    $countries = $this->container->get('address.country_repository')->getList();
    $place = array_filter([
      $address->getLocality(),
      $countries[$address->getCountryCode()] ?? NULL,
    ]);
    if ($place) {
      // The place alone: the events listing of the new looks shows it by a
      // pin icon, without the label.
      $variables['event_place'] = implode(', ', $place);
      $variables['event_location'] = $this->t('Location: @place', ['@place' => $variables['event_place']]);
    }
  }

}
