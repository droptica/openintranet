<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\ExecutableResult;
use Symfony\Component\Yaml\Yaml;

/**
 * Turns tool rows into the text result the model reads.
 */
final class ToolOutput {

  /**
   * Returns the rows as YAML under a heading, or a "nothing found" line.
   *
   * @param array<int, array<string, mixed>> $rows
   *   The rows.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $empty
   *   The message when there are no rows.
   */
  public function rows(array $rows, TranslatableMarkup $empty): ExecutableResult {
    if ([] === $rows) {
      return ExecutableResult::success($empty);
    }

    return ExecutableResult::success(new TranslatableMarkup("Found @count. Link every item you mention with its url.\n@rows", [
      '@count' => count($rows),
      '@rows' => Yaml::dump(array_values($rows), 4, 2),
    ]));
  }

  /**
   * Returns one item as YAML.
   *
   * @param array<string, mixed> $item
   *   The item.
   */
  public function item(array $item): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup("@item", [
      '@item' => Yaml::dump($item, 4, 2),
    ]));
  }

}
