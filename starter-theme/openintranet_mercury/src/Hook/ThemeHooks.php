<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury\Hook;

use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Controller\TitleResolverInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeExtensionList;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\node\NodeInterface;
use Drupal\openintranet_mercury\RenderCallbacks;
use Drupal\taxonomy\TermInterface;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Page-level hook implementations: html, page shell, libraries.
 */
final class ThemeHooks {

  use StringTranslationTrait;
  use UserNameTrait;

  public function __construct(
    protected RequestStack $requestStack,
    protected ThemeExtensionList $themeList,
    protected RouteMatchInterface $routeMatch,
    protected ModuleHandlerInterface $moduleHandler,
    protected BlockManagerInterface $blockManager,
    protected RendererInterface $renderer,
    protected ConfigFactoryInterface $configFactory,
    protected TitleResolverInterface $titleResolver,
    protected AccountProxyInterface $currentUser,
    #[Autowire(service: 'service_container')]
    protected ContainerInterface $container,
    #[Autowire(param: 'app.root')]
    protected string $appRoot,
  ) {}

  /**
   * Implements hook_element_info_alter().
   */
  #[Hook('element_info_alter')]
  public function alterElementInfo(array &$info): void {
    $info['component']['#pre_render'][] = [RenderCallbacks::class, 'preRenderComponent'];
  }

  /**
   * Implements hook_library_info_alter().
   */
  #[Hook('library_info_alter')]
  public function alterLibraryInfo(array &$libraries, string $extension): void {
    $override = static function (string $name, string $replacement) use (&$libraries): void {
      $old_parents = ['global', 'css', 'theme', $name];
      $new_parents = [...array_slice($old_parents, 0, -1), $replacement];
      $css_settings = NestedArray::getValue($libraries, $old_parents);
      NestedArray::setValue($libraries, $new_parents, $css_settings);
      NestedArray::unsetValue($libraries, $old_parents);
    };
    if ($extension === 'openintranet_mercury') {
      if (file_exists($this->appRoot . '/theme.css')) {
        $override('src/theme.css', '/theme.css');
      }
      if (file_exists($this->appRoot . '/fonts.css')) {
        $override('src/fonts.css', '/fonts.css');
      }
    }
  }

  /**
   * Implements template_preprocess_image_widget().
   */
  #[Hook('preprocess_image_widget')]
  public function preprocessImageWidget(array &$variables): void {
    $data = &$variables['data'];

    // Do not render preview markup to users who may not see the preview.
    // @todo revisit in https://drupal.org/node/953034
    if (isset($data['preview']['#access']) && $data['preview']['#access'] === FALSE) {
      unset($data['preview']);
    }
  }

  /**
   * Implements template_preprocess_html().
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    // Base-path-prefixed theme path for the font preload.
    $variables['openintranet_mercury_path'] = $this->requestStack->getCurrentRequest()->getBasePath() . '/' . $this->themeList->getPath('openintranet_mercury');

    // Profile pages: the <title> names the person, not the login name.
    $user = $this->routeMatch->getParameter('user');
    $profile_routes = ['entity.user.canonical', 'entity.user.edit_form'];
    if ($user instanceof UserInterface && in_array($this->routeMatch->getRouteName(), $profile_routes, TRUE)) {
      $variables['head_title']['title'] = $this->userFullName($user);
    }
  }

  /**
   * Implements template_preprocess_page().
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    $variables['content_local_tasks'] = NULL;
    $variables['account_page'] = $this->accountPage();

    // The front page hides the page title block; its <h1> is the site name.
    $variables['front_heading'] = NULL;
    if (!empty($variables['is_front'])) {
      $site = $this->configFactory->get('system.site');
      $this->renderer->addCacheableDependency($variables, $site);
      $variables['front_heading'] = $site->get('name');
    }

    // The core Navigation top bar suppresses the placed local tasks block on
    // content entity routes, so the View / Edit / Delete tabs are rebuilt
    // next to the content there. Account pages always use the rebuilt tabs
    // (the account shell leaves the placed block out).
    $variables['#cache']['contexts'][] = 'user.permissions';
    if ($this->routeMatch->getParameter('user') !== NULL || ($this->routeMatch->getParameter('node') !== NULL && $this->navigationHidesLocalTasks())) {
      $variables['content_local_tasks'] = $this->localTasks($variables);
    }

    $this->fallbackHeading($variables);
  }

  /**
   * Whether core Navigation hides the placed local tasks block here.
   *
   * Mirrors NavigationHooks::blockBuildLocalTasksBlockAlter() of core: users
   * with the Navigation sidebar get the tabs in its top bar on content entity
   * routes (e.g. /node/5, not /node/5/votes).
   */
  protected function navigationHidesLocalTasks(): bool {
    if (!$this->moduleHandler->moduleExists('navigation')) {
      return FALSE;
    }
    if (!$this->currentUser->hasPermission('access navigation')) {
      return FALSE;
    }
    return (bool) $this->container->get('navigation.entity_route_helper')->isContentEntityRoute();
  }

