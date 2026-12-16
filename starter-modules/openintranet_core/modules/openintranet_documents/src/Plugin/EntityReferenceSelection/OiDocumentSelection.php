<?php

declare(strict_types=1);

namespace Drupal\openintranet_documents\Plugin\EntityReferenceSelection;

use Drupal\Core\Entity\Attribute\EntityReferenceSelection;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Selection handler for documents.
 */
#[EntityReferenceSelection(
  id: 'default:oi_document',
  label: new TranslatableMarkup('Document selection'),
  entity_types: ['oi_document'],
  group: 'default',
  weight: 1,
)]
final class OiDocumentSelection extends ViewableEntitySelection {}
