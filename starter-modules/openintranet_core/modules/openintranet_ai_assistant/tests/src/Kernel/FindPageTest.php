<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Kernel;

use Drupal\menu_link_content\Entity\MenuLinkContent;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that find_page offers only menu links the user may open.
 */
#[Group('openintranet_ai_assistant')]
#[RunTestsInSeparateProcesses]
final class FindPageTest extends AssistantKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->container->get('router.builder')->rebuild();
    $people = $this->createLink('People', 'internal:/user');
    $this->createLink('Holiday calendar', 'internal:/holidays', $people);
    $admin = $this->createLink('People settings', 'internal:/admin/people');
    $this->createLink('Settings for holidays', 'internal:/admin/people/permissions', $admin);
    $this->createLink('My account', 'internal:/my-account', NULL, 'account');
    $this->createLink('Edit profile', 'internal:/user/edit', NULL, 'navigation-user-links');
  }

  /**
   * Tests find_page.
   */
  public function testFindPage(): void {
    $employee = $this->createEmployee();
    $result = $this->runTool('openintranet_ai_assistant:find_page', ['query' => 'where is the holiday calendar?'], $employee);

    $this->assertStringContainsString('Holiday calendar', $result);
    $this->assertStringContainsString('People / Holiday calendar', $result);
    $this->assertStringNotContainsString('Settings for holidays', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_page', ['query' => 'settings'], $employee);
    $this->assertStringStartsWith('No menu page matches "settings"', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_page', ['query' => 'settings'], $this->createEmployee(['administer users']));
    $this->assertStringContainsString('People settings', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_page', ['query' => 'edit profile'], $employee);
    $this->assertStringContainsString('/user/edit', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_page', [], $employee);
    $this->assertStringContainsString('People', $result);
    $this->assertStringContainsString('My account', $result);
  }

  /**
   * Tests that listing the whole menu is capped.
   */
  public function testWholeMenuIsCapped(): void {
    for ($i = 1; $i <= 60; $i++) {
      $this->createLink('Page ' . $i, 'internal:/?page=' . $i);
    }

    $result = $this->runTool('openintranet_ai_assistant:find_page', [], $this->createEmployee());
    $this->assertStringStartsWith('Found 50.', $result);
  }

  /**
   * Tests that a link the user may open stays hidden under one they may not.
   */
  public function testChildOfInaccessibleParent(): void {
    $parent = $this->createLink('Admin tools', 'internal:/admin/people');
    $this->createLink('Team calendar', 'internal:/team-calendar', $parent);

    $result = $this->runTool('openintranet_ai_assistant:find_page', ['query' => 'team calendar'], $this->createEmployee());
    $this->assertStringContainsString('Holiday calendar', $result);
    $this->assertStringNotContainsString('Team calendar', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_page', ['query' => 'team calendar'], $this->createEmployee(['administer users']));
    $this->assertStringContainsString('Admin tools / Team calendar', $result);
  }

  /**
   * Creates a menu link.
   *
   * @param string $title
   *   The link title.
   * @param string $uri
   *   The link URI.
   * @param \Drupal\menu_link_content\Entity\MenuLinkContent|null $parent
   *   The parent link, or NULL for a top-level link.
   * @param string $menu_name
   *   The menu the link belongs to.
   *
   * @return \Drupal\menu_link_content\Entity\MenuLinkContent
   *   The saved menu link.
   */
  private function createLink(string $title, string $uri, ?MenuLinkContent $parent = NULL, string $menu_name = 'main'): MenuLinkContent {
    $link = MenuLinkContent::create([
      'title' => $title,
      'link' => ['uri' => $uri],
      'menu_name' => $menu_name,
      'parent' => NULL === $parent ? '' : $parent->getPluginId(),
    ]);
    $link->save();

    return $link;
  }

}
