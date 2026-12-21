<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Kernel;

use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the content tools return only what the user may see.
 */
#[Group('openintranet_ai_assistant')]
#[RunTestsInSeparateProcesses]
final class ContentToolsTest extends AssistantKernelTestBase {

  /**
   * A user who may use the assistant.
   */
  private UserInterface $employee;

  /**
   * A user on the restricted page's access list.
   */
  private UserInterface $listedUser;

  /**
   * A published news item.
   */
  private NodeInterface $news;

  /**
   * An unpublished news item.
   */
  private NodeInterface $draft;

  /**
   * A page restricted to one user by the access list.
   */
  private NodeInterface $restricted;

  /**
   * A page whose only match is in a field employees may not view.
   */
  private NodeInterface $secret;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createContentIndex();
    $this->employee = $this->createEmployee();
    $this->listedUser = $this->createEmployee();

    $this->news = $this->createNode('article', 'Parking rules', 'Parking spaces are free on Fridays.');
    $this->draft = $this->createNode('article', 'Parking draft', 'Parking changes coming soon.', FALSE);
    $this->restricted = $this->createNode('page', 'Board parking', 'Parking for the board.');
    $this->container->get('openintranet_access.access_manager')->addAccessUser($this->restricted, (int) $this->listedUser->id());
    $this->restricted->save();
    $this->secret = $this->createNode('page', 'Office rules', 'Keep the kitchen tidy.', TRUE, 'Parking codes 1234');

