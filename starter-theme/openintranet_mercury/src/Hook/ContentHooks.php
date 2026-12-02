<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury\Hook;

use Drupal\address\AddressInterface;
use Drupal\block_content\BlockContentInterface;
use Drupal\comment\CommentInterface;
use Drupal\comment\CommentingStatus;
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
    }
    elseif ($view->id() === 'latest_user_comments') {
      $this->commentTargets($variables, $view);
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
        $variables['current_user_display_name'] = $this->userFullName($account);
        $this->addAccountMenuAvatar($variables, $account);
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
    // view only (node.html.twig); teasers would pay a query per card.
    if (!empty($variables['display_submitted']) && $variables['view_mode'] === 'full') {
      $uids = $this->database->select('node_revision', 'nr')
        ->fields('nr', ['revision_uid'])
        ->condition('nr.nid', $node->id())
        ->distinct()
        ->execute()
        ->fetchCol();
      // Render arrays keep the authors' cache metadata.
      $variables['revision_authors'] = [];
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

    if ($node->bundle() === 'event' && in_array($variables['view_mode'], ['teaser', 'block_teaser'], TRUE)) {
      $this->eventCard($variables, $node);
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
   * Prepares the event card variables (month, day, time, location).
   */
  protected function eventCard(array &$variables, NodeInterface $node): void {
    $variables['event_date'] = NULL;
    $variables['event_location'] = NULL;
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
      $variables['event_date'] = [
        'month' => $this->dateFormatter->format($start, 'event_month'),
        'day' => $this->dateFormatter->format($start, 'event_day'),
        'time' => $this->dateFormatter->format($start, 'event_time'),
        'datetime' => $this->dateFormatter->format($start, 'custom', 'c'),
      ];
    }

    // The location field also covers the online event text.
    if (!$display->getComponent('field_event_location')) {
      return;
    }
    if ($node->hasField('field_event_online') && $node->get('field_event_online')->value) {
      if ($node->hasField('field_event_online_text')) {
        $online_text = $node->get('field_event_online_text');
        if (!$online_text->isEmpty() && $online_text->access('view')) {
          $variables['event_location'] = $online_text->value;
        }
      }
      return;
    }
    if ($node->hasField('field_hide_location') && $node->get('field_hide_location')->value) {
      return;
    }
    $address = $node->get('field_event_location')->first();
    if (!$address instanceof AddressInterface || !$node->get('field_event_location')->access('view')) {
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
      $variables['event_location'] = $this->t('Location: @place', ['@place' => implode(', ', $place)]);
    }
  }

}
