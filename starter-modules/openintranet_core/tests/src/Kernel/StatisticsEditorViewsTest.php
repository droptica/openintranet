<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_core\Kernel;

use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\user\UserInterface;

/**
 * Tests that views by users who may edit a node are not counted.
 *
 * @group openintranet_core
 */
class StatisticsEditorViewsTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'text',
    'filter',
    'language',
    'openintranet_core',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'language']);
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();

    // User 1 bypasses all permission checks, so it cannot be a test user.
    $this->createUser();
  }

  /**
   * Creates a published node.
   */
  protected function createNode(string $type, ?UserInterface $author = NULL): NodeInterface {
    $node = Node::create([
      'type' => $type,
      'title' => 'Counted',
      'status' => NodeInterface::PUBLISHED,
      'uid' => $author ? $author->id() : 0,
    ]);
    $node->save();

    return $node;
  }

  /**
   * Builds a full-page render array the way the Statistics module leaves it.
   *
   * @return array
   *   The render array after the node view alter hook.
   */
  protected function alteredBuild(NodeInterface $node, UserInterface $viewer): array {
    $this->setCurrentUser($viewer);
    $build = [
      '#attached' => [
        'library' => ['node/drupal.node', 'statistics/drupal.statistics'],
        'drupalSettings' => [
          'statistics' => ['data' => ['nid' => $node->id()], 'url' => '/statistics.php'],
          'other' => TRUE,
        ],
      ],
    ];
    $display = EntityViewDisplay::collectRenderDisplay($node, 'full');
    openintranet_core_node_view_alter($build, $node, $display);

    return $build;
  }

  /**
   * Asserts that the view counter is attached to the build.
   */
  protected function assertCounted(array $build): void {
    $this->assertContains('statistics/drupal.statistics', $build['#attached']['library']);
    $this->assertArrayHasKey('statistics', $build['#attached']['drupalSettings']);
  }

  /**
   * Asserts that the view counter is removed and nothing else is.
   */
  protected function assertNotCounted(array $build): void {
    $this->assertSame(['node/drupal.node'], $build['#attached']['library']);
    $this->assertSame(['other' => TRUE], $build['#attached']['drupalSettings']);
  }

  /**
   * Tests a reader without edit access.
   */
  public function testReaderIsCounted(): void {
    $build = $this->alteredBuild($this->createNode('article'), $this->createUser(['access content']));

    $this->assertCounted($build);
    $this->assertContains('user.permissions', $build['#cache']['contexts']);
  }

  /**
   * Tests an editor of the node's content type.
   */
  public function testEditorIsNotCounted(): void {
    $editor = $this->createUser(['access content', 'edit any article content']);

    $this->assertNotCounted($this->alteredBuild($this->createNode('article'), $editor));
  }

  /**
   * Tests an editor of another content type.
   */
  public function testEditorOfAnotherTypeIsCounted(): void {
    $editor = $this->createUser(['access content', 'edit any page content']);

    $this->assertCounted($this->alteredBuild($this->createNode('article'), $editor));
  }

  /**
   * Tests an administrator.
   */
  public function testAdministratorIsNotCounted(): void {
    $admin = $this->createUser(['bypass node access']);

    $this->assertNotCounted($this->alteredBuild($this->createNode('article'), $admin));
  }

  /**
   * Tests an author who may edit only their own content.
   */
  public function testAuthorIsNotCountedOnOwnNode(): void {
    $author = $this->createUser(['access content', 'edit own article content']);

    $own = $this->alteredBuild($this->createNode('article', $author), $author);
    $this->assertNotCounted($own);
    $this->assertContains('user', $own['#cache']['contexts']);

    $this->assertCounted($this->alteredBuild($this->createNode('article'), $author));
  }

  /**
   * Tests a build the Statistics module did not touch.
   */
  public function testBuildWithoutCounterIsLeftAlone(): void {
    $node = $this->createNode('article');
    $this->setCurrentUser($this->createUser(['bypass node access']));
    $build = ['#attached' => ['library' => ['node/drupal.node']]];
    $before = $build;

    openintranet_core_node_view_alter($build, $node, EntityViewDisplay::collectRenderDisplay($node, 'full'));

    $this->assertSame($before, $build);
  }

}
