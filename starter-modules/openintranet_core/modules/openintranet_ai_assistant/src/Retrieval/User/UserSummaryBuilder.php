<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\User;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\openintranet_ai_assistant\Retrieval\Summary\SummaryBuilderBase;
use Drupal\openintranet_ai_assistant\Retrieval\Text;
use Drupal\openintranet_ai_assistant\Retrieval\ViewableTextInterface;
use Drupal\user\UserInterface;

/**
 * Describes a person as the employee directory does.
 */
final class UserSummaryBuilder extends SummaryBuilderBase {

  /**
   * Maximum length of the "about" text.
   */
  private const int ABOUT_LENGTH = 200;

  /**
   * Constructs the builder.
   */
  public function __construct(
    private readonly ViewableTextInterface $viewableText,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function applies(ContentEntityInterface $entity): bool {
    return $entity instanceof UserInterface;
  }

  /**
   * {@inheritdoc}
   */
  public function build(ContentEntityInterface $entity, AccountInterface $account): array {
    assert($entity instanceof UserInterface);
    $about = $this->viewableText->text($entity, 'field_about', $account);

    return [
      'id' => (int) $entity->id(),
      'title' => $entity->getDisplayName(),
      'job_title' => $this->viewableText->text($entity, 'field_name', $account),
      'department' => $this->viewableText->labels($entity, 'field_department', $account),
      'office' => $this->viewableText->labels($entity, 'field_office', $account),
      'manager' => $this->viewableText->labels($entity, 'field_manager', $account),
      'phone' => $this->viewableText->field($entity, 'field_phone', $account)?->value,
      'about' => NULL === $about ? NULL : Text::truncate($about, self::ABOUT_LENGTH),
      'url' => $this->url($entity),
    ];
  }

}
