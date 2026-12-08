<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_access\Kernel;

use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests node grants for published and unpublished translations.
 */
#[Group('openintranet_access')]
#[RunTestsInSeparateProcesses]
class OiNodeGrantsTest extends OiAccessKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'language',
  ];

  /**
   * The author of the test nodes.
   */
  protected UserInterface $author;

  /**
   * A user with no permission beyond viewing published content.
   */
  protected UserInterface $employee;

  /**
   * A user who can edit any node of the "page" type.
   */
  protected UserInterface $pageEditor;

  /**
   * A user who can edit any node of the "article" type only.
   */
  protected UserInterface $articleEditor;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('de')->save();

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();

    $this->author = $this->createUser(['access content', 'view own unpublished content']);
    $this->employee = $this->createUser(['access content']);
    $this->pageEditor = $this->createUser(['access content', 'edit any page content']);
    $this->articleEditor = $this->createUser(['access content', 'edit any article content']);
  }

  /**
   * Creates a "page" node owned by the test author.
   *
   * @param bool $published
   *   Whether the source translation is published.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  protected function createPage(bool $published): NodeInterface {
    $node = Node::create([
      'type' => 'page',
      'title' => 'Test page',
      'langcode' => 'en',
      'status' => $published,
      'uid' => $this->author->id(),
    ]);
    $node->save();

    return $node;
  }

  /**
   * Adds a German translation to a node.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node to translate.
   * @param bool $published
   *   Whether the translation is published.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  protected function addGermanTranslation(NodeInterface $node, bool $published): NodeInterface {
    $node->addTranslation('de', [
      'title' => 'Testseite',
      'status' => $published,
      'uid' => $this->author->id(),
    ]);
    $node->save();

    return $node;
  }

  /**
   * Checks view access to one translation of a node.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   * @param \Drupal\user\UserInterface $account
   *   The account to check.
   * @param string $langcode
   *   (optional) The translation to check. Defaults to English.
   *
   * @return bool
   *   TRUE if the account can view the translation.
   */
  protected function canView(NodeInterface $node, UserInterface $account, string $langcode = 'en'): bool {
    $this->entityTypeManager()->getAccessControlHandler('node')->resetCache();

    return $node->getTranslation($langcode)->access('view', $account);
  }

  /**
   * Returns the realms written to node_access for one translation.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   * @param string $langcode
   *   The translation language.
   *
   * @return int[]
   *   The grant_view values, keyed by realm.
   */
  protected function viewGrantsByRealm(NodeInterface $node, string $langcode): array {
    return $this->container->get('database')->select('node_access', 'na')
      ->fields('na', ['realm', 'grant_view'])
      ->condition('nid', $node->id())
      ->condition('langcode', $langcode)
      ->execute()
      ->fetchAllKeyed();
  }

  /**
   * Tests that a published node without restrictions stays public.
   */
  public function testPublishedNodeIsPublic(): void {
    $node = $this->createPage(TRUE);

    $this->assertEquals(['oi_access_public' => 1], $this->viewGrantsByRealm($node, 'en'));
    $this->assertTrue($this->canView($node, $this->employee));
    $this->assertTrue($this->canView($node, $this->articleEditor));
  }

  /**
   * Tests who can view an unpublished node.
   */
  public function testUnpublishedNode(): void {
    $node = $this->createPage(FALSE);

    $this->assertEquals(['oi_access_editor_page' => 1], $this->viewGrantsByRealm($node, 'en'));
    $this->assertFalse($this->canView($node, $this->employee), 'An employee cannot view an unpublished node.');
    $this->assertFalse($this->canView($node, $this->articleEditor), 'An editor of another content type cannot view it.');
    $this->assertTrue($this->canView($node, $this->author), 'The author can view their own unpublished node.');
    $this->assertTrue($this->canView($node, $this->pageEditor), 'An editor of the content type can view it.');
  }

  /**
   * Tests that publishing and unpublishing refreshes the grants.
   */
  public function testStatusChangeRefreshesGrants(): void {
    $node = $this->createPage(FALSE);
    $this->assertFalse($this->canView($node, $this->employee));

    $node->setPublished()->save();
    $this->assertTrue($this->canView($node, $this->employee));

    $node->setUnpublished()->save();
    $this->assertFalse($this->canView($node, $this->employee));
  }

  /**
   * Tests an unpublished translation of a published node.
   */
  public function testUnpublishedTranslation(): void {
    $node = $this->addGermanTranslation($this->createPage(TRUE), FALSE);

    $this->assertEquals(['oi_access_public' => 1], $this->viewGrantsByRealm($node, 'en'));
    $this->assertEquals(['oi_access_editor_page' => 1], $this->viewGrantsByRealm($node, 'de'));

    $this->assertTrue($this->canView($node, $this->employee, 'en'));
    $this->assertFalse($this->canView($node, $this->employee, 'de'), 'An employee cannot view the unpublished translation.');
    $this->assertTrue($this->canView($node, $this->pageEditor, 'de'));
    $this->assertTrue($this->canView($node, $this->author, 'de'));
  }

  /**
   * Tests a published translation of an unpublished node.
   */
  public function testPublishedTranslationOfUnpublishedNode(): void {
    $node = $this->addGermanTranslation($this->createPage(FALSE), TRUE);

    $this->assertFalse($this->canView($node, $this->employee, 'en'));
    $this->assertTrue($this->canView($node, $this->employee, 'de'), 'An employee can view the published translation.');
  }

  /**
   * Returns the view grants the module gives an account.
   *
   * @param \Drupal\user\UserInterface $account
   *   The account.
   *
   * @return array
   *   Grant IDs keyed by realm.
   */
  protected function viewGrants(UserInterface $account): array {
    return $this->container->get('module_handler')->invokeAll('node_grants', [$account, 'view']);
  }

  /**
   * Tests that the user realm is granted only to directly listed users.
   */
  public function testUserRealmOnlyForListedUsers(): void {
    $this->assertArrayNotHasKey('oi_access_user', $this->viewGrants($this->employee));
    $this->assertSame(
      $this->viewGrants($this->employee),
      $this->viewGrants($this->createUser(['access content'])),
      'Two users with the same permissions and no direct access hold the same grants.'
    );

    $node = $this->createPage(TRUE);
    $this->accessManager->addAccessUser($node, (int) $this->employee->id());
    $node->save();

    $this->assertSame([(int) $this->employee->id()], $this->viewGrants($this->employee)['oi_access_user']);
    $this->assertTrue($this->canView($node, $this->employee));
    $this->assertFalse($this->canView($node, $this->articleEditor));
  }

  /**
   * Tests that deleting a node drops its access list.
   */
  public function testDeletedNodeLeavesNoUserGrant(): void {
    $node = $this->createPage(TRUE);
    $this->accessManager->addAccessUser($node, (int) $this->employee->id());
    $node->save();
    $this->assertArrayHasKey('oi_access_user', $this->viewGrants($this->employee));

    $node->delete();

    $this->assertArrayNotHasKey('oi_access_user', $this->viewGrants($this->employee));
  }

  /**
   * Tests that the access list of a node does not reveal its drafts.
   */
  public function testRestrictedNode(): void {
    $group = $this->createOiGroup(['name' => 'Test group']);
    $member = $this->createUserWithGroups(['access content'], [$group]);
    $direct = $this->createUser(['access content']);

    $node = $this->createPage(TRUE);
    $this->accessManager->setAccessGroups($node, [$group]);
    $this->accessManager->addAccessUser($node, (int) $direct->id());
    // Keeps the test independent of the owner-always-has-access setting.
    $this->accessManager->addAccessUser($node, (int) $this->author->id());
    $node->save();

    $this->assertTrue($this->canView($node, $member));
    $this->assertTrue($this->canView($node, $direct));
    $this->assertFalse($this->canView($node, $this->employee), 'A restricted node is hidden from users outside the access list.');

    $node->setUnpublished()->save();

    $grants = $this->viewGrantsByRealm($node, 'en');
    $this->assertArrayNotHasKey('oi_access_group', $grants);
    $this->assertArrayNotHasKey('oi_access_user', $grants);
    $this->assertArrayNotHasKey('oi_access_editor_page', $grants);

    $this->assertFalse($this->canView($node, $member), 'A group member cannot view the unpublished node.');
    $this->assertFalse($this->canView($node, $direct), 'A directly listed user cannot view the unpublished node.');
    $this->assertFalse($this->canView($node, $this->employee));
    $this->assertTrue($this->canView($node, $this->author), 'An author on the access list can still view their own unpublished node.');
  }

}
