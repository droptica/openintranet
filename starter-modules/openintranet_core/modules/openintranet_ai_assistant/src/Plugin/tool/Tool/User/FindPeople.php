<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Plugin\tool\Tool\User;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Plugin\tool\Tool\AssistantToolBase;
use Drupal\openintranet_ai_assistant\Retrieval\Text;
use Drupal\openintranet_ai_assistant\Retrieval\User\EmployeeDirectoryInterface;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Finds colleagues in the employee directory.
 */
#[Tool(
  id: self::ID,
  label: new TranslatableMarkup('Find people'),
  description: new TranslatableMarkup('Finds colleagues in the employee directory by name, job title or words from their profile, and/or by department or office. Returns name, job title, department, office, manager, phone and profile url.'),
  operation: ToolOperation::Read,
  permission: Assistant::PERMISSION,
  input_definitions: [
    'query' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Query'),
      description: new TranslatableMarkup('A name, job title or keyword. Optional when a department or office is given.'),
      required: FALSE,
    ),
    'department' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Department'),
      description: new TranslatableMarkup('Part of a department name. Optional.'),
      required: FALSE,
    ),
    'office' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Office'),
      description: new TranslatableMarkup('Part of an office name. Optional.'),
      required: FALSE,
    ),
    'limit' => new InputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Limit'),
      description: new TranslatableMarkup('Number of people, @default by default, at most @max.', [
        '@default' => self::DEFAULT_LIMIT,
        '@max' => self::MAX_LIMIT,
      ]),
      required: FALSE,
    ),
  ],
)]
final class FindPeople extends AssistantToolBase {

  /**
   * The plugin ID of the tool.
   */
  private const string ID = 'openintranet_ai_assistant:find_people';

  /**
   * The employee directory.
   */
  protected EmployeeDirectoryInterface $directory;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->directory = $container->get(EmployeeDirectoryInterface::class);

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $query = $this->text($values, 'query');
    $filters = [];

    foreach (EmployeeDirectoryInterface::FILTERS as $filter) {
      $name = $this->text($values, $filter);

      if ('' === $name) {
        continue;
      }

      $filters[$filter] = $this->directory->filterTermIds($filter, $name, $this->currentUser);

      if ([] === $filters[$filter]) {
        return ExecutableResult::success(new TranslatableMarkup('There is no @filter named like "@name".', [
          '@filter' => $filter,
          '@name' => $name,
        ]));
      }
    }

    if (
      [] === Text::words($query)
      && [] === $filters
    ) {
      return ExecutableResult::failure(new TranslatableMarkup('Pass a name or keyword of @count or more letters, a department or an office.', ['@count' => Text::MIN_SHORT_WORD_LENGTH]));
    }

    $limit = $this->limit($values);
    $people = $this->directory->find($query, $filters, $this->currentUser, $limit * self::CANDIDATE_FACTOR);

    return $this->output->rows($this->rows($people, $limit), new TranslatableMarkup('Nobody in the employee directory matches.'));
  }

}
