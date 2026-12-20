<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Form;

use Drupal\Core\Access\AccessResultReasonInterface;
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
    $form['status'] = [
      '#type' => 'item',
      '#title' => $this->t('Status'),
      '#markup' => $this->status(),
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
      '#config_target' => Assistant::SETTINGS . ':flood_limit',
    ];

    $form['limits']['flood_window'] = [
      '#type' => 'number',
      '#title' => $this->t('Period'),
      '#field_suffix' => $this->t('seconds'),
      '#min' => 60,
      '#required' => TRUE,
      '#config_target' => Assistant::SETTINGS . ':flood_window',
    ];

    $form['limits']['max_continue_rounds'] = [
      '#type' => 'number',
      '#title' => $this->t('Extra steps per answer'),
      '#description' => $this->t('How many more times the agent may run when it has not finished an answer. Each run is another call to the provider.'),
      '#min' => 0,
      '#max' => 10,
      '#required' => TRUE,
      '#config_target' => Assistant::SETTINGS . ':max_continue_rounds',
    ];

    $form['suggestions'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Suggested questions'),
      '#description' => $this->t('Offered as buttons when the conversation is empty. One question per line, at most four.'),
      '#rows' => 4,
      '#config_target' => new ConfigTarget(
        Assistant::SETTINGS,
        'suggestions',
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
      '#config_target' => Assistant::SETTINGS . ':stream',
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * Describes whether the chat can answer and, if not, why.
   */
  private function status(): string {
    $access = $this->availability->access(Assistant::ID);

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
      (string) $this->t('Provider and model of the assistant') => Url::fromRoute('entity.ai_assistant.edit_form', ['ai_assistant' => Assistant::ID]),
      (string) $this->t('Instructions and tools of the agent') => Url::fromRoute('entity.ai_agent.edit_form', ['ai_agent' => Assistant::ID]),
      (string) $this->t('AI providers') => Url::fromRoute('ai.admin_providers'),
      (string) $this->t('Keys') => Url::fromRoute('entity.key.collection'),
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
