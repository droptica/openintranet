<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\User;

use Drupal\Core\Session\AccountInterface;

/**
 * The employee directory: who is listed and how people are found.
 */
interface EmployeeDirectoryInterface {

  /**
   * Filters people can be narrowed by.
   */
  public const array FILTERS = [self::DEPARTMENT_FILTER, self::OFFICE_FILTER];

  /**
   * The filter by department.
   */
  public const string DEPARTMENT_FILTER = 'department';

  /**
   * The filter by office.
   */
  public const string OFFICE_FILTER = 'office';

  /**
   * The user field with the department.
   */
  public const string DEPARTMENT_FIELD = 'field_department';

  /**
   * The user field with the office.
   */
  public const string OFFICE_FIELD = 'field_office';

  /**
   * Returns the IDs of a filter's terms whose name contains the text.
   *
   * Terms that have the text as a whole word win: "IT" finds "IT & Support",
   * not "Quality". Without such a term, any term containing it is returned.
   *
   * @param string $filter
   *   One of FILTERS.
   * @param string $name
   *   Part of a term name.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account that must be able to view the terms.
   *
   * @return int[]
   *   The term IDs; empty when none matches.
   */
  public function filterTermIds(string $filter, string $name, AccountInterface $account): array;

  /**
   * Returns people listed in the directory who match, best first.
   *
   * Blocked and directory-hidden accounts are left out; with query words, so is
   * anyone whose viewable fields hold none.
   *
   * @param string $query
   *   Free text; may be empty when filters are given.
   * @param array<string, int[]> $filters
   *   Term IDs keyed by filter.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account the search runs for.
   * @param int $range
   *   How many index rows to read.
   *
   * @return \Drupal\user\UserInterface[]
   *   The people.
   */
  public function find(string $query, array $filters, AccountInterface $account, int $range): array;

}
