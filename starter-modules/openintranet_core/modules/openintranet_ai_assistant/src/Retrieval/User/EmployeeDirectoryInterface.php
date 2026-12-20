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
  public const array FILTERS = ['department', 'office'];

  /**
   * Returns the IDs of a filter's terms whose name contains the text.
   *
   * @param string $filter
   *   One of FILTERS.
   * @param string $name
   *   Part of a term name.
   *
   * @return int[]
   *   The term IDs; empty when none matches.
   */
  public function filterTermIds(string $filter, string $name): array;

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
