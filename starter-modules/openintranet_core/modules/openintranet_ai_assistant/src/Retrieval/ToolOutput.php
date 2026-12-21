<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\ExecutableResult;
use Symfony\Component\Yaml\Yaml;

/**
 * Turns tool rows into the text result the model reads.
 */
final class ToolOutput implements ToolOutputInterface {

  /**
   * The depth from which the YAML is written inline.
   */
  private const int YAML_INLINE_LEVEL = 4;

  /**
   * The spaces of one level of indentation in the YAML.
   */
  private const int YAML_INDENT = 2;

  /**
   * {@inheritdoc}
   */
  public function rows(array $rows, TranslatableMarkup $empty): ExecutableResult {
    if ([] === $rows) {
      return ExecutableResult::success($empty);
    }

    return ExecutableResult::success(new TranslatableMarkup("Found @count.\n@rows", [
      '@count' => count($rows),
      '@rows' => Yaml::dump(array_values($rows), self::YAML_INLINE_LEVEL, self::YAML_INDENT),
    ]));
  }

  /**
   * {@inheritdoc}
   */
  public function item(array $item): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup("@item", [
      '@item' => Yaml::dump($item, self::YAML_INLINE_LEVEL, self::YAML_INDENT),
    ]));
  }

}
