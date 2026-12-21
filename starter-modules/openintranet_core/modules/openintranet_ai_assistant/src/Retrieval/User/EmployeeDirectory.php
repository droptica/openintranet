<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\User;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Retrieval\IndexSearchInterface;
use Drupal\openintranet_ai_assistant\Retrieval\MatchExcerptInterface;
use Drupal\openintranet_ai_assistant\Retrieval\Text;
use Drupal\taxonomy\TermInterface;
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
    self::DEPARTMENT_FILTER => [self::DEPARTMENT_FIELD, self::DEPARTMENT_VOCABULARY],
    self::OFFICE_FILTER => [self::OFFICE_FIELD, self::OFFICE_VOCABULARY],
  ];

  /**
   * The vocabulary of departments.
   */
  private const string DEPARTMENT_VOCABULARY = 'department';

  /**
   * The vocabulary of offices.
   */
  private const string OFFICE_VOCABULARY = 'office';

  /**
   * The entity type ID of taxonomy terms.
   */
  private const string TERM_ENTITY_TYPE = 'taxonomy_term';

  /**
   * The term property with its vocabulary.
   */
  private const string VOCABULARY_FIELD = 'vid';

  /**
   * The term property with its name.
   */
  private const string NAME_FIELD = 'name';

  /**
   * The query operator for a value that contains the text.
   */
  private const string CONTAINS = 'CONTAINS';

  /**
   * The query operator for a value that differs.
   */
  private const string NOT_EQUAL = '<>';

  /**
   * The query operator for a value that is one of several.
   */
  private const string IN = 'IN';

  /**
   * The start of the pattern that matches a whole word.
   */
  private const string WHOLE_WORD_START = '/(?<![\p{L}\p{N}])';

  /**
   * The end of the pattern that matches a whole word.
   */
  private const string WHOLE_WORD_END = '(?![\p{L}\p{N}])/iu';

  /**
   * Constructs the directory.
   *
   * @param \Drupal\openintranet_ai_assistant\Retrieval\IndexSearchInterface $search
   *   The index search.
   * @param \Drupal\openintranet_ai_assistant\Retrieval\MatchExcerptInterface $matchExcerpt
   *   The match excerpt finder.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    private readonly IndexSearchInterface $search,
    private readonly MatchExcerptInterface $matchExcerpt,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function filterTermIds(string $filter, string $name, AccountInterface $account): array {
    $storage = $this->entityTypeManager->getStorage(self::TERM_ENTITY_TYPE);
    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition(self::VOCABULARY_FIELD, self::TERM_FIELDS[$filter][1])
      ->condition(self::NAME_FIELD, $name, self::CONTAINS)
      ->execute();
    // The term query access check does not leave out unpublished terms.
    $terms = array_filter(
      $storage->loadMultiple($ids),
      static fn(TermInterface $term): bool => TRUE === $term->access(Assistant::VIEW_OPERATION, $account),
    );
    $whole_word = self::WHOLE_WORD_START . preg_quote($name, '/') . self::WHOLE_WORD_END;
    $whole_word_terms = array_filter(
      $terms,
      static fn(TermInterface $term): bool => 1 === preg_match($whole_word, (string) $term->label()),
    );

    return array_map('intval', array_keys([] === $whole_word_terms ? $terms : $whole_word_terms));
  }

  /**
   * {@inheritdoc}
   */
  public function find(string $query, array $filters, AccountInterface $account, int $range): array {
    $words = Text::words($query);
    $conditions = [[self::HIDDEN_FIELD, 1, self::NOT_EQUAL]];

    foreach ($filters as $filter => $term_ids) {
      $conditions[] = [self::TERM_FIELDS[$filter][0], $term_ids, self::IN];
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
   *
   * @param \Drupal\user\UserInterface $user
   *   The account.
   *
   * @return bool
   *   TRUE when the account is blocked or hides itself from the directory.
   */
  private function isHidden(UserInterface $user): bool {
    return FALSE === $user->isActive()
      || (
        TRUE === $user->hasField(self::HIDDEN_FIELD)
        && TRUE === (bool) $user->get(self::HIDDEN_FIELD)->value
      );
  }

}
