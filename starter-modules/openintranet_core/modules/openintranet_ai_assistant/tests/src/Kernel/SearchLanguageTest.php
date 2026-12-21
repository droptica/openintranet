<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Kernel;

use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;
use Drupal\search_api\Entity\Index;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that search_content answers from the page language's translation.
 */
#[Group('openintranet_ai_assistant')]
#[RunTestsInSeparateProcesses]
final class SearchLanguageTest extends AssistantKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language'];

  /**
   * Tests that a translated node comes back once, in the content language.
   */
  public function testTranslatedNode(): void {
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('de')->save();

    $this->createContentIndex();
    $index = Index::load('db_index_content');
    $index->addField($this->container->get('search_api.fields_helper')->createField($index, 'language_with_fallback', [
      'label' => 'Language (with fallback)',
      'property_path' => 'language_with_fallback',
      'type' => 'string',
    ]));
    $index->addProcessor($this->container->get('search_api.plugin_helper')->createProcessorPlugin($index, 'language_with_fallback'));
    $index->save();

    $node = Node::create([
      'type' => 'article',
      'title' => 'Parking rules',
      'body' => ['value' => 'Parking spaces are free on Fridays.', 'format' => 'plain_text'],
      'uid' => 1,
    ]);
    $node->save();
    $node->addTranslation('de', [
      'title' => 'Parking Parkplatz parking',
      'body' => ['value' => 'Parking parking parking am Freitag.', 'format' => 'plain_text'],
    ])->save();
    $this->indexAll();

    $result = $this->runTool('openintranet_ai_assistant:search_content', ['query' => 'parking'], $this->createEmployee());

    $this->assertStringContainsString('Parking rules', $result);
    $this->assertStringNotContainsString('Parkplatz', $result);
  }

}
