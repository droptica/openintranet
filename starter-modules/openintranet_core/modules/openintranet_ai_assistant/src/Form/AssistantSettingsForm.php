<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Form;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\ConfigTarget;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Chat\AssistantAvailabilityInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Chat limits, suggested questions and the assistant's setup status.
 */
final class AssistantSettingsForm extends ConfigFormBase {

  /**
   * The shortest period a user may be limited over, in seconds.
   */
  private const int MIN_FLOOD_WINDOW = 60;

  /**
   * The most extra runs an answer may be given.
   */
  private const int MAX_EXTRA_STEPS = 10;

  /**
   * The rows of the suggested questions field.
   */
  private const int SUGGESTIONS_ROWS = 4;

  /**
   * The cache context of the permissions of the user.
   */
  private const string PERMISSIONS_CACHE_CONTEXT = 'user.permissions';

  /**
   * The route of the edit form of an assistant.
   */
  private const string ASSISTANT_ROUTE = 'entity.ai_assistant.edit_form';

  /**
   * The route parameter of that route.
   */
  private const string ASSISTANT_PARAMETER = 'ai_assistant';

  /**
   * The route of the edit form of an agent.
   */
  private const string AGENT_ROUTE = 'entity.ai_agent.edit_form';

  /**
   * The route parameter of that route.
   */
  private const string AGENT_PARAMETER = 'ai_agent';

  /**
   * The route of the AI providers page.
   */
  private const string PROVIDERS_ROUTE = 'ai.admin_providers';

  /**
   * The route of the list of keys.
   */
  private const string KEYS_ROUTE = 'entity.key.collection';

  /**
   * The assistant availability check.
   */
  protected AssistantAvailabilityInterface $availability;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $instance = parent::create($container);
    $instance->availability = $container->get(AssistantAvailabilityInterface::class);

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'openintranet_ai_assistant_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return [Assistant::SETTINGS];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $access = $this->availability->access(Assistant::ID);
    $form['status'] = [
      '#type' => 'item',
      '#title' => $this->t('Status'),
      '#markup' => $this->status($access),
    ];

    $form['setup'] = [
      '#theme' => 'item_list',
      '#title' => $this->t('Provider, model and key'),
      '#items' => $this->setupLinks(),
    ];

    $form['limits'] = [
      '#type' => 'details',
      '#title' => $this->t('Limits'),
      '#open' => TRUE,
    ];

    $form['limits']['flood_limit'] = [
      '#type' => 'number',
      '#title' => $this->t('Messages per user'),
      '#description' => $this->t('How many messages one user may send within the period below.'),
      '#min' => 1,
      '#required' => TRUE,
      '#config_target' => Assistant::SETTINGS . ':' . Assistant::FLOOD_LIMIT,
    ];

    $form['limits']['flood_window'] = [
      '#type' => 'number',
      '#title' => $this->t('Period'),
      '#field_suffix' => $this->t('seconds'),
      '#min' => self::MIN_FLOOD_WINDOW,
      '#required' => TRUE,
      '#config_target' => Assistant::SETTINGS . ':' . Assistant::FLOOD_WINDOW,
    ];

    $form['limits']['max_continue_rounds'] = [
      '#type' => 'number',
      '#title' => $this->t('Extra steps per answer'),
      '#description' => $this->t('How many more times the agent may run when it has not finished an answer. Each run is another call to the provider.'),
      '#min' => 0,
      '#max' => self::MAX_EXTRA_STEPS,
      '#required' => TRUE,
      '#config_target' => Assistant::SETTINGS . ':' . Assistant::MAX_CONTINUE_ROUNDS,
    ];

    $form['suggestions'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Suggested questions'),
      '#description' => $this->t('Offered as buttons when the conversation is empty. One question per line, at most four.'),
      '#rows' => self::SUGGESTIONS_ROWS,
      '#config_target' => new ConfigTarget(
        Assistant::SETTINGS,
        Assistant::SUGGESTIONS,
        fromConfig: static fn(array $questions): string => implode("\n", $questions),
        toConfig: static fn(string $text): array => array_values(array_filter(
          array_map(trim(...), explode("\n", $text)),
          static fn(string $question): bool => '' !== $question,
        )),
      ),
    ];

    $form['stream'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Stream replies'),
      '#description' => $this->t('Show the answer while it is written. The send button becomes a Stop button; a stopped answer is kept as far as it got.'),
      '#config_target' => Assistant::SETTINGS . ':' . Assistant::STREAM,
    ];

    CacheableMetadata::createFromRenderArray($form)
      ->addCacheableDependency($access)
      ->addCacheContexts([self::PERMISSIONS_CACHE_CONTEXT])
      ->applyTo($form);

    return parent::buildForm($form, $form_state);
  }

  /**
   * Describes whether the chat can answer and, if not, why.
   *
   * @param \Drupal\Core\Access\AccessResultInterface $access
   *   The assistant's availability.
   *
   * @return string
   *   The status line.
   */
  private function status(AccessResultInterface $access): string {
    if (TRUE === $access->isAllowed()) {
      return (string) $this->t('The assistant is available.');
    }

    $reason = $access instanceof AccessResultReasonInterface ? (string) $access->getReason() : '';

    return (string) $this->t('The chat is hidden: @reason', ['@reason' => $reason]);
  }

  /**
   * Links to the contrib pages that hold the provider, model and key.
   *
   * @return list<array<string, mixed>>
   *   Render arrays of the links the current user may open.
   */
  private function setupLinks(): array {
    $links = [
      (string) $this->t('Provider and model of the assistant') => Url::fromRoute(self::ASSISTANT_ROUTE, [self::ASSISTANT_PARAMETER => Assistant::ID]),
      (string) $this->t('Instructions and tools of the agent') => Url::fromRoute(self::AGENT_ROUTE, [self::AGENT_PARAMETER => Assistant::ID]),
      (string) $this->t('AI providers') => Url::fromRoute(self::PROVIDERS_ROUTE),
      (string) $this->t('Keys') => Url::fromRoute(self::KEYS_ROUTE),
    ];
    $items = [];

    foreach ($links as $title => $url) {
      if (TRUE === $url->access()) {
        $items[] = ['#type' => 'link', '#title' => $title, '#url' => $url];
      }
    }

    return $items;
  }

}
