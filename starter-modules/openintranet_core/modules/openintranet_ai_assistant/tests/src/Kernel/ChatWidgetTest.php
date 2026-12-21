<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Kernel;

use Drupal\ai_assistant_api\Entity\AiAssistant;
use Drupal\block\Entity\Block;
use Drupal\Component\Serialization\Json;
use Drupal\Component\Serialization\Yaml;
use Drupal\Component\Utility\Html;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the assistant's chat window.
 */
#[Group('openintranet_ai_assistant')]
#[RunTestsInSeparateProcesses]
final class ChatWidgetTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'block',
    'key',
    'ai',
    'ai_assistant_api',
    'ai_chatbot',
    'openintranet_ai_assistant',
  ];

  /**
   * Blocks placed so far.
   */
  private int $blocks = 0;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installConfig(['ai', 'openintranet_ai_assistant']);
    $this->container->get('theme_installer')->install(['stark']);
    $this->config('system.theme')->set('default', 'stark')->save();

    $path = $this->container->get('extension.list.module')->getPath('openintranet_ai_assistant');
    $data = Yaml::decode((string) file_get_contents($path . '/config/optional/ai_assistant_api.ai_assistant.openintranet_assistant.yml'));
    unset($data['dependencies']);
    AiAssistant::create($data)->save();

    $this->setUpCurrentUser(['name' => 'maria smith-jones']);
  }

  /**
   * Tests that the assistant's block renders the chat window.
   */
  public function testChatWindow(): void {
    $html = $this->renderChat();

    $this->assertStringContainsString('chat-container chat-collapsed oi-chat', $html);
    $this->assertStringContainsString('data-chat-id="bot1"', $html);
    $this->assertStringContainsString('class="ai-deepchat--header oi-chat__launcher"', $html);
    $this->assertStringContainsString('Intranet assistant', $html);
    $this->assertStringContainsString('Searches intranet content', $html);
    $this->assertStringContainsString('--oi-chat-height: 560px', $html);
    $this->assertStringNotContainsString('chat-dropdown', $html);

    $deepchat = $this->deepChatAttributes($html);
    $this->assertSame('deepchat-element', $deepchat['class']);
    $this->assertStringEndsWith('height: 100%; width: 100%;', $deepchat['style']);
    $this->assertSame('Ask a question…', Json::decode($deepchat['textinput'])['placeholder']['text']);

    $avatars = Json::decode($deepchat['avatars']);
    $this->assertStringEndsWith('/openintranet_ai_assistant/images/assistant.svg', $avatars['ai']['src']);
    $this->assertStringStartsWith('data:image/svg+xml;base64,', $avatars['user']['src']);
    $this->assertStringContainsString('>MS</text>', base64_decode(substr($avatars['user']['src'], 26)));
  }

  /**
   * Tests that the stream setting decides the block's stream flags.
   */
  public function testStreamSetting(): void {
    $connect = Json::decode($this->deepChatAttributes($this->renderChat(['stream' => TRUE]))['connect']);
    $this->assertFalse($connect['stream']);
    $this->assertSame(0, $connect['additionalBodyProps']['stream']);
    $this->assertFalse($connect['additionalBodyProps']['plugin_configuration']['stream_output']);
    $this->assertSame(Assistant::ID, $connect['additionalBodyProps']['plugin_configuration']['assistant_id']);

    $this->config('openintranet_ai_assistant.settings')->set('stream', TRUE)->save();
    $connect = Json::decode($this->deepChatAttributes($this->renderChat())['connect']);
    $this->assertTrue($connect['stream']);
    $this->assertSame(1, $connect['additionalBodyProps']['stream']);
    $this->assertTrue($connect['additionalBodyProps']['plugin_configuration']['stream_output']);
  }

  /**
   * Tests the greeting and the suggested questions.
   */
  public function testSuggestions(): void {
    $this->config('openintranet_ai_assistant.settings')->set('suggestions', ['Where is <b>it</b>?', 'Who is new?'])->save();
    $build = [];
    $html = $this->renderChat(['first_message' => 'Hi!'], $build);

    $intro = Json::decode($this->deepChatAttributes($html)['intromessage']);
    $this->assertSame(['text' => 'Hi!'], $intro[0]);
    $this->assertStringContainsString('deep-chat-temporary-message', $intro[1]['html']);
    $this->assertStringContainsString('Try asking', $intro[1]['html']);
    $this->assertStringContainsString('deep-chat-suggestion-button oi-suggestions__chip">Where is &lt;b&gt;it&lt;/b&gt;?</button>', $intro[1]['html']);
    $this->assertStringContainsString('>Who is new?</button>', $intro[1]['html']);
    $this->assertContains('config:openintranet_ai_assistant.settings', $build['#cache']['tags']);

    $this->config('openintranet_ai_assistant.settings')->set('suggestions', [])->save();
    $intro = Json::decode($this->deepChatAttributes($this->renderChat(['first_message' => 'Hi!']))['intromessage']);
    $this->assertSame([['text' => 'Hi!']], $intro);
  }

  /**
   * Tests that a bot image set on the block is kept.
   */
  public function testBotImageKept(): void {
    $avatars = Json::decode($this->deepChatAttributes($this->renderChat(['bot_image' => '/custom.svg']))['avatars']);

    $this->assertSame('/custom.svg', $avatars['ai']['src']);
  }

  /**
   * Tests that the initials come from the first and last name fields.
   */
  public function testInitialsFromNameFields(): void {
    foreach (['field_first_name', 'field_last_name'] as $field_name) {
      FieldStorageConfig::create(['field_name' => $field_name, 'entity_type' => 'user', 'type' => 'string'])->save();
      FieldConfig::create(['field_name' => $field_name, 'entity_type' => 'user', 'bundle' => 'user'])->save();
    }

    $this->setUpCurrentUser(['name' => 'sophia.brown', 'field_first_name' => 'Sophia', 'field_last_name' => 'Brown']);
    $avatars = Json::decode($this->deepChatAttributes($this->renderChat())['avatars']);
    $this->assertStringContainsString('>SB</text>', base64_decode(substr($avatars['user']['src'], 26)));

    $this->setUpCurrentUser(['name' => 'jan.kowalski']);
    $avatars = Json::decode($this->deepChatAttributes($this->renderChat())['avatars']);
    $this->assertStringContainsString('>J</text>', base64_decode(substr($avatars['user']['src'], 26)));
  }

  /**
   * Tests that a name without letters or digits gives no initials avatar.
   */
  public function testNoInitials(): void {
    $this->setUpCurrentUser(['name' => '-- --']);
    $avatars = Json::decode($this->deepChatAttributes($this->renderChat())['avatars']);

    $this->assertArrayNotHasKey('user', $avatars);
  }

  /**
   * Tests that other chats keep the ai_chatbot window.
   */
  public function testOtherChatsUntouched(): void {
    $other_assistant = $this->renderChat(['plugin_configuration' => ['assistant_id' => 'other']]);
    $this->assertStringNotContainsString('oi-chat', $other_assistant);
    $this->assertStringContainsString('chat-dropdown', $other_assistant);

    $toolbar = $this->renderChat(['placement' => 'toolbar']);
    $this->assertStringContainsString('<deep-chat', $toolbar);
    $this->assertStringNotContainsString('oi-chat', $toolbar);
  }

  /**
   * Places and renders a DeepChat block.
   *
   * @param array<string, mixed> $settings
   *   Block settings overriding the assistant's chat defaults.
   * @param array<string, mixed> $build
   *   Receives the rendered block's render array.
   *
   * @return string
   *   The rendered block HTML.
   */
  private function renderChat(array $settings = [], array &$build = []): string {
    $block = Block::create([
      'id' => 'chat' . ++$this->blocks,
      'theme' => 'stark',
      'region' => 'content',
      'plugin' => 'ai_deepchat_block',
      'settings' => $settings + [
        'label' => 'Intranet assistant',
        'bot_name' => 'Intranet assistant',
        'bot_image' => '',
        'use_username' => TRUE,
        'placement' => 'bottom-right',
        'width' => '420px',
        'height' => '560px',
        'chat_processor_plugin' => 'ai_assistant_api_processor',
        'plugin_configuration' => ['assistant_id' => Assistant::ID],
      ],
    ]);
    $block->save();
    $build = $this->container->get('entity_type.manager')->getViewBuilder('block')->view($block);

    return (string) $this->container->get('renderer')->renderInIsolation($build);
  }

  /**
   * Returns the attributes of the rendered deep-chat element.
   *
   * @param string $html
   *   The rendered block HTML.
   *
   * @return array<string, string>
   *   Attribute values by lower-case name.
   */
  private function deepChatAttributes(string $html): array {
    $element = Html::load($html)->getElementsByTagName('deep-chat')->item(0);
    $this->assertNotNull($element);
    $attributes = [];

    foreach ($element->attributes as $attribute) {
      $attributes[$attribute->name] = $attribute->value;
    }

    return $attributes;
  }

}
