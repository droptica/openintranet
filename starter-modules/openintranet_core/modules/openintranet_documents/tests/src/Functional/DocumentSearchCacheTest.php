<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_documents\Functional;

use Drupal\openintranet_documents\Entity\OiDocument;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that document search results are not hidden by a cached empty page.
 */
#[Group('openintranet_documents')]
#[RunTestsInSeparateProcesses]
final class DocumentSearchCacheTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'dynamic_page_cache',
    'openintranet_documents',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The alpine_js schema is keyed alpinejs.settings, not alpine_js.settings.
   *
   * @var string[]
   */
  protected static $configSchemaCheckerExclusions = ['alpine_js.settings'];

  /**
   * Tests that a search shows results after the empty search page was seen.
   */
  public function testSearchAfterEmptySearchPage(): void {
    OiDocument::create([
      'title' => 'Alpha report',
      'source_type' => 'local_file',
      'status' => TRUE,
    ])->save();

    $this->drupalLogin($this->drupalCreateUser(['view oi_document']));
    $this->drupalGet('documents/search');
    $this->drupalGet('documents/search', ['query' => ['q' => '']]);
    $this->drupalGet('documents/search', ['query' => ['q' => 'Alpha']]);
    $this->assertSession()->pageTextContains('Alpha report');
  }

}
