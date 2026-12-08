<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_core\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\language\ConfigurableLanguageManagerInterface;
use Drupal\language\Entity\ConfigurableLanguage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the shipped German config translations get installed.
 */
#[Group('openintranet_core')]
#[RunTestsInSeparateProcesses]
class GermanConfigTranslationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'views',
    'language',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system', 'language']);
  }

  /**
   * Installs the module the way a site does, default config included.
   */
  protected function installCoreModule(): void {
    $this->container->get('module_installer')->install(['openintranet_core']);
    $this->container = \Drupal::getContainer();
  }

  /**
   * Returns one value of a German config override.
   *
   * @param string $name
   *   The config name.
   * @param string $key
   *   The key inside the override.
   *
   * @return mixed
   *   The translated value, or NULL if there is none.
   */
  protected function german(string $name, string $key): mixed {
    $language_manager = $this->container->get('language_manager');
    assert($language_manager instanceof ConfigurableLanguageManagerInterface);

    return $language_manager->getLanguageConfigOverride('de', $name)->get($key);
  }

  /**
   * Asserts that the German overrides are present.
   */
  protected function assertGermanOverrides(): void {
    $view = 'views.view.employee_directory_view';
    $this->assertSame('Mitarbeiterverzeichnis', $this->german($view, 'display.default.display_options.title'));
    $this->assertSame('Anwenden', $this->german($view, 'display.default.display_options.exposed_form.options.submit_button'));
    $this->assertSame('Abteilung', $this->german($view, 'display.default.display_options.filters.field_department.expose.label'));
    $this->assertSame('Datum', $this->german('field.field.node.event.field_event_date', 'label'));
    $this->assertSame('Standort ausblenden', $this->german('field.field.node.event.field_hide_location', 'label'));
    $this->assertSame('Sichtbarkeit', $this->german('core.entity_form_display.node.event.default', 'third_party_settings.field_group.group_block_data_visibility.label'));
  }

  /**
   * Tests a language added after the module is installed.
   */
  public function testLanguageAddedAfterModule(): void {
    $this->installCoreModule();
    $this->assertNull($this->german('views.view.employee_directory_view', 'display.default.display_options.title'));

    ConfigurableLanguage::createFromLangcode('de')->save();

    $this->assertGermanOverrides();
  }

  /**
   * Tests a module installed on a site that already has the language.
   */
  public function testModuleInstalledAfterLanguage(): void {
    ConfigurableLanguage::createFromLangcode('de')->save();

    $this->installCoreModule();

    $this->assertGermanOverrides();
  }

}
