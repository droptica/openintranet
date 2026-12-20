<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Summary;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityMalformedException;
use Drupal\Core\Entity\Exception\UndefinedLinkTemplateException;

/**
 * Shared helper of the summary builders.
 */
abstract class SummaryBuilderBase implements SummaryBuilderInterface {

  /**
   * Returns the site-relative URL of the entity page, if it has one.
   */
  protected function url(ContentEntityInterface $entity): ?string {
    try {
      return $entity->toUrl()->toString();
    }
    catch (EntityMalformedException | UndefinedLinkTemplateException) {
      return NULL;
    }
  }

}
