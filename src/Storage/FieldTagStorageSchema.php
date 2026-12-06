<?php

namespace Drupal\field_tag\Storage;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;

/**
 * Adds the keys that make one row per tagged item, and a parent lookup index.
 */
class FieldTagStorageSchema extends SqlContentEntityStorageSchema {

  const UNIQUE_ITEM_KEY = 'field_tag__item';

  const PARENT_INDEX = 'field_tag__parent';

  /**
   * {@inheritdoc}
   */
  protected function getEntitySchema(ContentEntityTypeInterface $entity_type, $reset = FALSE) {
    $schema = parent::getEntitySchema($entity_type, $reset);
    $table = $this->storage->getBaseTable();
    if ($table && isset($schema[$table])) {
      // Rows flagged deleted (their field storage was deleted) are kept for
      // housekeeping, so "deleted" is part of the key.
      $schema[$table]['unique keys'][self::UNIQUE_ITEM_KEY] = [
        'parent_entity',
        'parent_id',
        'field_name',
        'item_key',
        'occurrence',
        'deleted',
      ];
      $schema[$table]['indexes'][self::PARENT_INDEX] = [
        'parent_entity',
        'parent_id',
      ];
    }

    return $schema;
  }

}
