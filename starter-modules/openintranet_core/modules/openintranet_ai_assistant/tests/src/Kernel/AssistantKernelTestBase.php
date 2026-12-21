<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Kernel;

use Drupal\Component\Render\PlainTextOutput;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use Drupal\node\Entity\NodeType;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\Entity\Server;
use Drupal\Tests\openintranet_access\Traits\OiAccessTestTrait;
use Drupal\tool\ExecutableResult;
use Drupal\user\UserInterface;

/**
 * Sets up content, search indexes and access lists for the assistant tools.
 */
abstract class AssistantKernelTestBase extends EntityKernelTestBase {

  use OiAccessTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'datetime',
    'datetime_range',
    'file',
    'link',
    'menu_link_content',
    'node',
    'taxonomy',
    'views',
    'key',
    'ai',
    'ai_assistant_api',
    'search_api',
    'search_api_db',
    'tool',
    'openintranet_access',
    'openintranet_documents',
    'openintranet_ai_assistant',
    'openintranet_ai_assistant_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('file');
    $this->installEntitySchema('menu_link_content');
    $this->installEntitySchema('oi_group');
    $this->installEntitySchema('oi_folder');
    $this->installEntitySchema('oi_document');
    $this->installEntitySchema('search_api_task');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('search_api', ['search_api_item']);
    $this->installSchema('openintranet_access', [
      'oi_group_membership',
      'oi_access_record',
    ]);
    $this->config('system.date')->set('timezone.default', 'UTC')->save();
    date_default_timezone_set('UTC');
    $this->installConfig([
      'system',
      'node',
      'filter',
      'search_api',
      'openintranet_access',
      'openintranet_ai_assistant',
    ]);

    foreach (['article' => 'News', 'page' => 'Page', 'event' => 'Event'] as $type => $name) {
      NodeType::create(['type' => $type, 'name' => $name])->save();
      $this->addField('node', $type, 'body', 'text_with_summary');
      $this->addField('node', $type, 'field_secret', 'string_long');
    }

    $this->addField('node', 'event', 'field_event_date', 'daterange', ['datetime_type' => 'datetime']);

    Server::create([
      'id' => 'db_server',
      'name' => 'Database',
      'backend' => 'search_api_db',
      'backend_config' => [
        'database' => 'default:default',
        'min_chars' => 3,
        'matching' => 'words',
      ],
    ])->save();

    $this->createUser();
  }

  /**
   * Creates the content search index.
   */
  protected function createContentIndex(): void {
    $this->createIndex('db_index_content', 'entity:node', [
      'title' => 'text',
      'body' => 'text',
      'field_secret' => 'text',
      'type' => 'string',
    ], ['content_access' => []]);
  }

  /**
   * Creates a search index on the given datasource.
   *
   * @param string $id
   *   The index ID.
   * @param string $datasource
   *   The datasource ID.
   * @param array<string, string> $fields
   *   Index field types keyed by property path.
   * @param array<string, array<string, mixed>> $processors
   *   Processor settings.
   */
  protected function createIndex(string $id, string $datasource, array $fields, array $processors = []): void {
    $field_settings = [];

    foreach ($fields as $property => $type) {
      $field_settings[$property] = [
        'label' => $property,
        'datasource_id' => $datasource,
        'property_path' => $property,
        'type' => $type,
      ];
    }

    Index::create([
      'id' => $id,
      'name' => $id,
      'server' => 'db_server',
      'datasource_settings' => [$datasource => []],
      'tracker_settings' => ['default' => []],
      'field_settings' => $field_settings,
      'processor_settings' => $processors + [
        'ignorecase' => ['all_fields' => TRUE, 'fields' => []],
      ],
      'options' => ['index_directly' => FALSE],
    ])->save();
  }

  /**
   * Indexes everything tracked by every index.
   */
  protected function indexAll(): void {
    foreach (Index::loadMultiple() as $index) {
      $index->indexItems();
    }
  }

  /**
   * Adds a field to a bundle.
   *
   * @param string $entity_type
   *   The entity type.
   * @param string $bundle
   *   The bundle.
   * @param string $field_name
   *   The field name.
   * @param string $type
   *   The field type.
   * @param array<string, mixed> $storage_settings
   *   Field storage settings.
   * @param array<string, mixed> $field_settings
   *   Field settings.
   */
  protected function addField(string $entity_type, string $bundle, string $field_name, string $type, array $storage_settings = [], array $field_settings = []): void {
    if (NULL === FieldStorageConfig::loadByName($entity_type, $field_name)) {
      FieldStorageConfig::create([
        'entity_type' => $entity_type,
        'field_name' => $field_name,
        'type' => $type,
        'settings' => $storage_settings,
      ])->save();
    }

    FieldConfig::create([
      'entity_type' => $entity_type,
      'bundle' => $bundle,
      'field_name' => $field_name,
      'settings' => $field_settings,
    ])->save();
  }

  /**
   * Creates an account that may use the assistant.
   *
   * @param string[] $permissions
   *   Extra permissions.
   *
   * @return \Drupal\user\UserInterface
   *   The saved account.
   */
  protected function createEmployee(array $permissions = []): UserInterface {
    return $this->createUser([
      'access content',
      'use openintranet assistant',
      ...$permissions,
    ]);
  }

  /**
   * Runs a tool that must succeed, as an account.
   *
   * @param string $tool_id
   *   The tool plugin ID.
   * @param array<string, mixed> $inputs
   *   The input values.
   * @param \Drupal\user\UserInterface $account
   *   The account.
   *
   * @return string|null
   *   The message the model would read, or NULL when access is denied.
   */
  protected function runTool(string $tool_id, array $inputs, UserInterface $account): ?string {
    $result = $this->executeTool($tool_id, $inputs, $account);

    if (NULL === $result) {
      return NULL;
    }

    $message = PlainTextOutput::renderFromHtml((string) $result->getMessage());
    $this->assertTrue($result->isSuccess(), $tool_id . ' failed: ' . $message);

    return $message;
  }

  /**
   * Runs a tool that must fail, as an account.
   *
   * @param string $tool_id
   *   The tool plugin ID.
   * @param array<string, mixed> $inputs
   *   The input values.
   * @param \Drupal\user\UserInterface $account
   *   The account.
   *
   * @return string
   *   The failure message the model would read.
   */
  protected function runFailingTool(string $tool_id, array $inputs, UserInterface $account): string {
    $result = $this->executeTool($tool_id, $inputs, $account);
    $this->assertNotNull($result, $tool_id . ' denied access instead of failing.');
    $message = PlainTextOutput::renderFromHtml((string) $result->getMessage());
    $this->assertFalse($result->isSuccess(), $tool_id . ' succeeded: ' . $message);

    return $message;
  }

  /**
   * Runs a tool as an account.
   *
   * @param string $tool_id
   *   The tool plugin ID.
   * @param array<string, mixed> $inputs
   *   The input values.
   * @param \Drupal\user\UserInterface $account
   *   The account.
   *
   * @return \Drupal\tool\ExecutableResult|null
   *   The result, or NULL when access is denied.
   */
  private function executeTool(string $tool_id, array $inputs, UserInterface $account): ?ExecutableResult {
    $this->setCurrentUser($account);
    $this->entityTypeManager()->getAccessControlHandler('node')->resetCache();
    $tool = $this->container->get('plugin.manager.tool')->createInstance($tool_id);

    foreach ($inputs as $name => $value) {
      $tool->setInputValue($name, $value);
    }

    if (FALSE === $tool->access($account)) {
      return NULL;
    }

    return $tool->execute()->getResult();
  }

}
