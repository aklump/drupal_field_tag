<?php

namespace Drupal\field_tag;

use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemInterface;
use Drupal\Core\Field\FieldItemListInterface;

/**
 * Identifies the item a tag belongs to.
 *
 * A tag row is keyed by (item_key, occurrence) within its field on the host
 * entity:
 * - Items that reference an entity (entity_reference, entity_reference_revisions
 *   for paragraphs, image, file) are keyed by their target ID, so a tag stays
 *   with its item when items are reordered, inserted or removed.
 * - Other items (string, text, link…) have nothing stable to key on and are
 *   keyed by position: "#<delta>".
 * - occurrence counts repeats of the same key in one field: 0 for the first
 *   item referencing a target, 1 for the second, and so on.
 */
final class ItemKey {

  const POSITION_PREFIX = '#';

  /**
   * Whether items of this field are keyed by their target ID.
   */
  public static function supportsIdentity(FieldDefinitionInterface $definition): bool {
    $storage = $definition->getFieldStorageDefinition();

    return $storage->getMainPropertyName() === 'target_id'
      && $storage->getPropertyDefinition('target_id') !== NULL;
  }

  /**
   * Compute the key of every item in a list.
   *
   * @return array<int, array{0: string|null, 1: int}>
   *   [item_key, occurrence] keyed by delta. item_key is NULL for a reference
   *   item whose target has no ID yet (an unsaved entity); such an item cannot
   *   carry a stored tag.
   */
  public static function forList(FieldItemListInterface $list): array {
    $by_identity = self::supportsIdentity($list->getFieldDefinition());
    $keys = [];
    $seen = [];
    foreach ($list as $delta => $item) {
      $key = $by_identity ? self::targetKey($item) : self::positionKey($delta);
      if ($key === NULL) {
        $keys[$delta] = [NULL, 0];
        continue;
      }
      $occurrence = $seen[$key] ?? 0;
      $seen[$key] = $occurrence + 1;
      $keys[$delta] = [$key, $occurrence];
    }

    return $keys;
  }

  /**
   * A composite string for array keys: "<item_key>|<occurrence>".
   */
  public static function hash(string $item_key, int $occurrence): string {
    return $item_key . '|' . $occurrence;
  }

  public static function positionKey(int $delta): string {
    return self::POSITION_PREFIX . $delta;
  }

  private static function targetKey(FieldItemInterface $item): ?string {
    $target_id = $item->target_id ?? NULL;
    if (($target_id === NULL || $target_id === '') && isset($item->entity) && !$item->entity->isNew()) {
      $target_id = $item->entity->id();
    }
    if ($target_id === NULL || $target_id === '') {
      return NULL;
    }

    return (string) $target_id;
  }

}
