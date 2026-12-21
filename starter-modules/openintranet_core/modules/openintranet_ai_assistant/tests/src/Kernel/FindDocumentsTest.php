<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Kernel;

use Drupal\openintranet_documents\Entity\OiDocument;
use Drupal\openintranet_documents\Entity\OiFolder;
use Drupal\openintranet_documents\OiFolderInterface;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that find_documents returns only documents the user may open.
 */
#[Group('openintranet_ai_assistant')]
#[RunTestsInSeparateProcesses]
final class FindDocumentsTest extends AssistantKernelTestBase {

  /**
   * A user who may use the assistant and view documents.
   */
  private UserInterface $employee;

  /**
   * A user on the restricted document's access list.
   */
  private UserInterface $listedUser;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->employee = $this->createEmployee(['view oi_document', 'view oi_folder']);
    $this->listedUser = $this->createEmployee(['view oi_document', 'view oi_folder']);
    $policies = $this->createFolder('Policies', TRUE);
    $archive = $this->createFolder('Archive', FALSE);

    $this->createDocument('Holiday policy', 'Days off and bank holidays.', $policies);
    $this->createDocument('Holiday draft', 'Not ready.', $policies, FALSE);
    $this->createDocument('Holiday 2001', 'Old.', $archive);
    $board = $this->createDocument('Holiday board minutes', 'Board only.', $policies);
    $this->container->get('openintranet_access.access_manager')->addAccessUser($board, (int) $this->listedUser->id());
  }

  /**
   * Tests find_documents.
   */
  public function testFindDocuments(): void {
    $result = $this->runTool('openintranet_ai_assistant:find_documents', ['query' => 'holiday'], $this->employee);

    $this->assertStringContainsString('Holiday policy', $result);
    $this->assertStringContainsString('Policies', $result);
    $this->assertStringNotContainsString('Holiday draft', $result);
    $this->assertStringContainsString("title: 'Holiday 2001'\n  folder:\n    path: Archive\n", $result);
    $this->assertStringNotContainsString('Holiday board minutes', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_documents', ['query' => 'holiday'], $this->listedUser);
    $this->assertStringContainsString('Holiday board minutes', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_documents', ['query' => 'holiday'], $this->createEmployee());
    $this->assertSame('No document matches "holiday".', $result);

    $result = $this->runFailingTool('openintranet_ai_assistant:find_documents', ['query' => 'h'], $this->employee);
    $this->assertSame('Pass a word of 2 or more letters.', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_documents', ['query' => 'hol%'], $this->employee);
    $this->assertSame('No document matches "hol%".', $result);
  }

  /**
   * Tests acronyms and matches beyond the first page of the library.
   */
  public function testAcronymAndPaging(): void {
    $locked = $this->createFolder('Locked', TRUE);
    $this->container->get('openintranet_access.access_manager')->addAccessUser($locked, (int) $this->listedUser->id());

    for ($i = 1; $i <= 101; $i++) {
      $this->createDocument(sprintf('HR archive %03d', $i), 'Locked.', $locked);
    }

    $this->createDocument('HR welcome pack', 'For everyone.', NULL);

    $result = $this->runTool('openintranet_ai_assistant:find_documents', ['query' => 'HR'], $this->employee);
    $this->assertStringContainsString('HR welcome pack', $result);
    $this->assertStringNotContainsString('HR archive', $result);
  }

  /**
   * Tests that a document's folder decides whether it is shown.
   */
  public function testFolderAccess(): void {
    $this->createDocument('Holiday calendar export', 'Loose file.', NULL);
    $board = $this->createFolder('Board', TRUE);
    $this->container->get('openintranet_access.access_manager')->addAccessUser($board, (int) $this->listedUser->id());
    $this->createDocument('Holiday board plan', 'Board only.', $board);

    $result = $this->runTool('openintranet_ai_assistant:find_documents', ['query' => 'holiday'], $this->employee);
    $this->assertStringContainsString('Holiday calendar export', $result);
    $this->assertStringNotContainsString('Holiday board plan', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_documents', ['query' => 'holiday'], $this->listedUser);
    $this->assertStringContainsString('Holiday board plan', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_documents', ['query' => 'holiday'], $this->createEmployee(['view oi_document']));
    $this->assertStringContainsString('Holiday calendar export', $result);
    $this->assertStringContainsString("title: 'Holiday policy'\n  description:", $result, 'Without folder access the document is listed without its folder, as in the library search.');
  }

  /**
   * Tests the folder path and page; inactive folders count like active ones.
   */
  public function testFolderPath(): void {
    $company = $this->createFolder('Company', TRUE);
    $this->container->get('openintranet_access.access_manager')->addAccessUser($company, (int) $this->listedUser->id());
    $hr = $this->createFolder('HR', TRUE, $company);
    $forms = $this->createFolder('Forms', TRUE, $hr);
    $this->createDocument('Leave form', 'Request days off.', $forms);
    $old = $this->createFolder('Old', FALSE);
    $this->createDocument('Leave archive', 'Past years.', $this->createFolder('Leave', TRUE, $old));
    $this->createDocument('Leave notes', 'Inactive folder.', $old);
    $this->createDocument('Leave guide', 'No folder.', NULL);
    $url = '/documents/folder/' . $forms->id();

    $result = $this->runTool('openintranet_ai_assistant:find_documents', ['query' => 'leave'], $this->listedUser);
    $this->assertStringContainsString("path: 'Company / HR / Forms'", $result);
    $this->assertStringContainsString('url: ' . $url, $result);

    $result = $this->runTool('openintranet_ai_assistant:find_documents', ['query' => 'leave'], $this->employee);
    $this->assertStringNotContainsString('Leave form', $result, 'A restricted parent hides its subfolders.');
    $this->assertStringContainsString("title: 'Leave archive'\n  folder:\n    path: 'Old / Leave'\n", $result);
    $this->assertStringContainsString("title: 'Leave notes'\n  folder:\n    path: Old\n", $result);
    $this->assertStringContainsString("title: 'Leave guide'\n  description:", $result);
  }

  /**
   * Creates a folder.
   *
   * @param string $name
   *   The folder name.
   * @param bool $active
   *   Whether the folder is active.
   * @param \Drupal\openintranet_documents\OiFolderInterface|null $parent
   *   The parent folder, or NULL for a root folder.
   *
   * @return \Drupal\openintranet_documents\OiFolderInterface
   *   The saved folder.
   */
  private function createFolder(string $name, bool $active, ?OiFolderInterface $parent = NULL): OiFolderInterface {
    $folder = OiFolder::create(['name' => $name, 'status' => $active, 'parent' => $parent]);
    $folder->save();

    return $folder;
  }

  /**
   * Creates a document.
   *
   * @param string $title
   *   The document title.
   * @param string $description
   *   The document description.
   * @param \Drupal\openintranet_documents\OiFolderInterface|null $folder
   *   The folder holding the document, or NULL for none.
   * @param bool $published
   *   Whether the document is published.
   *
   * @return \Drupal\openintranet_documents\Entity\OiDocument
   *   The saved document.
   */
  private function createDocument(string $title, string $description, ?OiFolderInterface $folder, bool $published = TRUE): OiDocument {
    $document = OiDocument::create([
      'title' => $title,
      'description' => $description,
      'folder' => $folder,
      'status' => $published,
      'uid' => 1,
    ]);
    $document->save();

    return $document;
  }

}
