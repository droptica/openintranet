<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury\Hook;

use Drupal\user\UserInterface;

/**
 * Builds a user's display name from the first and last name fields.
 */
trait UserNameTrait {

  /**
   * Returns the non-empty name parts (first name, last name) of an account.
   *
   * @return string[]
   *   The trimmed name parts.
   */
  protected function userNameParts(UserInterface $account): array {
    $parts = [];
    foreach (['field_first_name', 'field_last_name'] as $field_name) {
      $value = $account->hasField($field_name) ? trim((string) $account->get($field_name)->value) : '';
      if ($value !== '') {
        $parts[] = $value;
      }
    }
    return $parts;
  }

  /**
   * Returns "First Last", falling back to the account display name.
   */
  protected function userFullName(UserInterface $account): string {
    $parts = $this->userNameParts($account);
    return $parts ? implode(' ', $parts) : (string) $account->getDisplayName();
  }

}
