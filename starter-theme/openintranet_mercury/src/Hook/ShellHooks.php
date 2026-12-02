<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury\Hook;

use Drupal\block\BlockInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Page shell hook implementations: header, navigation, footer.
 */
final class ShellHooks {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_theme_suggestions_HOOK_alter() for block.
   *
   * The account menu is placed twice: as a dropdown in the top bar and as a
   * user card in the mobile navigation panel. The region suggestion
   * (block--system-menu-block--account--REGION) lets each placement have its
   * own template without depending on block IDs.
   */
  #[Hook('theme_suggestions_block_alter')]
  public function blockSuggestions(array &$suggestions, array $variables): void {
    if (($variables['elements']['#plugin_id'] ?? NULL) !== 'system_menu_block:account' || empty($variables['elements']['#id'])) {
      return;
    }
    $block = $this->entityTypeManager->getStorage('block')->load($variables['elements']['#id']);
    if ($block instanceof BlockInterface) {
      $suggestions[] = 'block__system_menu_block__account__' . $block->getRegion();
    }
  }

}
