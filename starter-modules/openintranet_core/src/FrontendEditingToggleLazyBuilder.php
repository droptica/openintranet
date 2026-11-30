<?php

declare(strict_types=1);

namespace Drupal\openintranet_core;

use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\user\UserDataInterface;

/**
 * Renders the Frontend Editing on/off toggle as a placeholder.
 *
 * @see openintranet_core_preprocess_html()
 */
final class FrontendEditingToggleLazyBuilder implements TrustedCallbackInterface {

  use StringTranslationTrait;

  public const string CALLBACK = 'openintranet_core.frontend_editing_toggle_lazy_builder:build';

  public const string LIBRARY = 'openintranet_core/frontend_editing_toggle';

  public const string HIDDEN_BODY_CLASS = 'frontend-editing--hidden';

  private const string USER_DATA_MODULE = 'frontend_editing';

  private const string USER_DATA_KEY = 'enabled';

  /**
   * Constructs the lazy builder.
   *
   * @param \Drupal\user\UserDataInterface $userData
   *   The user data service.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   */
  public function __construct(
    private readonly UserDataInterface $userData,
    private readonly AccountInterface $currentUser,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['build'];
  }

  /**
   * Lazy builder: renders the toggle for the current user.
   *
   * @return array
   *   The toggle render array.
   */
  public function build(): array {
    $enabled = $this->userData->get(self::USER_DATA_MODULE, $this->currentUser->id(), self::USER_DATA_KEY);
    $classes = ['use-ajax', 'frontend-editing-toggle-link', $enabled ? 'frontend-editing--enabled' : ''];

    if (NULL === $enabled) {
      $classes[] = 'frontend-editing-toggle-not-configured';
    }

    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['frontend-editing-toggle']],
      'link' => [
        '#type' => 'link',
        '#title' => $enabled ? $this->t('On') : $this->t('Off'),
        '#url' => Url::fromRoute('frontend_editing.toggle'),
        '#attributes' => [
          'class' => $classes,
          'id' => 'frontend-editing-toggle-link',
          'data-toggle-state' => $enabled,
          'title' => $enabled ? $this->t('Disable frontend editing actions') : $this->t('Enable frontend editing actions'),
        ],
        '#attached' => [
          'library' => [
            'core/drupal.ajax',
            'frontend_editing/ui_toggle',
            self::LIBRARY,
          ],
        ],
      ],
      '#cache' => ['contexts' => ['user']],
    ];
  }

}
