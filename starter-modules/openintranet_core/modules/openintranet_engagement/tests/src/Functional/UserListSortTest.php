<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_engagement\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests sorting of the engagement user list.
 */
#[Group('openintranet_engagement')]
#[RunTestsInSeparateProcesses]
final class UserListSortTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['openintranet_engagement'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $scores = [
      'low_scorer' => 5,
      'high_scorer' => 12,
    ];
    foreach ($scores as $name => $score) {
      $this->container->get('database')->insert('oi_engagement_score')
        ->fields([
          'user_id' => $this->drupalCreateUser([], $name)->id(),
          'total_score' => $score,
          'segment' => 'new',
        ])
        ->execute();
    }
    $this->drupalLogin($this->drupalCreateUser(['view engagement scores']));
  }

  /**
   * Tests the sort links of a segment's user list.
   */
  public function testSegmentSort(): void {
    $this->drupalGet('admin/openintranet/engagement/users', ['query' => ['segment' => 'new']]);
    $this->assertNamesInOrder('high_scorer', 'low_scorer');

    $this->clickLink('Total');
    $this->assertNamesInOrder('low_scorer', 'high_scorer');

    $this->drupalGet('admin/openintranet/engagement/users', [
      'query' => ['segment' => 'new', 'order' => 'User', 'sort' => 'name'],
    ]);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('high_scorer');

    $this->drupalGet('admin/openintranet/engagement/users', [
      'query' => ['segment' => 'new', 'page' => '-1'],
    ]);
    $this->assertNamesInOrder('high_scorer', 'low_scorer');
  }

  /**
   * Tests that the list of all users offers no sort links it cannot honor.
   */
  public function testNoSortLinksWithoutSegment(): void {
    $this->drupalGet('admin/openintranet/engagement/users');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->linkByHrefNotExists('order=');
  }

  /**
   * Tests choosing a segment from the list of all users.
   */
  public function testSegmentFilter(): void {
    $this->drupalGet('admin/openintranet/engagement/users');
    $this->clickLink('New');
    $this->assertNamesInOrder('high_scorer', 'low_scorer');
    $this->assertSession()->linkByHrefExists('order=');
  }

  /**
   * Tests paging through a segment with more users than fit on a page.
   */
  public function testSegmentPager(): void {
    $database = $this->container->get('database');
    for ($i = 0; $i < 50; $i++) {
      $database->insert('oi_engagement_score')
        ->fields([
          'user_id' => $this->drupalCreateUser()->id(),
          'total_score' => 20,
          'segment' => 'new',
        ])
        ->execute();
    }

    $this->drupalGet('admin/openintranet/engagement/users', ['query' => ['segment' => 'new']]);
    $this->assertSession()->pageTextNotContains('high_scorer');
    $this->clickLink('Next');
    $this->assertNamesInOrder('high_scorer', 'low_scorer');
    $this->assertSession()->linkByHrefExists('order=');
  }

  /**
   * Asserts the page is a 200 that lists the first name before the second.
   */
  private function assertNamesInOrder(string $first, string $second): void {
    $this->assertSession()->statusCodeEquals(200);
    $text = $this->getSession()->getPage()->getText();
    $this->assertStringContainsString($first, $text);
    $this->assertStringContainsString($second, $text);
    $this->assertLessThan(strpos($text, $second), strpos($text, $first));
  }

}
