<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Plugin\tool\Tool\Menu;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Plugin\tool\Tool\AssistantToolBase;
use Drupal\openintranet_ai_assistant\Retrieval\Menu\AccessibleMenuLinksInterface;
use Drupal\openintranet_ai_assistant\Retrieval\Menu\PageMatcherInterface;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Finds pages in the site and account menus the user can open.
 */
#[Tool(
  id: self::ID,
  label: new TranslatableMarkup('Find page'),
  description: new TranslatableMarkup('Finds pages in the main, account and user menus that the user may open. Use it when they ask where something is, for a link, or to open a screen. Pass their words. Returns title, url and where it sits in the menu. Never invent a url.'),
  operation: ToolOperation::Read,
  permission: Assistant::PERMISSION,
  input_definitions: [
    'query' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Query'),
      description: new TranslatableMarkup('Words from the user. Empty lists the menu.'),
      required: FALSE,
    ),
  ],
)]
final class FindPage extends AssistantToolBase {

  /**
   * The menus searched, in this order.
   */
  private const array MENUS = ['main', 'account', 'navigation-user-links'];

  /**
   * Most matches returned.
   */
  private const int MAX_MATCHES = 8;

  /**
   * Most links listed when no words are given.
   */
  private const int MAX_LINKS = 50;

  /**
   * The plugin ID of the tool.
   */
  private const string ID = 'openintranet_ai_assistant:find_page';

  /**
   * The accessible menu links.
   */
  protected AccessibleMenuLinksInterface $menuLinks;

  /**
   * The page matcher.
   */
  protected PageMatcherInterface $matcher;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->menuLinks = $container->get(AccessibleMenuLinksInterface::class);
    $instance->matcher = $container->get(PageMatcherInterface::class);

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $links = [];

    foreach (self::MENUS as $menu_name) {
      foreach ($this->menuLinks->links($menu_name) as $link) {
        $links[$link['url']] ??= $link;
      }
    }

    $links = array_values($links);
    $query = $this->text($values, 'query');

    $links = '' === $query
      ? array_slice($links, 0, self::MAX_LINKS)
      : $this->matcher->match($links, $query, self::MAX_MATCHES);

    return $this->output->rows($links, new TranslatableMarkup('No menu page matches "@query". Do not invent a url.', [
      '@query' => $query,
    ]));
  }

}
