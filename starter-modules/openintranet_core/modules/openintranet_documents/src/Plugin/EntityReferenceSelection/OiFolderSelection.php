<?php

declare(strict_types=1);

namespace Drupal\openintranet_documents\Plugin\EntityReferenceSelection;

use Drupal\Core\Entity\Attribute\EntityReferenceSelection;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Selection handler for folders.
 */
#[EntityReferenceSelection(
  id: 'default:oi_folder',
  label: new TranslatableMarkup('Folder selection'),
  entity_types: ['oi_folder'],
  group: 'default',
  weight: 1,
)]
final class OiFolderSelection extends ViewableEntitySelection {}
