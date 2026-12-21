<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\ExecutableResult;

/**
 * Turns tool rows into the text result the model reads.
 */
interface ToolOutputInterface {

  /**
   * Returns the rows as YAML under a heading, or a "nothing found" line.
   *
   * @param array<int, array<string, mixed>> $rows
   *   The rows.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $empty
   *   The message when there are no rows.
   *
   * @return \Drupal\tool\ExecutableResult
   *   The successful result with the text.
   */
  public function rows(array $rows, TranslatableMarkup $empty): ExecutableResult;

  /**
   * Returns one item as YAML.
   *
   * @param array<string, mixed> $item
   *   The item.
   *
   * @return \Drupal\tool\ExecutableResult
   *   The successful result with the text.
   */
  public function item(array $item): ExecutableResult;

}
