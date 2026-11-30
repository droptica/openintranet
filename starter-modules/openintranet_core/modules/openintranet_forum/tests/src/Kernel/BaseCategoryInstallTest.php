<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_forum\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\taxonomy\Entity\Vocabulary;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests standalone creation of the required forum categories.
 */
#[Group('openintranet_forum')]
#[RunTestsInSeparateProcesses]
final class BaseCategoryInstallTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'taxonomy',
    'path_alias',
    'path',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('path_alias');
    $this->installConfig(['field', 'filter']);

    Vocabulary::create([
      'vid' => 'forum_category',
      'name' => 'Forum Category',
    ])->save();

    $module_path = $this->container->get('extension.list.module')->getPath('openintranet_forum');
    require_once $this->root . '/' . $module_path . '/openintranet_forum.install';
  }

  /**
   * Creates all categories once and preserves their stable identifiers.
   */
  public function testCategoryCreationIsIdempotent(): void {
    _openintranet_forum_create_base_categories();
    _openintranet_forum_create_base_categories();

    $terms = $this->container->get('entity_type.manager')
      ->getStorage('taxonomy_term')
      ->loadByProperties(['vid' => 'forum_category']);

    self::assertCount(5, $terms);
    $uuids = array_map(
      static fn ($term): string => $term->uuid(),
      $terms,
    );
    sort($uuids);
    self::assertSame([
      '02f86ac2-3c96-4f0c-98bc-6d7ff4ea2c51',
      '0b4ebf4e-fbe6-4ae7-93a2-096bc8f75cfe',
      '2accc3d1-c0fb-4a9f-881d-ec26f23fb207',
      '94678214-7c5e-4491-97a1-c6ff05348562',
      'e8f6c0bd-29d6-4cd7-ad3c-959d397726ce',
    ], $uuids);
  }

}
