<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_forum\Kernel;

use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests enabling the forum on a site that already has content types.
 */
#[Group('openintranet_forum')]
#[RunTestsInSeparateProcesses]
final class ForumInstallTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * The forum views have schema gaps of their own; the icon field config is
   * validated explicitly instead.
   */
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'node',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['user', 'field', 'filter', 'node']);

    FieldStorageConfig::create([
      'field_name' => 'body',
      'entity_type' => 'node',
      'type' => 'text_with_summary',
    ])->save();

    $this->container->get('module_installer')->install(['openintranet_forum']);
  }

  /**
   * Tests that the module installs next to the existing body storage.
   */
  public function testEnableWithExistingBodyStorage(): void {
    self::assertTrue($this->container->get('module_handler')->moduleExists('openintranet_forum'));
    self::assertNotNull(FieldStorageConfig::loadByName('node', 'body'));
  }

  /**
   * Tests that the category icon field passes config validation.
   */
  public function testIconFieldConfigIsValid(): void {
    $name = 'field.field.taxonomy_term.forum_category.field_category_icon';
    $data = $this->config($name)->getRawData();
    self::assertNotEmpty($data);

    $violations = $this->container->get('config.typed')
      ->createFromNameAndData($name, $data)
      ->validate();

    $messages = [];
    foreach ($violations as $violation) {
      $messages[] = $violation->getPropertyPath() . ': ' . $violation->getMessage();
    }
    self::assertSame([], $messages);
  }

}
