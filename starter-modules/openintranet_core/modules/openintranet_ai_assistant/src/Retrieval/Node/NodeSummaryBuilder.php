<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Node;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeInterface;
use Drupal\openintranet_ai_assistant\Retrieval\Summary\SummaryBuilderBase;
use Drupal\openintranet_ai_assistant\Retrieval\Text;
use Drupal\openintranet_ai_assistant\Retrieval\ViewableTextInterface;

/**
 * Describes a node: title, content type, date and a short summary.
 */
final class NodeSummaryBuilder extends SummaryBuilderBase {

  /**
   * Maximum length of the summary.
   */
  private const int SUMMARY_LENGTH = 300;

  /**
   * Constructs the builder.
   */
  public function __construct(
    private readonly ViewableTextInterface $viewableText,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function applies(ContentEntityInterface $entity): bool {
    return $entity instanceof NodeInterface;
  }

  /**
   * {@inheritdoc}
   */
  public function build(ContentEntityInterface $entity, AccountInterface $account): array {
    assert($entity instanceof NodeInterface);
    $summary = $this->viewableText->text($entity, 'field_intro', $account)
      ?? $this->viewableText->text($entity, 'body', $account);

    return [
      'id' => (int) $entity->id(),
      'title' => (string) $entity->label(),
      'type' => (string) $entity->get('type')->entity?->label(),
      'url' => $this->url($entity),
      'published' => $this->date($entity, 'created', $account),
      'summary' => NULL === $summary ? NULL : Text::truncate($summary, self::SUMMARY_LENGTH),
    ];
  }

  /**
   * Formats a timestamp field the account may view as a date.
   */
  private function date(ContentEntityInterface $entity, string $field_name, AccountInterface $account): ?string {
    $items = $this->viewableText->field($entity, $field_name, $account);

    if (NULL === $items) {
      return NULL;
    }

    return $this->dateFormatter->format((int) $items->value, 'custom', 'Y-m-d');
  }

}
