<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Kernel;

use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that find_people follows the employee directory.
 */
#[Group('openintranet_ai_assistant')]
#[RunTestsInSeparateProcesses]
final class FindPeopleTest extends AssistantKernelTestBase {

  /**
   * A user who may use the assistant and view profiles.
   */
  private UserInterface $employee;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    Vocabulary::create(['vid' => 'department', 'name' => 'Department'])->save();
    Vocabulary::create(['vid' => 'office', 'name' => 'Office'])->save();
    $this->addField('user', 'user', 'field_name', 'string');
    $this->addField('user', 'user', 'field_hide_in_directory', 'boolean');
    $this->addField('user', 'user', 'field_phone', 'string');
    $this->addField('user', 'user', 'field_secret', 'string_long');

    foreach (['department', 'office'] as $vocabulary) {
      $this->addField('user', 'user', 'field_' . $vocabulary, 'entity_reference', ['target_type' => 'taxonomy_term'], [
        'handler_settings' => ['target_bundles' => [$vocabulary => $vocabulary]],
      ]);
    }

    $this->createIndex('db_index_users', 'entity:user', [
      'name' => 'text',
      'field_name' => 'text',
      'field_secret' => 'text',
      'field_hide_in_directory' => 'boolean',
      'field_department' => 'integer',
      'field_office' => 'integer',
    ]);

    $finance = Term::create(['vid' => 'department', 'name' => 'Finance']);
    $finance->save();
    $people = Term::create(['vid' => 'department', 'name' => 'People and culture']);
    $people->save();
    $warsaw = Term::create(['vid' => 'office', 'name' => 'Warsaw']);
    $warsaw->save();

    $this->employee = $this->createEmployee(['access user profiles']);
    $this->createPerson('alice', 'Payroll specialist', $finance, FALSE, TRUE, [
      'field_phone' => '+48 555 0100',
      'field_office' => $warsaw,
    ]);
    $this->createPerson('bob', 'Payroll manager', $finance, TRUE);
    $this->createPerson('carol', 'Payroll clerk', $finance, FALSE, FALSE);
    $this->createPerson('dave', 'Recruiter', $people);
    $this->createPerson('erin', 'Accountant', $finance, FALSE, TRUE, ['field_secret' => 'Runs payroll on Fridays']);
    $this->createPerson('frank', 'Payroll analyst', $finance);
    $this->createPerson('grace', 'Payroll intern', $finance, NULL);

