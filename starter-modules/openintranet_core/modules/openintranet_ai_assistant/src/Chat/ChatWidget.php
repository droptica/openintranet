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
use Drupal\openintranet_ai_assistant\Retrieval\Text;
use Drupal\user\UserInterface;

/**
 * Renders the assistant's DeepChat block with the module's chat window.
 */
final class ChatWidget implements ChatWidgetInterface, TrustedCallbackInterface {

  /**
   * Words of the user's name that give the initials.
   */
  private const int INITIALS = 2;

  /**
   * User fields that make up the name shown on the intranet.
   */
  private const array NAME_FIELDS = ['field_first_name', 'field_last_name'];

  /**
   * The DeepChat setting with the CSS of the chat.
   */
  private const string STYLE = 'style';

  /**
   * The DeepChat setting of the text input.
   */
  private const string TEXT_INPUT = 'textInput';

  /**
   * The text input setting with its placeholder.
   */
  private const string PLACEHOLDER = 'placeholder';

  /**
   * The key of a text in DeepChat settings and messages.
   */
  private const string TEXT = 'text';

  /**
   * The key of the markup of a DeepChat message.
   */
  private const string HTML = 'html';

  /**
   * The DeepChat setting with the avatars.
   */
  private const string AVATARS = 'avatars';

  /**
   * The avatar of the assistant.
   */
  private const string AVATAR_AI = 'ai';

  /**
   * The avatar of the user.
   */
  private const string AVATAR_USER = 'user';

  /**
   * The key of the image of an avatar.
   */
  private const string AVATAR_SOURCE = 'src';

  /**
   * The DeepChat setting of the connection to the server.
   */
  private const string CONNECT = 'connect';

  /**
   * The key that turns streaming on.
   */
  private const string STREAM = 'stream';

  /**
   * The connection setting with the extra properties of every request.
   */
  private const string BODY_PROPS = 'additionalBodyProps';

  /**
   * The plugin setting that makes it stream its output.
   */
  private const string STREAM_OUTPUT = 'stream_output';

  /**
   * The DeepChat setting with the messages shown first.
   */
  private const string INTRO_MESSAGE = 'intromessage';

  /**
   * The block setting with the name shown for a user without one.
   */
  private const string DEFAULT_USERNAME = 'default_username';

  /**
   * The block setting with the greeting.
   */
  private const string FIRST_MESSAGE = 'first_message';

  /**
   * The entity type ID of users.
   */
  private const string USER_ENTITY_TYPE = 'user';

  /**
   * The path of the avatar of the assistant inside the module.
   */
  private const string ASSISTANT_AVATAR_PATH = '/images/assistant.svg';

  /**
   * Matches a letter or a digit.
   */
  private const string LETTER_OR_DIGIT_PATTERN = '/[\p{L}\p{N}]/u';

  /**
   * The start of an SVG image as a data URI.
   */
  private const string SVG_DATA_URI_PREFIX = 'data:image/svg+xml;base64,';

  /**
   * Constructs the widget.
   *
   * @param \Drupal\Core\File\FileUrlGeneratorInterface $fileUrlGenerator
   *   The file URL generator.
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   The module extension list.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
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
    return [self::PRE_RENDER];
  }

  /**
   * {@inheritdoc}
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
      $config->get(Assistant::SUGGESTIONS) ?? [],
      TRUE === $config->get(Assistant::STREAM),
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
    $deepchat[self::STYLE] = ($deepchat[self::STYLE] ?? '') . ' height: 100%; width: 100%;';

    $text_input = Json::decode($deepchat[self::TEXT_INPUT] ?? '[]') ?? [];
    $text_input[self::PLACEHOLDER][self::TEXT] = (string) new TranslatableMarkup('Ask a question…');
    $deepchat[self::TEXT_INPUT] = Json::encode($text_input);

    $avatars = Json::decode($deepchat[self::AVATARS] ?? '[]') ?? [];
    $avatars[self::AVATAR_AI][self::AVATAR_SOURCE] ??= $this->assistantAvatar();
    $initials = $this->initials($this->userName((string) ($settings[self::DEFAULT_USERNAME] ?? '')));

    if (
      FALSE === isset($avatars[self::AVATAR_USER][self::AVATAR_SOURCE])
      && '' !== $initials
    ) {
      $avatars[self::AVATAR_USER][self::AVATAR_SOURCE] = $this->initialsAvatar($initials);
    }

    $deepchat[self::AVATARS] = Json::encode($avatars);
    $connect = Json::decode($deepchat[self::CONNECT] ?? '[]') ?? [];
    $connect[self::STREAM] = $stream;
    // DeepChatApi checks this one with === 1.
    $connect[self::BODY_PROPS][self::STREAM] = (int) $stream;
    $connect[self::BODY_PROPS][self::PLUGIN_CONFIGURATION][self::STREAM_OUTPUT] = $stream;
    $deepchat[self::CONNECT] = Json::encode($connect);

    $deepchat[self::INTRO_MESSAGE] = Json::encode($this->introMessages((string) ($settings[self::FIRST_MESSAGE] ?? ''), $suggestions));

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
    $messages = '' === $greeting ? [] : [[self::TEXT => $greeting]];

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

    $messages[] = [self::HTML => $html . '</div>'];

    return $messages;
  }

  /**
   * The URL of the module's assistant avatar.
   *
   * @return string
   *   The avatar image URL.
   */
  private function assistantAvatar(): string {
    return $this->fileUrlGenerator->generateString($this->moduleList->getPath(Assistant::MODULE) . self::ASSISTANT_AVATAR_PATH);
  }

  /**
   * The current user's first and last name, or the given fallback.
   *
   * @param string $fallback
   *   Name used when the user has no first or last name.
   *
   * @return string
   *   The name, never NULL.
   */
  private function userName(string $fallback): string {
    $user = $this->entityTypeManager->getStorage(self::USER_ENTITY_TYPE)->load($this->currentUser->id());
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
   *
   * @param string $name
   *   The full name.
   *
   * @return string
   *   At most two letters; empty when the name has none.
   */
  private function initials(string $name): string {
    $initials = '';

    foreach (preg_split(Text::WHITESPACE_PATTERN, trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
      if (1 === preg_match(self::LETTER_OR_DIGIT_PATTERN, $word, $match)) {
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
   *
   * @param string $initials
   *   The letters to draw.
   *
   * @return string
   *   The data URI of the SVG image.
   */
  private function initialsAvatar(string $initials): string {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 26 26">'
      . '<circle cx="13" cy="13" r="13" fill="#DEE1FC"/>'
      . '<text x="13" y="13" dy=".35em" text-anchor="middle" font-family="Figtree, system-ui, sans-serif" font-size="10" font-weight="700" fill="#313EB8">'
      . Html::escape($initials)
      . '</text></svg>';

    return self::SVG_DATA_URI_PREFIX . base64_encode($svg);
  }

}
