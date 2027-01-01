<?php

namespace Drupal\field_tag\Storage;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\RevisionableInterface;
use Drupal\Core\Entity\RevisionableStorageInterface;
use Drupal\Core\Entity\TranslatableInterface;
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
 * - A stored row whose item is no longer in the field is deleted, unless a
 *   translation or a pending draft of the entity still has the item.
 * - Tags aren't stored per revision or language, so a draft, or a translation
 *   of a translatable field, may only add tags to items that have none. The
 *   published original decides everything else.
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
   *
   * @return bool
   *   FALSE if the items state tag changes that were not stored, because $list
   *   is on a draft or a translation; otherwise TRUE.
   */
  public function reconcile(FieldItemListInterface $list): bool {
    $parent = $list->getEntity();
    if ($parent->isNew()) {
      return TRUE;
    }
    $may_change = self::mayChangeStoredTags($list);
    $all_stored = TRUE;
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

      if ($row && !$may_change) {
        if ($stated !== NULL && (string) $stated !== (string) Tags::create($row->getValue())) {
          $all_stored = FALSE;
        }
        continue;
      }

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

    // The item is gone; its tags go with it, unless another version of the
    // entity still shows it.
    $gone = array_diff_key($stored, $seen);
    if ($gone && $may_change) {
      foreach (array_diff_key($gone, $this->hashesInOtherVersions($list)) as $row) {
        $row->delete();
      }
    }

    return $all_stored;
  }

  /**
   * Whether saving this field may change or delete stored tags.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface $list
   *   The field as it was saved.
   *
   * @return bool
   *   FALSE for a draft (a revision that isn't the default one), and for a
   *   translation, unless its languages all share the field's items.
   */
  public static function mayChangeStoredTags(FieldItemListInterface $list): bool {
    $parent = $list->getEntity();
    if ($parent instanceof RevisionableInterface && !$parent->isDefaultRevision()) {
      return FALSE;
    }

    return !$parent instanceof TranslatableInterface
      || $parent->isDefaultTranslation()
      || !$list->getFieldDefinition()->isTranslatable();
  }

  /**
   * The items that the entity's translations and pending draft have.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface $list
   *   The field as it was saved.
   *
   * @return bool[]
   *   TRUE for each item, keyed by ItemKey::hash().
   */
  private function hashesInOtherVersions(FieldItemListInterface $list): array {
    $parent = $list->getEntity();
    $versions = [$parent];
    $storage = $this->entityTypeManager->getStorage($parent->getEntityTypeId());
    if ($parent instanceof RevisionableInterface && $parent->getEntityType()->isRevisionable() && $storage instanceof RevisionableStorageInterface) {
      $latest_id = $storage->getLatestRevisionId($parent->id());
      if ($latest_id && (int) $latest_id > (int) $parent->getRevisionId()) {
        $versions[] = $storage->loadRevision($latest_id);
      }
    }
    $field_name = $list->getFieldDefinition()->getName();
    $hashes = [];
    foreach (array_filter($versions) as $version) {
      $languages = $version instanceof TranslatableInterface ? array_keys($version->getTranslationLanguages()) : [NULL];
      foreach ($languages as $langcode) {
        $translation = $langcode === NULL ? $version : $version->getTranslation($langcode);
        foreach (ItemKey::forList($translation->get($field_name)) as [$item_key, $occurrence]) {
          if ($item_key !== NULL) {
            $hashes[ItemKey::hash($item_key, $occurrence)] = TRUE;
          }
        }
      }
    }

    return $hashes;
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
