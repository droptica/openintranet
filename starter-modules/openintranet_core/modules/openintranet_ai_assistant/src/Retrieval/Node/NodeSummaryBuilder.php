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
   * The node field with its content type.
   */
  public const string TYPE_FIELD = 'type';

  /**
   * The node field with the time it was created.
   */
  public const string CREATED_FIELD = 'created';

  /**
   * The node field with its introduction.
   */
  private const string INTRO_FIELD = 'field_intro';

  /**
   * The node field with its body.
   */
  private const string BODY_FIELD = 'body';

  /**
   * Constructs the builder.
   *
   * @param \Drupal\openintranet_ai_assistant\Retrieval\ViewableTextInterface $viewableText
   *   The viewable text reader.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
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
    $summary = $this->viewableText->text($entity, self::INTRO_FIELD, $account)
      ?? $this->viewableText->text($entity, self::BODY_FIELD, $account);

    return [
      'id' => (int) $entity->id(),
      'title' => (string) $entity->label(),
      'type' => (string) $entity->get(self::TYPE_FIELD)->entity?->label(),
      'url' => $this->url($entity),
      'published' => $this->day($this->viewableText->field($entity, self::CREATED_FIELD, $account), $this->dateFormatter),
      'summary' => NULL === $summary ? NULL : Text::truncate($summary, self::SUMMARY_LENGTH),
    ];
  }

}
