<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_access\Kernel;

use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests which operations the access list of a node grants.
 */
#[Group('openintranet_access')]
#[RunTestsInSeparateProcesses]
class OiAccessListOperationsTest extends OiAccessKernelTestBase {

  /**
   * A group member with no permission beyond viewing content.
   */
  protected UserInterface $member;

  /**
   * A user listed by name, with no permission beyond viewing content.
   */
  protected UserInterface $listedUser;

  /**
   * A group member who may edit and delete any page.
   */
  protected UserInterface $memberEditor;

  /**
   * A user outside the access list who may edit and delete any page.
   */
  protected UserInterface $outsideEditor;

  /**
   * The restricted node.
   */
  protected NodeInterface $node;

  /**
   * The first revision of the restricted node.
   */
  protected NodeInterface $oldRevision;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();

    $editor_permissions = [
      'access content',
      'edit any page content',
      'delete any page content',
      'revert page revisions',
    ];
    $group = $this->createOiGroup(['name' => 'Test group']);
    $this->member = $this->createUserWithGroups(['access content'], [$group]);
    $this->listedUser = $this->createUser(['access content']);
    $this->memberEditor = $this->createUserWithGroups($editor_permissions, [$group]);
    $this->outsideEditor = $this->createUser($editor_permissions);

    $this->node = Node::create([
      'type' => 'page',
      'title' => 'Restricted page',
      'status' => TRUE,
      'uid' => $this->createUser()->id(),
    ]);
    $this->node->save();
    $this->accessManager->setAccessGroups($this->node, [$group]);
    $this->accessManager->addAccessUser($this->node, (int) $this->listedUser->id());
    $this->node->save();

    $first_revision_id = $this->node->getRevisionId();
    $this->node->setNewRevision();
    $this->node->save();
    $this->oldRevision = $this->entityTypeManager()->getStorage('node')->loadRevision($first_revision_id);
  }

  /**
   * Checks access to an operation on the restricted node.
   *
   * @param string $operation
   *   The operation.
   * @param \Drupal\user\UserInterface $account
   *   The account to check.
   * @param \Drupal\node\NodeInterface|null $node
   *   (optional) The node or revision to check. Defaults to the current
   *   revision of the restricted node.
   *
   * @return bool
   *   TRUE if the account may perform the operation.
   */
  protected function can(string $operation, UserInterface $account, ?NodeInterface $node = NULL): bool {
    $this->entityTypeManager()->getAccessControlHandler('node')->resetCache();

    return ($node ?? $this->node)->access($operation, $account);
  }

  /**
   * Tests that the access list lets users view the node and nothing more.
   */
  public function testAccessListGrantsViewOnly(): void {
    foreach ([$this->member, $this->listedUser] as $account) {
      $this->assertTrue($this->can('view', $account));
      $this->assertFalse($this->can('update', $account));
      $this->assertFalse($this->can('delete', $account));
      $this->assertFalse($this->can('revert revision', $account, $this->oldRevision));
    }
  }

  /**
   * Tests that editors on the access list keep their permissions.
   */
  public function testEditorOnAccessList(): void {
    $this->assertTrue($this->can('update', $this->memberEditor));
    $this->assertTrue($this->can('delete', $this->memberEditor));
    $this->assertTrue($this->can('revert revision', $this->memberEditor, $this->oldRevision));
  }

  /**
   * Tests that editors outside the access list are kept out.
   */
  public function testEditorOutsideAccessList(): void {
    $this->assertFalse($this->can('view', $this->outsideEditor));
    $this->assertFalse($this->can('update', $this->outsideEditor));
    $this->assertFalse($this->can('delete', $this->outsideEditor));
  }

}
