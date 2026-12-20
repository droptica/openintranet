<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\user\UserInterface;

/**
 * Renders the assistant's DeepChat block with the module's chat window.
 */
final class ChatWidget implements TrustedCallbackInterface {

  /**
   * The theme hook of the chat window.
   */
  public const string THEME_HOOK = 'ai_deepchat__openintranet_assistant';

  /**
   * Words of the user's name that give the initials.
   */
  private const int INITIALS = 2;

  /**
   * User fields that make up the name shown on the intranet.
   */
  private const array NAME_FIELDS = ['field_first_name', 'field_last_name'];

  /**
   * Constructs the widget.
   */
  public function __construct(
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly ModuleExtensionList $moduleList,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AccountProxyInterface $currentUser,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['preRender'];
  }

  /**
   * Switches the built DeepChat block to the chat window.
   */
  public function preRender(array $build): array {
    if (FALSE === isset($build['content']['#deepchat_settings'])) {
      return $build;
    }

    $config = $this->configFactory->get(Assistant::SETTINGS);
    $build['content']['#theme'] = self::THEME_HOOK;
    $build['content']['#deepchat_settings'] = $this->deepChatSettings(
      $build['content']['#deepchat_settings'],
      $build['content']['#settings'] ?? [],
      $config->get('suggestions') ?? [],
      TRUE === $config->get('stream'),
    );
    CacheableMetadata::createFromRenderArray($build)->addCacheableDependency($config)->applyTo($build);

    return $build;
  }

  /**
   * Adjusts the DeepChat attributes to the chat window.
   *
   * @param array<string, string> $deepchat
   *   DeepChat attributes, arrays JSON-encoded.
   * @param array<string, mixed> $settings
   *   The block's runtime settings.
   * @param string[] $suggestions
   *   Questions offered in an empty chat.
   * @param bool $stream
   *   Whether replies are streamed; overrides the block's own stream settings.
   *
   * @return array<string, string>
   *   The adjusted attributes.
   */
  private function deepChatSettings(array $deepchat, array $settings, array $suggestions, bool $stream): array {
    // Overrides the width/height that ai_chatbot already sets in `style`.
    $deepchat['style'] = ($deepchat['style'] ?? '') . ' height: 100%; width: 100%;';

    $text_input = Json::decode($deepchat['textInput'] ?? '[]') ?? [];
    $text_input['placeholder']['text'] = (string) new TranslatableMarkup('Ask a question…');
    $deepchat['textInput'] = Json::encode($text_input);

    $avatars = Json::decode($deepchat['avatars'] ?? '[]') ?? [];
    $avatars['ai']['src'] ??= $this->assistantAvatar();
    $initials = $this->initials($this->userName((string) ($settings['default_username'] ?? '')));

    if (
      FALSE === isset($avatars['user']['src'])
      && '' !== $initials
    ) {
      $avatars['user']['src'] = $this->initialsAvatar($initials);
    }

    $deepchat['avatars'] = Json::encode($avatars);
    $connect = Json::decode($deepchat['connect'] ?? '[]') ?? [];
    $connect['stream'] = $stream;
    // DeepChatApi checks this one with === 1.
    $connect['additionalBodyProps']['stream'] = (int) $stream;
    $connect['additionalBodyProps']['plugin_configuration']['stream_output'] = $stream;
    $deepchat['connect'] = Json::encode($connect);

    $deepchat['intromessage'] = Json::encode($this->introMessages((string) ($settings['first_message'] ?? ''), $suggestions));

    return $deepchat;
  }

  /**
   * The greeting and the suggested questions as DeepChat intro messages.
   *
   * @param string $greeting
   *   The block's first message.
   * @param string[] $suggestions
   *   Questions offered in an empty chat.
   *
   * @return list<array<string, string>>
   *   The intro messages.
   */
  private function introMessages(string $greeting, array $suggestions): array {
    $messages = '' === $greeting ? [] : [['text' => $greeting]];

    if ([] === $suggestions) {
      return $messages;
    }

    // DeepChat treats the `deep-chat-temporary-message` class as removable
    // intro content.
    $html = '<div class="deep-chat-temporary-message oi-suggestions"><p class="oi-suggestions__label">'
      . Html::escape((string) new TranslatableMarkup('Try asking'))
      . '</p>';

    foreach ($suggestions as $question) {
      $html .= '<button class="deep-chat-suggestion-button oi-suggestions__chip">' . Html::escape($question) . '</button>';
    }

    $messages[] = ['html' => $html . '</div>'];

    return $messages;
  }

  /**
   * The URL of the module's assistant avatar.
   */
  private function assistantAvatar(): string {
    return $this->fileUrlGenerator->generateString($this->moduleList->getPath('openintranet_ai_assistant') . '/images/assistant.svg');
  }

  /**
   * The current user's first and last name, or the given fallback.
   */
  private function userName(string $fallback): string {
    $user = $this->entityTypeManager->getStorage('user')->load($this->currentUser->id());
    $parts = [];

    foreach (self::NAME_FIELDS as $field) {
      if ($user instanceof UserInterface && $user->hasField($field)) {
        $parts[] = trim((string) $user->get($field)->value);
      }
    }

    $name = implode(' ', array_filter($parts));

    return '' === $name ? $fallback : $name;
  }

  /**
   * Upper-case first letters of the first words of a name.
   */
  private function initials(string $name): string {
    $initials = '';

    foreach (preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
      if (1 === preg_match('/[\p{L}\p{N}]/u', $word, $match)) {
        $initials .= mb_strtoupper($match[0]);
      }

      if (self::INITIALS === mb_strlen($initials)) {
        break;
      }
    }

    return $initials;
  }

  /**
   * An avatar image with the initials, as a data URI.
   */
  private function initialsAvatar(string $initials): string {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 26 26">'
      . '<circle cx="13" cy="13" r="13" fill="#DEE1FC"/>'
      . '<text x="13" y="13" dy=".35em" text-anchor="middle" font-family="Figtree, system-ui, sans-serif" font-size="10" font-weight="700" fill="#313EB8">'
      . Html::escape($initials)
      . '</text></svg>';

    return 'data:image/svg+xml;base64,' . base64_encode($svg);
  }

}
