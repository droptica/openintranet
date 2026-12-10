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
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\NodeInterface;
use Drupal\openintranet_mercury\ColorScheme\ColorPreview;
use Drupal\openintranet_mercury\ColorScheme\ColorTokens;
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

  /**
   * Colour scheme ids.
   *
   * Built-in tokens: ColorTokens::PRESETS (and src/theme.css); "custom" is
   * computed by ColorTokens::fromHex(). Keep in sync with the config schema
   * Choice.
   */
  public const COLOR_SCHEMES = ['openintranet', 'teal', 'violet', 'graphite', 'custom'];

  public const DEFAULT_COLOR_SCHEME = 'openintranet';

  /**
   * The looks a site can pick.
   *
   * "classic" (calm, two-row header), "sidebar" (app-like, the navigation
   * in a left sidebar), "floating" (one floating bar) and "compact" (one
   * white bar). Printed as data-layout-style on <html>; the CSS per look
   * lives in src/areas/header.css. Keep in sync with the config schema
   * Choice.
   */
  public const LAYOUT_STYLES = ['classic', 'sidebar', 'floating', 'compact'];

  public const DEFAULT_LAYOUT_STYLE = 'classic';

  /**
   * Query argument that previews a look without saving it (?look=sidebar).
   */
  public const LAYOUT_STYLE_QUERY = 'look';

  /**
   * Cookie that keeps a previewed look while a signed-in user browses.
   *
   * Set by lib/site-header.js from ?look=; ?look=reset removes it.
   */
  public const LAYOUT_STYLE_COOKIE = 'oi_look';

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
    protected ThemeSettingsProvider $themeSettings,
    #[Autowire(service: 'service_container')]
    protected ContainerInterface $container,
    #[Autowire(param: 'app.root')]
    protected string $appRoot,
  ) {}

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
   * Returns the colour scheme to render: the theme setting, then the alter.
   *
   * The one place the scheme is resolved. A module can switch it per user
   * with hook_openintranet_mercury_color_scheme_alter(array &$scheme,
   * AccountInterface $account, CacheableMetadata $cacheability); it must add
   * the cache context its result varies by (e.g. "user") to $cacheability.
   *
   * @return array{id: string, custom_color: string}
   *   A valid scheme id and, for "custom", a #rrggbb colour.
   */
  public function colorScheme(CacheableMetadata $cacheability): array {
    $config = $this->configFactory->get('openintranet_mercury.settings');
    $cacheability->addCacheableDependency($config);
    $scheme = [
      'id' => (string) ($config->get('color_scheme') ?? self::DEFAULT_COLOR_SCHEME),
      'custom_color' => (string) ($config->get('custom_color') ?? ''),
    ];
    $this->moduleHandler->alter('openintranet_mercury_color_scheme', $scheme, $this->currentUser, $cacheability);

    $id = is_string($scheme['id'] ?? NULL) && in_array($scheme['id'], self::COLOR_SCHEMES, TRUE) ? $scheme['id'] : self::DEFAULT_COLOR_SCHEME;
    $custom_color = ColorTokens::normalize((string) ($scheme['custom_color'] ?? '')) ?? '';
    if ($id === 'custom' && $custom_color === '') {
      $id = self::DEFAULT_COLOR_SCHEME;
    }
    return ['id' => $id, 'custom_color' => $custom_color];
  }

  /**
   * Returns the look to render.
   *
   * The ?look= preview first, then the remembered preview of a signed-in
   * user, else the theme setting.
   *
   * Anonymous pages are cached by URL alone (Internal Page Cache), so only
   * signed-in users get the cookie.
   */
  public function layoutStyle(CacheableMetadata $cacheability): string {
    $config = $this->configFactory->get('openintranet_mercury.settings');
    $cacheability->addCacheableDependency($config);
    $cacheability->addCacheContexts(['url.query_args:' . self::LAYOUT_STYLE_QUERY, 'user.roles:authenticated']);
    $request = $this->requestStack->getCurrentRequest();
    $preview = $request?->query->get(self::LAYOUT_STYLE_QUERY);
    if (is_string($preview) && in_array($preview, self::LAYOUT_STYLES, TRUE)) {
      return $preview;
    }
    if ($preview !== 'reset' && $this->currentUser->isAuthenticated()) {
      $cacheability->addCacheContexts(['cookies:' . self::LAYOUT_STYLE_COOKIE]);
      $remembered = $request?->cookies->get(self::LAYOUT_STYLE_COOKIE);
      if (is_string($remembered) && in_array($remembered, self::LAYOUT_STYLES, TRUE)) {
        return $remembered;
      }
    }
    $style = (string) ($config->get('layout_style') ?? self::DEFAULT_LAYOUT_STYLE);
    return in_array($style, self::LAYOUT_STYLES, TRUE) ? $style : self::DEFAULT_LAYOUT_STYLE;
  }

  /**
   * Implements hook_form_FORM_ID_alter() for system_theme_settings.
   *
   * Scheme radios, colour picker + hex field and a live preview: changing
   * any of them asks the server (Ajax, ColorTokens) for the tokens of the
   * colour being picked; the saved colour is shown as a note. Without
   * JavaScript the "Preview colours" button rebuilds the form instead.
   */
  #[Hook('form_system_theme_settings_alter')]
  public function themeSettingsFormAlter(array &$form, FormStateInterface $form_state): void {
    // The admin theme gets this hook for every theme's settings form.
    if (($form['config_key']['#value'] ?? NULL) !== 'openintranet_mercury.settings') {
      return;
    }
    $config = $this->configFactory->get('openintranet_mercury.settings');
    $current = (string) ($config->get('color_scheme') ?? self::DEFAULT_COLOR_SCHEME);
    $current = in_array($current, self::COLOR_SCHEMES, TRUE) ? $current : self::DEFAULT_COLOR_SCHEME;
    $saved_color = ColorTokens::normalize((string) $config->get('custom_color')) ?? '';
    $custom_color = $saved_color ?: ColorTokens::PRESETS[self::DEFAULT_COLOR_SCHEME]['oi-brand-500'];
    $custom = ColorTokens::fromHex($custom_color);
    $labels = self::colorSchemeLabels();

    $form['openintranet_mercury_look'] = [
      '#type' => 'details',
      '#title' => $this->t('Look'),
      '#open' => TRUE,
      '#weight' => -11,
    ];
    $form['openintranet_mercury_look']['layout_style'] = [
      '#type' => 'radios',
      '#title' => $this->t('Look'),
      '#description' => $this->t('Applies to the whole site for every visitor. To preview a look without saving it, add ?look=classic, ?look=sidebar, ?look=floating or ?look=compact to any address: it stays while you browse, until ?look=reset.'),
      '#default_value' => in_array($config->get('layout_style'), self::LAYOUT_STYLES, TRUE) ? $config->get('layout_style') : self::DEFAULT_LAYOUT_STYLE,
      '#options' => [
        'classic' => $this->t('Classic'),
        'sidebar' => $this->t('Sidebar'),
        'floating' => $this->t('Floating bar'),
        'compact' => $this->t('Compact bar'),
      ],
      'classic' => ['#description' => $this->t('Calm and familiar: logo, search and account in the top row, the menu in a second row.')],
      'sidebar' => ['#description' => $this->t('App-like: the menu, search and account in a sidebar on the left; menu sections open as a card beside it. Work in progress.')],
      'floating' => ['#description' => $this->t('Light and open: one rounded bar floats over the page; menus open as large cards. Work in progress.')],
      'compact' => ['#description' => $this->t('Dense and focused: one white bar with everything in a single row; menus open as small cards. Work in progress.')],
    ];

    $form['openintranet_mercury_colors'] = [
      '#type' => 'details',
      '#title' => $this->t('Colours'),
      '#open' => TRUE,
      '#weight' => -10,
      '#attached' => ['library' => ['openintranet_mercury/color-scheme-form']],
    ];
    $descriptions = [
      'openintranet' => $this->t('Open Intranet blue. The default.'),
      'teal' => $this->t('Deep teal buttons and links, mint highlights.'),
      'violet' => $this->t('Violet buttons and links, lavender highlights.'),
      'graphite' => $this->t('Neutral slate grey, for a quiet, corporate look.'),
      'custom' => $this->t('Your brand colour. Shades, text colours and the focus ring are computed to pass WCAG 2.2 AA contrast.'),
    ];
    $form['openintranet_mercury_colors']['color_scheme'] = [
      '#type' => 'radios',
      '#title' => $this->t('Colour scheme'),
      '#description' => $this->t('Applies to the whole site for every visitor, on the next page load. Colours that change: buttons, links, focus ring, highlights, footer and the page background tint.'),
      '#default_value' => $current,
      '#options' => $labels,
      '#attributes' => ['data-oi-color-scheme' => ''],
    ];
    foreach (self::COLOR_SCHEMES as $id) {
      $tokens = $id === 'custom' ? $custom['tokens'] : ColorTokens::PRESETS[$id];
      $form['openintranet_mercury_colors']['color_scheme'][$id]['#description'] = [
        'text' => ['#markup' => $descriptions[$id]],
        'swatches' => $this->colorSwatches([
          $tokens['oi-brand-500'],
          $tokens['oi-brand-600'],
          $tokens['oi-brand-100'],
          $tokens['oi-page'],
        ]),
      ];
    }

    $visible_if_custom = [
      'visible' => [':input[name="color_scheme"]' => ['value' => 'custom']],
    ];
    $form['openintranet_mercury_colors']['custom'] = [
      '#type' => 'container',
      '#states' => $visible_if_custom,
      '#attributes' => ['class' => ['oi-custom-color']],
    ];
    $form['openintranet_mercury_colors']['custom']['custom_color_picker'] = [
      '#type' => 'color',
      '#title' => $this->t('Pick a colour'),
      '#default_value' => $custom_color,
      '#attributes' => ['data-oi-color-picker' => ''],
    ];
    $form['openintranet_mercury_colors']['custom']['custom_color'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Brand colour (hex)'),
      '#description' => $this->t('Six-digit hex code, e.g. #0f766e. The preview below follows as you type.'),
      '#default_value' => $custom_color,
      '#size' => 9,
      '#maxlength' => 7,
      '#attributes' => ['data-oi-color-hex' => '', 'spellcheck' => 'false', 'autocomplete' => 'off'],
    ];

    // Preview of the submitted values (Ajax or the no-JS button), else of
    // the saved ones.
    $input = $form_state->getUserInput();
    $scheme = is_string($input['color_scheme'] ?? NULL) && in_array($input['color_scheme'], self::COLOR_SCHEMES, TRUE) ? $input['color_scheme'] : $current;
    $hex = isset($input['custom_color']) || isset($input['custom_color_picker'])
      ? ColorPreview::submittedColor($input, $saved_color)
      : $custom_color;
    $saved = ['id' => $current, 'label' => $labels[$current], 'custom_color' => $saved_color];
    $form['openintranet_mercury_colors']['preview_update'] = [
      '#type' => 'button',
      '#value' => $this->t('Preview colours'),
      '#name' => 'oi_color_preview',
      // A preview never saves and never reports form errors: an invalid hex
      // code is explained inside the preview.
      '#limit_validation_errors' => [],
      '#ajax' => [
        'callback' => [self::class, 'colorPreviewAjax'],
        'wrapper' => ColorPreview::WRAPPER_ID,
        'method' => 'html',
        // Fired by lib/color-scheme-form.js (debounced input, radios,
        // picker, Enter in the hex field); a click is the no-JS fallback.
        'event' => 'oi-color-preview',
        'progress' => ['type' => 'none'],
        'disable-refocus' => TRUE,
      ],
      '#attributes' => ['class' => ['js-hide'], 'data-oi-color-preview-update' => ''],
    ];
    $form['openintranet_mercury_colors']['preview'] = [
      '#type' => 'container',
      '#attributes' => [
        'id' => ColorPreview::WRAPPER_ID,
        'class' => ['oi-color-preview'],
        'aria-live' => 'polite',
      ],
      'content' => ColorPreview::build($scheme, $hex, $saved, $labels),
    ];

    $form['#validate'][] = [self::class, 'validateColorScheme'];
    $form['#submit'][] = [self::class, 'submitColorScheme'];
  }

  /**
   * Ajax callback of the colour preview: the content of the live region.
   *
   * Built from the raw input, so it never depends on validation or on what
   * the rebuilt form kept.
   */
  public static function colorPreviewAjax(array &$form, FormStateInterface $form_state): array {
    $config = \Drupal::config('openintranet_mercury.settings');
    $labels = self::colorSchemeLabels();
    $current = (string) ($config->get('color_scheme') ?? self::DEFAULT_COLOR_SCHEME);
    $current = in_array($current, self::COLOR_SCHEMES, TRUE) ? $current : self::DEFAULT_COLOR_SCHEME;
    $saved_color = ColorTokens::normalize((string) $config->get('custom_color')) ?? '';
    $input = $form_state->getUserInput();
    $scheme = is_string($input['color_scheme'] ?? NULL) && in_array($input['color_scheme'], self::COLOR_SCHEMES, TRUE) ? $input['color_scheme'] : $current;
    return ColorPreview::build(
      $scheme,
      ColorPreview::submittedColor($input, $saved_color),
      ['id' => $current, 'label' => $labels[$current], 'custom_color' => $saved_color],
      $labels,
    );
  }

  /**
   * Labels of the colour schemes.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Scheme id => label.
   */
  protected static function colorSchemeLabels(): array {
    return [
      'openintranet' => new TranslatableMarkup('Open Intranet'),
      'teal' => new TranslatableMarkup('Teal'),
      'violet' => new TranslatableMarkup('Violet'),
      'graphite' => new TranslatableMarkup('Graphite'),
      'custom' => new TranslatableMarkup('Custom colour'),
    ];
  }

  /**
   * Form validation: the custom colour must be #rrggbb.
   *
   * Only when "Custom colour" is selected: the hex field is hidden for the
   * other schemes, so an error there could not be fixed. Then the saved
   * colour is kept. The text field wins when it was changed, else the colour
   * picker (the only control without JavaScript sync). The picker and the
   * preview controls are never saved.
   */
  public static function validateColorScheme(array &$form, FormStateInterface $form_state): void {
    $saved = (string) ($form['openintranet_mercury_colors']['custom']['custom_color']['#default_value'] ?? '');
    $value = ColorPreview::submittedColor([
      'custom_color' => $form_state->getValue('custom_color'),
      'custom_color_picker' => $form_state->getValue('custom_color_picker'),
    ], $saved);
    // Helper controls, not settings: keep them out of the saved config.
    foreach (['custom_color_picker', 'custom_color_preview', 'oi_color_preview', 'preview_update'] as $key) {
      $form_state->unsetValue($key);
    }

    $normalized = ColorTokens::normalize($value);
    if ($form_state->getValue('color_scheme') !== 'custom') {
      $form_state->setValue('custom_color', $normalized ?? (ColorTokens::normalize($saved) ?? ''));
      return;
    }
    if ($normalized === NULL) {
      $form_state->setErrorByName('custom_color', new TranslatableMarkup('The brand colour must be a six-digit hex code such as #0f766e.'));
      return;
    }
    $form_state->setValue('custom_color', $normalized);
  }

  /**
   * Form submit: reports the computed contrast of a custom colour.
   */
  public static function submitColorScheme(array &$form, FormStateInterface $form_state): void {
    if ($form_state->getValue('color_scheme') !== 'custom') {
      return;
    }
    $hex = (string) $form_state->getValue('custom_color');
    $result = ColorTokens::fromHex($hex);
    $tokens = $result['tokens'];
    $messenger = \Drupal::messenger();
    $messenger->addStatus(new TranslatableMarkup('Custom colour @hex: text on buttons @button:1 (@text_colour text), links @link:1, focus ring @ring:1.', [
      '@hex' => $hex,
      '@button' => number_format($result['ratios']['primary-foreground on primary'], 2),
      '@text_colour' => $tokens['oi-on-brand'] === ColorTokens::WHITE ? new TranslatableMarkup('white') : new TranslatableMarkup('dark'),
      '@link' => number_format(min($result['ratios']['ink on card'], $result['ratios']['ink on background']), 2),
      '@ring' => number_format(min($result['ratios']['ring on card'], $result['ratios']['ring on background']), 2),
    ]));
    foreach (ColorPreview::adjustmentMessages($result['adjustments']) as $message) {
      $messenger->addWarning($message);
    }
  }

  /**
   * Decorative colour swatches (hidden from assistive technology).
   *
   * @param list<string> $colors
   *   Colours as #rrggbb.
   */
  protected function colorSwatches(array $colors): array {
    $build = [
      '#type' => 'container',
      '#attributes' => ['class' => ['oi-scheme-swatches'], 'aria-hidden' => 'true'],
    ];
    foreach ($colors as $delta => $color) {
      if (ColorTokens::normalize($color) === NULL) {
        continue;
      }
      $build[$delta] = [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#value' => '',
        '#attributes' => ['class' => ['oi-scheme-swatch'], 'style' => 'background-color: ' . $color],
      ];
    }
    return $build;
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
   * Implements hook_preprocess_HOOK() for field_multiple_value_form.
   *
   * Core labels the table of a multi-value field with an <h4>, which skips
   * heading levels wherever the form sits (/user/{uid}/edit: h1 > h4). The
   * <th> already names the column, so the label is a plain, bold span.
   */
  #[Hook('preprocess_field_multiple_value_form')]
  public function preprocessFieldMultipleValueForm(array &$variables): void {
    if (($variables['table']['#header'][0]['data']['#tag'] ?? NULL) === 'h4') {
      $variables['table']['#header'][0]['data']['#tag'] = 'span';
      $variables['table']['#header'][0]['data']['#attributes']->addClass('font-semibold');
    }
  }

  /**
   * Implements template_preprocess_html().
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    // Base-path-prefixed theme path for the font preload.
    $variables['openintranet_mercury_path'] = $this->requestStack->getCurrentRequest()->getBasePath() . '/' . $this->themeList->getPath('openintranet_mercury');

    // Colour scheme: tokens in src/theme.css keyed by data-color-scheme; a
    // custom colour adds its computed tokens (hex values only) inline.
    $cacheability = new CacheableMetadata();
    $scheme = $this->colorScheme($cacheability);
    $variables['html_attributes']->setAttribute('data-color-scheme', $scheme['id']);
    $variables['html_attributes']->setAttribute('data-layout-style', $this->layoutStyle($cacheability));
    if ($scheme['id'] === 'custom') {
      $css = ColorTokens::css(ColorTokens::fromHex($scheme['custom_color'])['tokens']);
      $variables['#attached']['html_head'][] = [
        [
          '#type' => 'html_tag',
          '#tag' => 'style',
          // ColorTokens::css() prints #rrggbb values only.
          '#value' => Markup::create($css),
        ],
        'openintranet_mercury_color_scheme',
      ];
    }

    // Profile pages: the <title> names the person, not the login name.
    $user = $this->routeMatch->getParameter('user');
    $profile_routes = ['entity.user.canonical', 'entity.user.edit_form'];
    if ($user instanceof UserInterface && in_array($this->routeMatch->getRouteName(), $profile_routes, TRUE)) {
      $variables['head_title']['title'] = $this->userFullName($user, $cacheability);
    }
    // Merge, never applyTo(): modules (e.g. frontend_editing) have already
    // added their cache metadata to the html variables.
    $this->renderer->addCacheableDependency($variables, $cacheability);
  }

  /**
   * Implements template_preprocess_page().
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    $variables['content_local_tasks'] = NULL;
    $account_page_cacheability = new CacheableMetadata();
    $variables['account_page'] = $this->accountPage($account_page_cacheability);
    $this->renderer->addCacheableDependency($variables, $account_page_cacheability);

    // The front page hides the page title block; its <h1> is the site name.
    $variables['front_heading'] = NULL;
    if (!empty($variables['is_front'])) {
      $site = $this->configFactory->get('system.site');
      $this->renderer->addCacheableDependency($variables, $site);
      $variables['front_heading'] = $site->get('name');
    }

    // The footer repeats the site logo (the new looks show it).
    $variables['footer_logo'] = $this->themeSettings->getSetting('logo.url') ?: NULL;
    $this->renderer->addCacheableDependency($variables, $this->configFactory->get('system.theme.global'));
    $this->renderer->addCacheableDependency($variables, $this->configFactory->get('openintranet_mercury.settings'));

    // The footer links to the help requests form, when the site has it.
    $variables['footer_help_url'] = NULL;
    if ($this->moduleHandler->moduleExists('webform')) {
      $help_form = $this->container->get('entity_type.manager')->getStorage('webform')->load('help_requests');
      if ($help_form) {
        $access = $help_form->access('submission_page', NULL, TRUE);
        $this->renderer->addCacheableDependency($variables, $help_form);
        $this->renderer->addCacheableDependency($variables, $access);
        if ($access->isAllowed()) {
          $variables['footer_help_url'] = $help_form->toUrl()->toString();
        }
      }
    }

    // The new looks greet the signed-in user on the front page, by first
    // name.
    $variables['front_welcome'] = NULL;
    if (!empty($variables['is_front']) && $this->currentUser->isAuthenticated()) {
      $variables['#cache']['contexts'][] = 'user';
      $account = $this->container->get('entity_type.manager')->getStorage('user')->load($this->currentUser->id());
      if ($account instanceof UserInterface) {
        $name_cacheability = new CacheableMetadata();
        $parts = $this->userNameParts($account, $name_cacheability);
        $variables['front_welcome'] = $parts[0] ?? (string) $account->getDisplayName();
        $this->renderer->addCacheableDependency($variables, $account);
        $this->renderer->addCacheableDependency($variables, $name_cacheability);
      }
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
   * Implements hook_preprocess_HOOK() for menu.
   *
   * Main menu in the new looks: a parent item is one button that only opens
   * its panel, and a child repeating its parent's link is left out. Classic
   * keeps the parent's link beside a caret button.
   */
  #[Hook('preprocess_menu')]
  public function preprocessMenu(array &$variables): void {
    if (($variables['menu_name'] ?? NULL) !== 'main') {
      return;
    }
    $cacheability = new CacheableMetadata();
    $new_look = $this->layoutStyle($cacheability) !== 'classic';
    // The label and the caret were two targets side by side in one item, one
    // leaving the page and one opening the panel. The whole item opens the
    // panel; the panel's "Go to" link leads to the page.
    $variables['parent_opens_panel'] = $new_look;
    // The panel links the parent's page, so a child with the same address
    // would be a second link to it.
    $variables['skip_repeated_parent'] = $new_look;
    $this->renderer->addCacheableDependency($variables, $cacheability);
  }

  /**
   * Returns the account page shell settings for the current route, or NULL.
   *
   * @return array{layout: string, variant: string, title: mixed, context: mixed}|null
   *   The shell layout, variant, heading and context line.
   */
  protected function accountPage(CacheableMetadata $cacheability): ?array {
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
      $account_page['title'] = $this->userFullName($user, $cacheability);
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
