<?php

namespace Drupal\field_tag\Storage;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldItemInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\field_tag\Entity\FieldTag;
use Drupal\field_tag\Entity\FieldTagInterface;
use Drupal\field_tag\Event\FieldTagEvents;
use Drupal\field_tag\Event\TagEvent;
use Drupal\field_tag\ItemKey;
use Drupal\field_tag\Tags;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Brings stored tags in line with a saved field, item by item.
 *
 * The rules:
 * - An item whose values carry a non-NULL "field_tag" states its tags: the
 *   row for that item is created, updated, or (for an empty value) deleted.
 * - An item without "field_tag" leaves its stored tags exactly as they are;
 *   only the row's informational delta is refreshed.
 * - A stored row whose item is no longer in the field is deleted.
 *
 * Rows are matched to items by \Drupal\field_tag\ItemKey, never by position
 * alone, so reordering, inserting or removing items can't move a tag onto
 * another item.
 */
final class Reconciler {

  private EntityTypeManagerInterface $entityTypeManager;

  private EventDispatcherInterface $dispatcher;

  public function __construct(EntityTypeManagerInterface $entity_type_manager, EventDispatcherInterface $dispatcher) {
    $this->entityTypeManager = $entity_type_manager;
    $this->dispatcher = $dispatcher;
  }

  /**
   * Reconcile the stored tags of one saved field.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface $list
   *   The field as it was saved; its host entity must have an ID.
   */
  public function reconcile(FieldItemListInterface $list): void {
    $parent = $list->getEntity();
    if ($parent->isNew()) {
      return;
    }
    $field_name = $list->getFieldDefinition()->getName();
    $stored = $this->loadStored($parent->getEntityTypeId(), (string) $parent->id(), $field_name);
    $keys = ItemKey::forList($list);

    $seen = [];
    foreach ($list as $delta => $item) {
      [$item_key, $occurrence] = $keys[$delta];
      if ($item_key === NULL) {
        continue;
      }
      $hash = ItemKey::hash($item_key, $occurrence);
      $seen[$hash] = TRUE;
      $row = $stored[$hash] ?? NULL;
      $stated = self::statedTags($item);

      if ($stated === NULL) {
        if ($row && $row->getDelta() !== (int) $delta) {
          $row->setDelta((int) $delta)->save();
        }
        continue;
      }

      if ($stated->count() === 0) {
        // Deleting fires TAG_REMOVED from field_tag_entity_delete().
        $row?->delete();
        continue;
      }

      if (!$row) {
        $row = FieldTag::create([
          'parent_entity' => $parent->getEntityTypeId(),
          'parent_id' => $parent->id(),
          'field_name' => $field_name,
          'delta' => (int) $delta,
          'item_key' => $item_key,
          'occurrence' => $occurrence,
          'tag' => (string) $stated,
        ]);
        $row->save();
        $this->dispatch($row, FieldTagEvents::TAG_ADDED, $stated);
        continue;
      }

      $before = Tags::create($row->getValue());
      $changed = (string) $before !== (string) $stated;
      if ($changed || $row->getDelta() !== (int) $delta) {
        $row->setValue((string) $stated)->setDelta((int) $delta)->save();
      }
      if ($changed) {
        $this->dispatch($row, FieldTagEvents::TAG_ADDED, $stated->diff($before));
        $this->dispatch($row, FieldTagEvents::TAG_REMOVED, $before->diff($stated));
      }
    }

    // The item is gone; its tags go with it.
    foreach (array_diff_key($stored, $seen) as $row) {
      $row->delete();
    }
  }

  /**
   * The tags an item states, or NULL when it states nothing.
   */
  public static function statedTags(FieldItemInterface $item): ?Tags {
    $values = $item->getValue();
    if (!is_array($values) || !array_key_exists('field_tag', $values) || $values['field_tag'] === NULL) {
      return NULL;
    }

    return Tags::create((string) $values['field_tag']);
  }

  /**
   * Load the live rows of a host entity's field, keyed by ItemKey::hash().
   *
   * Should more than one row share a key, the newest is kept and the others
   * are deleted.
   *
   * @return \Drupal\field_tag\Entity\FieldTagInterface[]
   */
  private function loadStored(string $parent_entity, string $parent_id, string $field_name): array {
    $storage = $this->entityTypeManager->getStorage('field_tag');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('parent_entity', $parent_entity)
      ->condition('parent_id', $parent_id)
      ->condition('field_name', $field_name)
      ->condition('deleted', 0)
      ->exists('item_key')
      ->sort('id')
      ->execute();
    $rows = [];
    foreach ($storage->loadMultiple($ids) as $row) {
      $hash = ItemKey::hash((string) $row->get('item_key')->value, (int) $row->get('occurrence')->value);
      if (isset($rows[$hash])) {
        $rows[$hash]->delete();
      }
      $rows[$hash] = $row;
    }

    return $rows;
  }

  private function dispatch(FieldTagInterface $row, string $event_name, Tags $tags): void {
    if ($tags->count() === 0) {
      return;
    }
    $context = clone $row;
    $context->setValue((string) $tags);
    $this->dispatcher->dispatch(new TagEvent($context), $event_name);
  }

}
