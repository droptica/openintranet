<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_forum\Kernel;

use Drupal\Core\DefaultContent\Finder;
use Drupal\Core\DefaultContent\Importer;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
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
    'path',
    'path_alias',
    'token',
    'pathauto',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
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

  /**
   * Tests that the forum recipe's categories pass the content import.
   *
   * The module install creates the same categories without entity
   * validation, so they are removed first. The importer runs as user 1.
   */
  public function testRecipeContentImports(): void {
    User::create(['uid' => 1, 'name' => 'admin', 'status' => 1])->save();
    FilterFormat::create(['format' => 'full_html', 'name' => 'Full HTML'])->save();
    $storage = $this->container->get('entity_type.manager')->getStorage('taxonomy_term');
    $storage->delete($storage->loadByProperties(['vid' => 'forum_category']));

    $this->container->get(Importer::class)
      ->importContent(new Finder($this->root . '/../recipes/openintranet_forum/content'));

    self::assertCount(5, $storage->loadByProperties(['vid' => 'forum_category']));
  }

}