  /**
   * Sets fallback_heading / error_help when no page title block is shown.
   *
   * The "page_title" block visibility group hides the page title block on
   * /node/*, /user/*\/edit and more (config of the install profile), because
   * the node and account templates print their own <h1>. Error pages on those
   * paths and node sub-pages (votes, ...) would have no <h1>; page.html.twig
   * and page--4xx.html.twig print fallback_heading instead.
   */
  protected function fallbackHeading(array &$variables): void {
    $variables['fallback_heading'] = NULL;
    $variables['error_help'] = NULL;
    if (isset($variables['page']['content']['openintranet_mercury_page_title'])) {
      return;
    }

    $request = $this->requestStack->getCurrentRequest();
    $exception = $request?->attributes->get('exception');
    if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() >= 400 && $exception->getStatusCode() < 500) {
      $status = $exception->getStatusCode();
      $variables['fallback_heading'] = match ($status) {
        401, 403 => $this->t('Access denied'),
        404 => $this->t('Page not found'),
        default => $this->t('Error'),
      };
      $variables['#cache']['contexts'][] = 'user.roles:authenticated';
      if (in_array($status, [401, 403], TRUE) && $this->currentUser->isAuthenticated()) {
        $variables['error_help'] = $this->t('Your account does not have permission to open this page. If you need it for your work, ask your manager or the intranet administrator for access.');
      }
      return;
    }

    $route = $this->routeMatch->getRouteObject();
    if ($request && $route && $this->routeMatch->getRawParameter('node') !== NULL && $this->routeMatch->getRouteName() !== 'entity.node.canonical') {
      $title = $this->titleResolver->getTitle($request, $route);
      // Some routes have no title (core's entity.node.revision): name the
      // node instead.
      $node = $this->routeMatch->getParameter('node');
      if (!is_array($title) && trim((string) $title) === '' && $node instanceof NodeInterface) {
        $title = $this->routeMatch->getRawParameter('node_revision') !== NULL
          ? $this->t('Revision of @title', ['@title' => $node->label()])
          : $node->label();
      }
      $variables['fallback_heading'] = $title;
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for page_title.
   */
  #[Hook('preprocess_page_title')]
  public function preprocessPageTitle(array &$variables): void {
    if ($this->routeMatch->getRouteName() === 'entity.taxonomy_term.canonical') {
      $term = $this->routeMatch->getParameter('taxonomy_term');
      if ($term instanceof TermInterface) {
        // Plain text: a term name is not markup.
        $variables['title'] = ['#plain_text' => $term->getName()];
        $this->renderer->addCacheableDependency($variables, $term);
      }
    }
  }

  /**
   * Returns the account page shell settings for the current route, or NULL.
   *
   * @return array{layout: string, variant: string, title: mixed, context: mixed}|null
   *   The shell layout, variant, heading and context line.
   */
  protected function accountPage(): ?array {
    $account_pages = [
      'openintranet_notifications.inbox' => [
        'layout' => 'focused',
        'variant' => 'inbox',
        'title' => $this->t('Notifications'),
        'context' => NULL,
      ],
      'openintranet_notifications.user_preferences' => [
        'layout' => 'focused',
        'variant' => 'preferences',
        'title' => $this->t('Notification preferences'),
        'context' => $this->t('User profile'),
      ],
      'entity.user.edit_form' => [
        'layout' => 'focused',
        'variant' => 'edit',
        'title' => $this->t('Edit profile'),
        'context' => $this->t('User profile'),
      ],
      'entity.user.canonical' => [
        'layout' => 'profile',
        'variant' => 'overview',
        'title' => $this->t('User profile'),
        'context' => $this->t('User profile'),
      ],
    ];
    $route_name = $this->routeMatch->getRouteName();
    if (!isset($account_pages[$route_name])) {
      return NULL;
    }
    $account_page = $account_pages[$route_name];
    $user = $this->routeMatch->getParameter('user');
    if ($route_name === 'entity.user.canonical' && $user instanceof UserInterface) {
      $account_page['title'] = $this->userFullName($user);
    }
    return $account_page;
  }

  /**
   * Builds the permission-aware local tasks, or NULL when none would show.
   *
   * The cacheability of the tabs (route entities, access results) is added
   * to the page variables either way: an empty result depends on it too.
   */
  protected function localTasks(array &$variables): ?array {
    $build = $this->blockManager->createInstance('local_tasks_block', [])->build();
    CacheableMetadata::createFromRenderArray($build)
      ->addCacheContexts(['route', 'user.permissions'])
      ->applyTo($variables);

    // Drupal hides a lone "View" task, which would leave an empty wrapper.
    // renderInIsolation() marks the array it renders as printed, so probe a
    // copy and keep $build clean for Twig.
    $probe = $build;
    $rendered = (string) $this->renderer->renderInIsolation($probe);
    if (trim(strip_tags($rendered)) === '') {
      return NULL;
    }
    $build['#cache']['contexts'] = Cache::mergeContexts(
      $build['#cache']['contexts'] ?? [],
      ['route', 'user.permissions'],
    );
    return $build;
  }

}
