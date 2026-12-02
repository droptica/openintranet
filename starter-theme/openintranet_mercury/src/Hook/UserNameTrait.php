<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\user\UserInterface;

/**
 * Builds a user's display name from the first and last name fields.
 */
trait UserNameTrait {

  /**
   * Returns the non-empty name parts (first name, last name) of an account.
   *
   * Only parts the current user may view; the access cacheability is added
   * to $cacheability when given.
   *
   * @return string[]
   *   The trimmed name parts.
   */
  protected function userNameParts(UserInterface $account, ?CacheableMetadata $cacheability = NULL): array {
    $parts = [];
    foreach (['field_first_name', 'field_last_name'] as $field_name) {
      if (!$account->hasField($field_name)) {
        continue;
      }
      $access = $account->get($field_name)->access('view', NULL, TRUE);
      $cacheability?->addCacheableDependency($access);
      $value = $access->isAllowed() ? trim((string) $account->get($field_name)->value) : '';
      if ($value !== '') {
        $parts[] = $value;
      }
    }
    return $parts;
  }

  /**
   * Returns "First Last", falling back to the account display name.
   */
  protected function userFullName(UserInterface $account, ?CacheableMetadata $cacheability = NULL): string {
    $parts = $this->userNameParts($account, $cacheability);
    return $parts ? implode(' ', $parts) : (string) $account->getDisplayName();
  }

}
