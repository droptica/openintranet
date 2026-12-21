<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Menu;

/**
 * Flattens a menu to the links the current user may open.
 */
interface AccessibleMenuLinksInterface {

  /**
   * Returns the clickable links of a menu.
   *
   * Children of a link the user may not open are left out.
   *
   * @param string $menu_name
   *   The menu machine name.
   *
   * @return list<array{title: string, trail: string, url: string}>
   *   One row per link, in menu order.
   */
  public function links(string $menu_name): array;

}