    $this->indexAll();
  }

  /**
   * Tests that hidden and blocked accounts never come back.
   */
  public function testHiddenAccounts(): void {
    $result = $this->runTool('openintranet_ai_assistant:find_people', ['query' => 'payroll'], $this->employee);

    $this->assertStringContainsString('alice', $result);
    $this->assertStringContainsString('Payroll specialist', $result);
    $this->assertStringContainsString('Finance', $result);
    $this->assertStringNotContainsString('bob', $result);
    $this->assertStringNotContainsString('carol', $result);
  }

  /**
   * Tests the department filter.
   */
  public function testDepartment(): void {
    $result = $this->runTool('openintranet_ai_assistant:find_people', ['department' => 'culture'], $this->employee);
    $this->assertStringContainsString('dave', $result);
    $this->assertStringNotContainsString('alice', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_people', ['department' => 'fin'], $this->employee);
    $this->assertStringContainsString('alice', $result);
    $this->assertStringNotContainsString('bob', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_people', ['department' => 'Legal'], $this->employee);
    $this->assertStringContainsString('There is no department named like "Legal"', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_people', ['department' => str_repeat('x', 300)], $this->employee);
    $this->assertStringContainsString('"' . str_repeat('x', 200) . '"', $result);

    $it = Term::create(['vid' => 'department', 'name' => 'IT & Technical Support']);
    $it->save();
    $quality = Term::create(['vid' => 'department', 'name' => 'Quality Assurance (QA)']);
    $quality->save();
    $this->createPerson('ivan', 'Sysadmin', $it);
    $this->createPerson('quinn', 'Tester', $quality);
    $this->indexAll();

    $result = $this->runTool('openintranet_ai_assistant:find_people', ['department' => 'IT'], $this->employee);
    $this->assertStringContainsString('ivan', $result);
    $this->assertStringNotContainsString('quinn', $result);
  }

  /**
   * Tests that a department the user may not view is neither shown nor found.
   */
  public function testUnpublishedDepartment(): void {
    $hidden = Term::create(['vid' => 'department', 'name' => 'Merger team', 'status' => 0]);
    $hidden->save();
    $this->createPerson('sam', 'Researcher', $hidden);
    $this->indexAll();

    $result = $this->runTool('openintranet_ai_assistant:find_people', ['query' => 'researcher'], $this->employee);
    $this->assertStringContainsString('sam', $result);
    $this->assertStringNotContainsString('Merger team', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_people', ['department' => 'merger'], $this->employee);
    $this->assertStringContainsString('There is no department named like "merger"', $result);
  }

  /**
   * Tests the office filter, alone and with a keyword.
   */
  public function testOffice(): void {
    $result = $this->runTool('openintranet_ai_assistant:find_people', ['office' => 'wars'], $this->employee);
    $this->assertStringContainsString('alice', $result);
    $this->assertStringNotContainsString('frank', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_people', ['query' => 'payroll', 'office' => 'Warsaw'], $this->employee);
    $this->assertStringContainsString('alice', $result);
    $this->assertStringNotContainsString('frank', $result);

    $result = $this->runTool('openintranet_ai_assistant:find_people', ['office' => 'Lisbon'], $this->employee);
    $this->assertStringContainsString('There is no office named like "Lisbon"', $result);

    $result = $this->runFailingTool('openintranet_ai_assistant:find_people', [], $this->employee);
    $this->assertStringContainsString('Pass a name or keyword of 2 or more letters', $result);
  }

  /**
   * Tests that people whose hidden flag was never set are listed.
   */
  public function testUnsetHiddenFlag(): void {
    $result = $this->runTool('openintranet_ai_assistant:find_people', ['query' => 'intern'], $this->employee);

    $this->assertStringContainsString('grace', $result);
  }

  /**
   * Tests that the tool hides people even when the index is out of date.
   */
  public function testStaleIndex(): void {
    $accounts = $this->container->get('entity_type.manager')->getStorage('user')->loadByProperties(['name' => 'alice']);
    reset($accounts)->set('field_hide_in_directory', TRUE)->save();
    $viewer = $this->createEmployee(['access user profiles', 'administer users']);

    $result = $this->runTool('openintranet_ai_assistant:find_people', ['query' => 'payroll'], $viewer);
    $this->assertStringContainsString('frank', $result);
    $this->assertStringNotContainsString('alice', $result);
    $this->assertStringNotContainsString('carol', $result);
  }

  /**
   * Tests field access on rows and on what counts as a match.
   */
  public function testFieldAccess(): void {
    $result = $this->runTool('openintranet_ai_assistant:find_people', ['query' => 'payroll'], $this->employee);
    $this->assertStringContainsString('alice', $result);
    $this->assertStringNotContainsString('555 0100', $result);
    $this->assertStringNotContainsString('erin', $result);

    $trusted = $this->createEmployee(['access user profiles', 'view secret field']);
    $result = $this->runTool('openintranet_ai_assistant:find_people', ['query' => 'payroll'], $trusted);
    $this->assertStringContainsString('555 0100', $result);
    $this->assertStringContainsString('erin', $result);
  }

  /**
   * Tests that people stay hidden from users who may not view profiles.
   */
  public function testProfileAccess(): void {
    $result = $this->runTool('openintranet_ai_assistant:find_people', ['query' => 'payroll'], $this->createEmployee());

    $this->assertSame('Nobody in the employee directory matches.', $result);
  }

  /**
   * Creates a directory entry.
   *
   * @param string $name
   *   The account name.
   * @param string $job_title
   *   The job title.
   * @param \Drupal\taxonomy\Entity\Term $department
   *   The department.
   * @param bool|null $hidden
   *   Whether the person is hidden from the directory; NULL leaves it unset.
   * @param bool $active
   *   Whether the account is active.
   * @param array<string, mixed> $values
   *   Other field values.
   */
  private function createPerson(string $name, string $job_title, Term $department, ?bool $hidden = FALSE, bool $active = TRUE, array $values = []): void {
    $values += [
      'field_name' => $job_title,
      'field_department' => $department,
      'status' => $active,
    ];

    if (NULL !== $hidden) {
      $values['field_hide_in_directory'] = $hidden;
    }

    $this->createUser([], $name, FALSE, $values);
  }

}
