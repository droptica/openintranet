<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Menu;

use Drupal\Core\Menu\MenuLinkTreeElement;
use Drupal\Core\Menu\MenuLinkTreeInterface;
use Drupal\Core\Menu\MenuTreeParameters;
use Drupal\Core\Url;

/**
 * Flattens a menu to the links the current user may open.
 */
final class AccessibleMenuLinks implements AccessibleMenuLinksInterface {

  /**
   * Routes of menu items that are headings or carry a one-time token.
   */
  private const array SKIPPED_ROUTES = [
    '<nolink>',
    '<button>',
    '<none>',
    'user.logout',
    'user.logout.confirm',
  ];

  /**
   * Constructs the service.
   */
  public function __construct(
    private readonly MenuLinkTreeInterface $menuTree,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function links(string $menu_name): array {
    $tree = $this->menuTree->load($menu_name, (new MenuTreeParameters())->onlyEnabledLinks());
    $tree = $this->menuTree->transform($tree, [
      ['callable' => 'menu.default_tree_manipulators:checkAccess'],
      ['callable' => 'menu.default_tree_manipulators:generateIndexAndSort'],
    ]);

    return $this->flatten($tree, []);
  }

  /**
   * Walks one tree level.
   *
   * @param \Drupal\Core\Menu\MenuLinkTreeElement[] $tree
   *   The level.
   * @param string[] $trail
   *   Titles of the ancestors.
   *
   * @return list<array{title: string, trail: string, url: string}>
   *   The links under this level.
   */
  private function flatten(array $tree, array $trail): array {
    $links = [];

    foreach ($tree as $element) {
      assert($element instanceof MenuLinkTreeElement);

      if (TRUE !== $element->access?->isAllowed()) {
        continue;
      }

      $title = (string) $element->link->getTitle();
      $own_trail = [...$trail, $title];
      $url = $this->url($element->link->getUrlObject());

      if (NULL !== $url) {
        $links[] = [
          'title' => $title,
          'trail' => implode(' / ', $own_trail),
          'url' => $url,
        ];
      }

      if ([] !== $element->subtree) {
        $links = [...$links, ...$this->flatten($element->subtree, $own_trail)];
      }
    }

    return $links;
  }

  /**
   * Returns the link URL, or NULL for a heading.
   */
  private function url(Url $url): ?string {
    if (
      TRUE === $url->isRouted()
      && TRUE === in_array($url->getRouteName(), self::SKIPPED_ROUTES, TRUE)
    ) {
      return NULL;
    }

    try {
      return $url->toString();
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }
  }

}
