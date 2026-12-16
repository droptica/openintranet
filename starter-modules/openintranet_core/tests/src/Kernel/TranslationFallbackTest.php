<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_core\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that embedded nodes fall back from unpublished translations.
 */
#[Group('openintranet_core')]
#[RunTestsInSeparateProcesses]
class TranslationFallbackTest extends KernelTestBase {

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
    ConfigurableLanguage::createFromLangcode('de')->save();
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();

    // User 1 bypasses all permission checks, so it cannot be the test user.
    $this->createUser();
    $this->setCurrentUser($this->createUser(['bypass node access']));
  }

  /**
   * Creates an English node with a German translation.
   *
   * @param bool $english_published
   *   Whether the English original is published.
   * @param bool $german_published
   *   Whether the German translation is published.
   *
   * @return \Drupal\node\NodeInterface
   *   The node in its original language.
   */
  protected function createTranslatedNode(bool $english_published, bool $german_published): NodeInterface {
    $node = Node::create([
      'type' => 'article',
      'title' => 'English',
      'langcode' => 'en',
      'status' => $english_published,
    ]);
    $node->addTranslation('de', ['title' => 'Deutsch', 'status' => $german_published]);
    $node->save();

    return $node;
  }

  /**
   * Returns the language picked for a node when German is requested.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   *
   * @return string
   *   The langcode of the chosen translation.
   */
  protected function germanFallback(NodeInterface $node): string {
    return $this->container->get('entity.repository')
      ->getTranslationFromContext($node, 'de')
      ->language()
      ->getId();
  }

  /**
   * Tests that a published translation is used.
   */
  public function testPublishedTranslationIsUsed(): void {
    $this->assertSame('de', $this->germanFallback($this->createTranslatedNode(TRUE, TRUE)));
  }

  /**
   * Tests that an embedded node skips its unpublished translation.
   */
  public function testUnpublishedTranslationIsSkipped(): void {
    $this->assertSame('en', $this->germanFallback($this->createTranslatedNode(TRUE, FALSE)));
  }

  /**
   * Tests that a draft translation requested directly is left alone.
   */
  public function testRequestedDraftTranslationIsKept(): void {
    $draft = $this->createTranslatedNode(TRUE, FALSE)->getTranslation('de');

    $this->assertSame('de', $this->germanFallback($draft));
  }

  /**
   * Tests a node with no published translation at all.
   */
  public function testFullyUnpublishedNode(): void {
    $this->assertSame('en', $this->germanFallback($this->createTranslatedNode(FALSE, FALSE)));
  }

}
