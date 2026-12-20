<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Unit;

use Drupal\Component\Transliteration\PhpTransliteration;
use Drupal\openintranet_ai_assistant\Retrieval\Menu\PageMatcher;
use Drupal\openintranet_ai_assistant\Retrieval\WordForms;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the menu page matcher.
 */
#[CoversClass(PageMatcher::class)]
#[Group('openintranet_ai_assistant')]
final class PageMatcherTest extends UnitTestCase {

  /**
   * Menu links to match against.
   *
   * @var list<array{title: string, trail: string, url: string}>
   */
  private const array LINKS = [
    ['title' => 'Employee directory', 'trail' => 'People / Employee directory', 'url' => '/people'],
    ['title' => 'Holiday requests', 'trail' => 'Me / Holiday requests', 'url' => '/requests'],
    ['title' => 'Urlopy', 'trail' => 'Ja / Urlopy', 'url' => '/urlopy'],
    ['title' => 'Calendar', 'trail' => 'People / Calendar', 'url' => '/calendar/holidays'],
  ];

  /**
   * Tests the ranking.
   */
  public function testMatch(): void {
    $matcher = new PageMatcher(new WordForms(new PhpTransliteration()));

    $titles = static fn(array $links): array => array_column($links, 'title');

    $this->assertSame(['Holiday requests', 'Calendar'], $titles($matcher->match(self::LINKS, 'where do I file holiday requests?', 8)));
    $this->assertSame(['Employee directory', 'Calendar'], $titles($matcher->match(self::LINKS, 'people', 8)));
    $this->assertSame(['Employee directory'], $titles($matcher->match(self::LINKS, 'employees', 8)));
    $this->assertSame(['Urlopy'], $titles($matcher->match(self::LINKS, 'urlopów', 8)));
    $this->assertSame(['Holiday requests'], $titles($matcher->match(self::LINKS, 'holiday', 1)));
    $this->assertSame([], $matcher->match(self::LINKS, 'a b', 8));
  }

}