    $this->indexAll();
  }

  /**
   * Tests search_content.
   */
  public function testSearchContent(): void {
    $result = $this->runTool('openintranet_ai_assistant:search_content', ['query' => 'parking'], $this->employee);

    $this->assertStringContainsString('Parking rules', $result);
    $this->assertStringNotContainsString('Parking draft', $result);
    $this->assertStringNotContainsString('Board parking', $result);
    $this->assertStringNotContainsString('Office rules', $result);
    $this->assertStringNotContainsString('1234', $result);

    $result = $this->runTool('openintranet_ai_assistant:search_content', ['query' => 'parking'], $this->listedUser);
    $this->assertStringContainsString('Board parking', $result);

    $result = $this->runTool('openintranet_ai_assistant:search_content', ['query' => 'parking'], $this->createEmployee(['view secret field']));
    $this->assertStringContainsString('Office rules', $result);

    $inputs = ['query' => 'parking', 'content_type' => 'page'];
    $result = $this->runTool('openintranet_ai_assistant:search_content', $inputs, $this->listedUser);
    $this->assertStringContainsString('Board parking', $result);
    $this->assertStringNotContainsString('Parking rules', $result);

    $inputs = ['query' => 'parking', 'content_type' => 'unknown'];
    $result = $this->runTool('openintranet_ai_assistant:search_content', $inputs, $this->listedUser);
    $this->assertStringContainsString('No content matches "parking"', $result);

    $result = $this->runFailingTool('openintranet_ai_assistant:search_content', ['query' => 'a 1'], $this->employee);
    $this->assertStringContainsString('Pass at least one keyword of 2 or more letters', $result);
  }

  /**
   * Tests that search_content checks access again on index rows gone stale.
   */
  public function testSearchContentStaleIndex(): void {
    $garage = $this->createNode('page', 'Parking garage', 'Levels and opening hours.');
    $this->createNode('page', 'Parking map', 'Where the spaces are.');
    $this->indexAll();

    $this->news->setUnpublished()->save();
    $this->container->get('openintranet_access.access_manager')->addAccessUser($garage, (int) $this->listedUser->id());
    $garage->save();

    $result = $this->runTool('openintranet_ai_assistant:search_content', ['query' => 'parking'], $this->employee);
    $this->assertStringContainsString('Parking map', $result);
    $this->assertStringNotContainsString('Parking rules', $result);
    $this->assertStringNotContainsString('Parking garage', $result);
  }

  /**
   * Tests load_content.
   */
  public function testLoadContent(): void {
    $result = $this->runTool('openintranet_ai_assistant:load_content', ['id' => (int) $this->news->id()], $this->employee);
    $this->assertStringContainsString('Parking spaces are free on Fridays.', $result);

    foreach ([$this->draft, $this->restricted] as $node) {
      $result = $this->runFailingTool('openintranet_ai_assistant:load_content', ['id' => (int) $node->id()], $this->employee);
      $this->assertSame('No content with id ' . $node->id() . ' is available to this user.', $result);
    }

    $result = $this->runFailingTool('openintranet_ai_assistant:load_content', ['id' => 999], $this->employee);
    $this->assertSame('No content with id 999 is available to this user.', $result);

    $result = $this->runTool('openintranet_ai_assistant:load_content', ['id' => (int) $this->restricted->id()], $this->listedUser);
    $this->assertStringContainsString('Parking for the board.', $result);

    $result = $this->runTool('openintranet_ai_assistant:load_content', ['id' => (int) $this->secret->id()], $this->employee);
    $this->assertStringContainsString('Keep the kitchen tidy.', $result);
    $this->assertStringNotContainsString('1234', $result);
  }

  /**
   * Tests list_news.
   */
  public function testListNews(): void {
    $board_news = $this->createNode('article', 'Board news', 'For the board.');
    $this->container->get('openintranet_access.access_manager')->addAccessUser($board_news, (int) $this->listedUser->id());
    $board_news->save();

    $result = $this->runTool('openintranet_ai_assistant:list_news', [], $this->employee);
    $this->assertStringContainsString('Parking rules', $result);
    $this->assertStringNotContainsString('Parking draft', $result);
    $this->assertStringNotContainsString('Board news', $result);

    $result = $this->runTool('openintranet_ai_assistant:list_news', [], $this->listedUser);
    $this->assertStringContainsString('Board news', $result);
  }

  /**
   * Tests the limit input shared by the tools.
   */
  public function testLimit(): void {
    for ($i = 1; $i <= 30; $i++) {
      $this->createNode('article', 'Update ' . $i, 'Weekly update.');
    }

    $cases = [
      [['limit' => 1], 'Found 1.'],
      [[], 'Found 10.'],
      [['limit' => 0], 'Found 10.'],
      [['limit' => 999], 'Found 25.'],
    ];

    foreach ($cases as [$inputs, $expected]) {
      $result = $this->runTool('openintranet_ai_assistant:list_news', $inputs, $this->employee);
      $this->assertStringStartsWith($expected, $result);
    }
  }

  /**
   * Tests list_events.
   */
  public function testListEvents(): void {
    $upcoming = $this->createNode('event', 'Summer party', 'Bring friends.');
    $upcoming->set('field_event_date', ['value' => '2099-06-01T16:00:00', 'end_value' => '2099-06-01T22:00:00'])->save();
    $past = $this->createNode('event', 'Old party', 'Gone.');
    $past->set('field_event_date', ['value' => '2001-06-01T16:00:00', 'end_value' => '2001-06-01T22:00:00'])->save();
    $private = $this->createNode('event', 'Board dinner', 'Board only.');
    $private->set('field_event_date', ['value' => '2099-07-01T18:00:00', 'end_value' => '2099-07-01T22:00:00'])->save();
    $this->container->get('openintranet_access.access_manager')->addAccessUser($private, (int) $this->listedUser->id());
    $private->save();

    $result = $this->runTool('openintranet_ai_assistant:list_events', [], $this->employee);
    $this->assertStringContainsString('Summer party', $result);
    $this->assertStringContainsString('2099-06-01', $result);
    $this->assertStringNotContainsString('Old party', $result);
    $this->assertStringNotContainsString('Board dinner', $result);

    $result = $this->runTool('openintranet_ai_assistant:list_events', ['from' => '2099-06-15', 'to' => '2099-12-31'], $this->listedUser);
    $this->assertStringContainsString('Board dinner', $result);
    $this->assertStringNotContainsString('Summer party', $result);

    $running = $this->createNode('event', 'Long exhibition', 'Open all year.');
    $running->set('field_event_date', ['value' => '2001-01-01T09:00:00', 'end_value' => '2099-12-31T17:00:00'])->save();
    $hidden = $this->createNode('event', 'Draft workshop', 'Not announced.', FALSE);
    $hidden->set('field_event_date', ['value' => '2099-06-02T10:00:00', 'end_value' => '2099-06-02T12:00:00'])->save();

    foreach (['next week', '2026-02-31'] as $from) {
      $result = $this->runFailingTool('openintranet_ai_assistant:list_events', ['from' => $from], $this->employee);
      $this->assertStringContainsString('Pass from as YYYY-MM-DD', $result);
    }

    $result = $this->runTool('openintranet_ai_assistant:list_events', [], $this->employee);
    $this->assertStringContainsString('Long exhibition', $result);
    $this->assertStringContainsString('Summer party', $result);
    $this->assertStringNotContainsString('Old party', $result);
    $this->assertStringNotContainsString('Draft workshop', $result);

    $result = $this->runTool('openintranet_ai_assistant:list_events', ['from' => '2099-12-31', 'to' => '2099-12-31'], $this->employee);
    $this->assertStringContainsString('Long exhibition', $result);
    $this->assertStringNotContainsString('Summer party', $result);

    $result = $this->runTool('openintranet_ai_assistant:list_events', ['from' => '2100-01-01'], $this->employee);
    $this->assertSame('There are no events in this period.', $result);
  }

  /**
   * Tests that the tools need the assistant permission.
   */
  public function testPermission(): void {
    $permissions = ['access content', 'access user profiles', 'view oi_document', 'view oi_folder'];
    $visitor = $this->createUser($permissions);
    $employee = $this->createEmployee($permissions);
    $inputs = [
      'openintranet_ai_assistant:search_content' => ['query' => 'parking'],
      'openintranet_ai_assistant:load_content' => ['id' => (int) $this->news->id()],
      'openintranet_ai_assistant:list_news' => [],
      'openintranet_ai_assistant:list_events' => [],
      'openintranet_ai_assistant:find_people' => ['query' => 'parking'],
      'openintranet_ai_assistant:find_documents' => ['query' => 'parking'],
      'openintranet_ai_assistant:find_page' => ['query' => 'parking'],
    ];
    $tools = array_filter(
      array_keys($this->container->get('plugin.manager.tool')->getDefinitions()),
      static fn(string $id): bool => str_starts_with($id, 'openintranet_ai_assistant:'),
    );

    $this->assertEqualsCanonicalizing(array_keys($inputs), array_values($tools));

    foreach ($inputs as $tool => $values) {
      $this->assertNull($this->runTool($tool, $values, $visitor), $tool);
      $this->assertNotNull($this->runTool($tool, $values, $employee), $tool);
    }
  }

  /**
   * Creates a node.
   *
   * @param string $type
   *   The content type ID.
   * @param string $title
   *   The node title.
   * @param string $body
   *   The body text.
   * @param bool $published
   *   Whether the node is published.
   * @param string|null $secret
   *   The secret field value, or NULL for none.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  private function createNode(string $type, string $title, string $body, bool $published = TRUE, ?string $secret = NULL): NodeInterface {
    $node = Node::create([
      'type' => $type,
      'title' => $title,
      'body' => ['value' => '<p>' . $body . '</p>', 'format' => 'plain_text'],
      'field_secret' => $secret,
      'status' => $published,
      'uid' => 1,
    ]);
    $node->save();

    return $node;
  }

}
