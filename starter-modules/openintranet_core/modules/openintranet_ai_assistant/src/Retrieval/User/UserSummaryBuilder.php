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
   * The user field with the text about them.
   */
  private const string ABOUT_FIELD = 'field_about';

  /**
   * The user field with the job title.
   */
  private const string JOB_TITLE_FIELD = 'field_name';

  /**
   * The user field with the manager.
   */
  private const string MANAGER_FIELD = 'field_manager';

  /**
   * The user field with the phone number.
   */
  private const string PHONE_FIELD = 'field_phone';

  /**
   * Constructs the builder.
   *
   * @param \Drupal\openintranet_ai_assistant\Retrieval\ViewableTextInterface $viewableText
   *   The viewable text reader.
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
    $about = $this->viewableText->text($entity, self::ABOUT_FIELD, $account);

    return [
      'id' => (int) $entity->id(),
      'title' => $entity->getDisplayName(),
      'job_title' => $this->viewableText->text($entity, self::JOB_TITLE_FIELD, $account),
      'department' => $this->viewableText->labels($entity, EmployeeDirectoryInterface::DEPARTMENT_FIELD, $account),
      'office' => $this->viewableText->labels($entity, EmployeeDirectoryInterface::OFFICE_FIELD, $account),
      'manager' => $this->viewableText->labels($entity, self::MANAGER_FIELD, $account),
      'phone' => $this->viewableText->field($entity, self::PHONE_FIELD, $account)?->value,
      'about' => NULL === $about ? NULL : Text::truncate($about, self::ABOUT_LENGTH),
      'url' => $this->url($entity),
    ];
  }

}
