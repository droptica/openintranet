<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_access\Kernel;

use Drupal\Core\Entity\EntityInterface;
use Drupal\openintranet_documents\Controller\DocumentBrowserController;
use Drupal\openintranet_documents\Controller\FolderController;
use Drupal\openintranet_documents\Controller\SearchController;
use Drupal\openintranet_documents\OiDocumentInterface;
use Drupal\openintranet_documents\OiFolderInterface;
use Drupal\openintranet_documents\Plugin\EntityReferenceSelection\ViewableEntitySelection;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests that restricted documents and folders stay out of lists and search.
 */
#[Group('openintranet_access')]
#[RunTestsInSeparateProcesses]
class OiDocumentListAccessTest extends OiAccessKernelTestBase {

  private const array PERMISSIONS = ['view oi_document', 'view oi_folder'];

  private const string SEARCH = 'Item';

  private const array EDITOR_PERMISSIONS = [
    'access user profiles',
    'administer oi_document',
    'administer oi_folder',
    'create oi_document',
    'create oi_folder',
  ];

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'openintranet_access',
    'node',
    'file',
    'views',
    'alpine_js',
    'openintranet_documents',
  ];

  /**
   * A user outside the group.
   */
  private UserInterface $outsider;

  /**
   * A member of the group.
   */
  private UserInterface $member;

  /**
   * A documents editor outside the group.
   */
  private UserInterface $editor;

  /**
   * Folders keyed by name.
   *
   * @var array<string, \Drupal\openintranet_documents\OiFolderInterface>
   */
  private array $folders = [];

  /**
   * Documents keyed by name.
   *
   * @var array<string, \Drupal\openintranet_documents\OiDocumentInterface>
   */
  private array $documents = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    $this->installEntitySchema('oi_folder');
    $this->installEntitySchema('oi_document');
    $this->installConfig(['system', 'openintranet_documents']);

    $group = $this->createOiGroup(['name' => 'Board']);
    $this->outsider = $this->createUser(self::PERMISSIONS);
    $this->member = $this->createUserWithGroups(self::PERMISSIONS, [$group]);
    $this->editor = $this->createUser(array_merge(self::PERMISSIONS, self::EDITOR_PERMISSIONS));

    $restricted = $this->createFolder('Item folder restricted');
    $sub = $this->createFolder('Item folder sub', $restricted);
    $deep = $this->createFolder('Item folder deep', $sub);
    $open = $this->createFolder('Item folder open');
    $this->folders = ['restricted' => $restricted, 'sub' => $sub, 'deep' => $deep, 'open' => $open];

    $this->documents = [
      'in_restricted' => $this->createDocument('Item doc in restricted', $restricted),
      'in_sub' => $this->createDocument('Item doc in sub', $sub),
      'in_deep' => $this->createDocument('Item doc in deep', $deep),
      'restricted_in_open' => $this->createDocument('Item doc hidden in open', $open),
      'open' => $this->createDocument('Item doc open', $open),
      'restricted_root' => $this->createDocument('Item doc restricted root'),
      'public_root' => $this->createDocument('Item doc public root'),
    ];

    $this->accessManager->setAccessGroups($restricted, [$group]);
    $this->accessManager->setAccessGroups($this->documents['restricted_in_open'], [$group]);
    $this->accessManager->setAccessGroups($this->documents['restricted_root'], [$group]);
  }

  /**
   * Everything below a restricted folder is denied to users outside the group.
   */
  public function testNestedItemsInheritRestriction(): void {
    foreach (['sub', 'deep'] as $name) {
      $this->assertFalse($this->folders[$name]->access('view', $this->outsider), "Folder $name is denied to the outsider.");
      $this->assertTrue($this->folders[$name]->access('view', $this->member), "Folder $name is allowed to the member.");
    }
    foreach (['in_sub', 'in_deep'] as $name) {
      $this->assertFalse($this->documents[$name]->access('view', $this->outsider), "Document $name is denied to the outsider.");
      $this->assertTrue($this->documents[$name]->access('view', $this->member), "Document $name is allowed to the member.");
    }
  }

  /**
   * Browser, folder page and search show the outsider no restricted item.
   */
  public function testOutsiderListsHideRestrictedItems(): void {
    $this->setCurrentUser($this->outsider);

    $root = $this->browserController()->browse();
    $this->assertSame(['Item folder open'], $this->labels($root['#folders']));
    $this->assertSame(['Item doc public root'], $this->labels($root['#documents']));
    $this->assertSame(['folders' => 0, 'documents' => 1], $root['#folder_stats'][$this->folders['open']->id()]);

    $open = $this->folderController()->view($this->folders['open']);
    $this->assertSame(['Item doc open'], $this->labels($open['#documents']));

    $search = $this->searchPage();
    $this->assertSame(['Item doc open', 'Item doc public root', 'Item folder open'], $this->labels(array_column($search['#results'], 'entity')));
    $this->assertSame(1, $search['#folder_count']);
    $this->assertSame(2, $search['#document_count']);
    $this->assertSame(3, $search['#total']);
  }

  /**
   * Group members still see every item.
   */
  public function testMemberListsShowEverything(): void {
    $this->setCurrentUser($this->member);

    $root = $this->browserController()->browse();
    $this->assertSame(['Item folder open', 'Item folder restricted'], $this->labels($root['#folders']));
    $this->assertSame(['Item doc public root', 'Item doc restricted root'], $this->labels($root['#documents']));
    $this->assertSame(['folders' => 0, 'documents' => 2], $root['#folder_stats'][$this->folders['open']->id()]);
    $this->assertSame(['folders' => 1, 'documents' => 1], $root['#folder_stats'][$this->folders['restricted']->id()]);

    $sub = $this->folderController()->view($this->folders['sub']);
    $this->assertSame(['Item folder deep'], $this->labels($sub['#folders']));
    $this->assertSame(['Item doc in sub'], $this->labels($sub['#documents']));

    $search = $this->searchPage();
    $this->assertCount(11, $search['#results']);
    $this->assertSame(4, $search['#folder_count']);
    $this->assertSame(7, $search['#document_count']);
  }

  /**
   * Filtered list pages carry the 'user' cache context.
   */
  public function testListPagesVaryByUser(): void {
    $this->setCurrentUser($this->member);

    $pages = [
      'browser' => $this->browserController()->browse(),
      'folder' => $this->folderController()->view($this->folders['open']),
      'search' => $this->searchPage(),
    ];
    foreach ($pages as $name => $page) {
      $this->assertContains('user', $page['#cache']['contexts'] ?? [], "The $name page varies by user.");
    }

    $this->setCurrentUser($this->editor);
    foreach (['oi_document', 'oi_folder'] as $entityTypeId) {
      $build = $this->entityTypeManager()->getListBuilder($entityTypeId)->render();
      $this->container->get('renderer')->renderInIsolation($build);
      $this->assertContains('user', $build['#cache']['contexts'], "The $entityTypeId admin list varies by user.");
    }
  }

  /**
   * Tests the autocomplete selection.
   */
  public function testAutocompleteHidesRestrictedItems(): void {
    $this->setCurrentUser($this->editor);
    $selection = $this->container->get('plugin.manager.entity_reference_selection');

    $documents = $selection->getInstance(['target_type' => 'oi_document']);
    $this->assertInstanceOf(ViewableEntitySelection::class, $documents);
    $this->assertSame(['Item doc open', 'Item doc public root'], $this->optionLabels($documents->getReferenceableEntities(self::SEARCH)));
    $this->assertSame([], $documents->validateReferenceableEntities([$this->documents['restricted_root']->id()]));
    $this->assertCount(1, $documents->validateReferenceableEntities([$this->documents['open']->id()]));

    $folders = $selection->getInstance(['target_type' => 'oi_folder']);
    $this->assertInstanceOf(ViewableEntitySelection::class, $folders);
    $this->assertSame(['Item folder open'], $this->optionLabels($folders->getReferenceableEntities(self::SEARCH)));
    $this->assertSame([], $folders->validateReferenceableEntities([$this->folders['restricted']->id()]));
    $this->assertCount(1, $folders->validateReferenceableEntities([$this->folders['open']->id()]));
  }

  /**
   * Tests the admin lists.
   */
  public function testAdminListsHideRestrictedItems(): void {
    $this->setCurrentUser($this->editor);

    $lists = [
      'oi_document' => ['Item doc open', 'Item doc public root'],
      'oi_folder' => ['Item folder open'],
    ];
    foreach ($lists as $entityTypeId => $labels) {
      $this->assertSame($labels, $this->labels($this->entityTypeManager()->getListBuilder($entityTypeId)->load()));
      $this->assertSame(count($labels), $this->container->get('pager.manager')->getPager()->getTotalItems(), "The $entityTypeId pager counts viewable items only.");
    }
  }

  /**
   * Tests the folder document limit.
   */
  public function testFolderDocumentsLimitAfterFiltering(): void {
    $this->setCurrentUser($this->outsider);

    $documents = $this->container->get('openintranet_documents.document_manager')->getByFolder($this->folders['open'], 1);
    $this->assertSame(['Item doc open'], $this->labels($documents));
  }

  /**
   * Tests the add-in-folder routes.
   */
  public function testAddInFolderRoutesRequireFolderAccess(): void {
    $accessManager = $this->container->get('access_manager');
    $routes = [
      'entity.oi_folder.add_form_in_folder' => 'parent',
      'entity.oi_folder.add_modal_in_folder' => 'parent',
      'entity.oi_document.add_form_in_folder' => 'folder',
      'entity.oi_document.add_modal_in_folder' => 'folder',
    ];
    foreach ($routes as $route => $parameter) {
      $this->assertFalse($accessManager->checkNamedRoute($route, [$parameter => $this->folders['restricted']->id()], $this->editor), "$route denies the restricted folder.");
      $this->assertTrue($accessManager->checkNamedRoute($route, [$parameter => $this->folders['open']->id()], $this->editor), "$route allows the open folder.");
    }
  }

  /**
   * Creates a published folder.
   */
  private function createFolder(string $name, ?OiFolderInterface $parent = NULL): OiFolderInterface {
    $folder = $this->entityTypeManager()->getStorage('oi_folder')->create([
      'name' => $name,
      'parent' => $parent?->id(),
      'status' => 1,
    ]);
    $folder->save();

    return $folder;
  }

  /**
   * Creates a published document.
   */
  private function createDocument(string $title, ?OiFolderInterface $folder = NULL): OiDocumentInterface {
    $document = $this->entityTypeManager()->getStorage('oi_document')->create([
      'title' => $title,
      'folder' => $folder?->id(),
      'source_type' => 'local_file',
      'status' => 1,
    ]);
    $document->save();

    return $document;
  }

  /**
   * Returns the sorted labels of entities.
   *
   * @param array<\Drupal\Core\Entity\EntityInterface> $entities
   *   The entities.
   *
   * @return list<string>
   *   The labels.
   */
  private function labels(array $entities): array {
    $labels = array_map(fn(EntityInterface $entity): string => (string) $entity->label(), array_values($entities));
    sort($labels);

    return $labels;
  }

  /**
   * Returns the sorted labels.
   *
   * @param array<string, array<int|string, string>> $options
   *   The selection options.
   *
   * @return list<string>
   *   The labels.
   */
  private function optionLabels(array $options): array {
    $labels = array_merge(...array_values(array_map('array_values', $options)));
    sort($labels);

    return $labels;
  }

  /**
   * Returns the document browser controller.
   */
  private function browserController(): DocumentBrowserController {
    return $this->container->get('class_resolver')->getInstanceFromDefinition(DocumentBrowserController::class);
  }

  /**
   * Returns the folder controller.
   */
  private function folderController(): FolderController {
    return $this->container->get('class_resolver')->getInstanceFromDefinition(FolderController::class);
  }

  /**
   * Returns the search page for the fixture search term.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  private function searchPage(): array {
    $request = Request::create('/documents/search', 'GET', ['q' => self::SEARCH]);

    return $this->container->get('class_resolver')->getInstanceFromDefinition(SearchController::class)->search($request);
  }

}
