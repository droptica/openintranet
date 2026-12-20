<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\User;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\openintranet_ai_assistant\Retrieval\IndexSearchInterface;
use Drupal\openintranet_ai_assistant\Retrieval\MatchExcerptInterface;
use Drupal\openintranet_ai_assistant\Retrieval\Text;
use Drupal\user\UserInterface;

/**
 * The Open Intranet employee directory, searched through its Search API index.
 */
final class EmployeeDirectory implements EmployeeDirectoryInterface {

  /**
   * The Search API index of the employee directory.
   */
  private const string INDEX = 'db_index_users';

  /**
   * The field that leaves an account out of the directory.
   */
  private const string HIDDEN_FIELD = 'field_hide_in_directory';

  /**
   * Filter => [index field, vocabulary].
   */
  private const array TERM_FIELDS = [
    'department' => ['field_department', 'department'],
    'office' => ['field_office', 'office'],
  ];

  /**
   * Constructs the directory.
   */
  public function __construct(
    private readonly IndexSearchInterface $search,
    private readonly MatchExcerptInterface $matchExcerpt,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function filterTermIds(string $filter, string $name): array {
    $ids = $this->entityTypeManager->getStorage('taxonomy_term')->getQuery()
      ->accessCheck(TRUE)
      ->condition('vid', self::TERM_FIELDS[$filter][1])
      ->condition('name', $name, 'CONTAINS')
      ->execute();

    return array_map('intval', array_values($ids));
  }

  /**
   * {@inheritdoc}
   */
  public function find(string $query, array $filters, AccountInterface $account, int $range): array {
    $words = Text::words($query);
    $conditions = [[self::HIDDEN_FIELD, 1, '<>']];

    foreach ($filters as $filter => $term_ids) {
      $conditions[] = [self::TERM_FIELDS[$filter][0], $term_ids, 'IN'];
    }

    $people = [];

    foreach ($this->search->search(self::INDEX, $query, $account, $range, $conditions) as $user) {
      if (
        TRUE === $user instanceof UserInterface
        && FALSE === $this->isHidden($user)
        && (
          [] === $words
          || NULL !== $this->matchExcerpt->find($user, $words, $account)
        )
      ) {
        $people[] = $user;
      }
    }

    return $people;
  }

  /**
   * Whether the account is left out of the directory.
   */
  private function isHidden(UserInterface $user): bool {
    return FALSE === $user->isActive()
      || (
        TRUE === $user->hasField(self::HIDDEN_FIELD)
        && TRUE === (bool) $user->get(self::HIDDEN_FIELD)->value
      );
  }

}
