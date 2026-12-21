<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Kernel;

use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\openintranet_ai_assistant\Chat\AgentRunnerDecorator;
use Drupal\openintranet_ai_assistant\Chat\LinkUnescapingHostnameFilter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the module's services are wired into the AI stack.
 */
#[Group('openintranet_ai_assistant')]
#[RunTestsInSeparateProcesses]
final class ServiceWiringTest extends AssistantKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'ai_agents',
    'tool_ai_connector',
  ];

  /**
   * Tests that the agent runner is decorated and the tools are discovered.
   */
  public function testWiring(): void {
    $this->assertInstanceOf(AgentRunnerDecorator::class, $this->container->get('ai_assistant_api.agent_runner'));

    $tools = array_keys($this->container->get('plugin.manager.tool')->getDefinitions());
    $expected = [
      'openintranet_ai_assistant:find_documents',
      'openintranet_ai_assistant:find_page',
      'openintranet_ai_assistant:find_people',
      'openintranet_ai_assistant:list_events',
      'openintranet_ai_assistant:list_news',
      'openintranet_ai_assistant:load_content',
      'openintranet_ai_assistant:search_content',
    ];
    $ours = array_values(array_filter($tools, static fn(string $id): bool => str_starts_with($id, 'openintranet_ai_assistant:')));
    sort($ours);

    $this->assertSame($expected, $ours);
  }

  /**
   * Tests that the shipped agent installs and lists every tool.
   */
  public function testShippedAgent(): void {
    $agent = $this->container->get('entity_type.manager')->getStorage('ai_agent')->load('openintranet_assistant');
    $this->assertInstanceOf(ConfigEntityInterface::class, $agent);
    $this->assertNotNull($this->container->get('entity_type.manager')->getStorage('ai_assistant')->load('openintranet_assistant'));

    $tools = array_keys($agent->get('tools'));
    $function_calls = $this->container->get('plugin.manager.ai.function_calls');

    $discovered = array_values(array_filter(
      array_keys($this->container->get('plugin.manager.tool')->getDefinitions()),
      static fn(string $id): bool => str_starts_with($id, 'openintranet_ai_assistant:'),
    ));
    $this->assertNotEmpty($discovered);
    $this->assertEqualsCanonicalizing(array_map(static fn(string $id): string => 'tool:' . $id, $discovered), $tools);

    foreach ($tools as $tool) {
      $this->assertTrue($function_calls->hasDefinition($tool), $tool);
    }
  }

  /**
   * Tests that escaped relative links survive the AI link filter.
   */
  public function testLinkFilter(): void {
    $filter = $this->container->get('ai.hostname_filter_service');
    $this->assertInstanceOf(LinkUnescapingHostnameFilter::class, $filter);

    $cases = [
      'See [Handbook](\\/documents\\/document\\/2).' => 'See [Handbook](/documents/document/2).',
      '[Anna](\\/users/anna)' => '[Anna](/users/anna)',
      '![Logo](\\/files\\/logo.png)' => '![Logo](/files/logo.png)',
      '[Anna](/users/anna)' => '[Anna](/users/anna)',
      'a\\/b and [Anna](/users/anna)' => 'a\\/b and [Anna](/users/anna)',
    ];

    foreach ($cases as $text => $expected) {
      $this->assertSame($expected, $filter->filterText($text), $text);
    }

    $this->assertStringNotContainsString('](//evil.example', $filter->filterText('[Bad](\\/\\/evil.example/x)'));

    $filter->setFullTrust(TRUE);

    try {
      $this->assertSame('[Anna](\\/users\\/anna)', $filter->filterText('[Anna](\\/users\\/anna)'));
    }
    finally {
      $filter->setFullTrust(FALSE);
    }
  }

}
