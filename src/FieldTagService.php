<?php

namespace Drupal\field_tag;

use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\FieldConfigInterface;
use Drupal\field_tag\Entity\FieldTagInterface;
use Drupal\paragraphs\ParagraphInterface;
use InvalidArgumentException;
use RuntimeException;

/**
 * Service class supporting the use of field_tag module.
 */
class FieldTagService {

  /**
   * An service instance.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  protected $entity;

  /**
   * @var \Drupal\Core\Entity\EntityFieldManagerInterface
   */
  protected $entityFieldManager;

  /**
   * @var \Drupal\Core\Extension\ModuleHandlerInterface
   */
  protected $moduleHandler;

  /**
   * FieldTagService constructor.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   A service instance.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entity_field_manager
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, EntityFieldManagerInterface $entity_field_manager, ModuleHandlerInterface $module_handler) {
    $this->entityTypeManager = $entity_type_manager;
    $this->entityFieldManager = $entity_field_manager;
    $this->moduleHandler = $module_handler;
  }

  /**
   * Return an array of FieldTag entities by host entity from storage.
   *
   * @param \Drupal\Core\Entity\EntityInterface $parent
   *   The host entity: the entity that holds the tagged field.
   * @param string|null $field_name
   *   Optionally, pass a field name to limit tags to that field only.
   *
   * @return \Drupal\field_tag\Entity\FieldTag[]
   *   An array of field_tag entities attached to $parent.  Keys are irrelevant.
   */
  public function getAllFieldTagsByParent(EntityInterface $parent, ?string $field_name = NULL): array {
    try {
      $storage = $this->entityTypeManager->getStorage('field_tag');
      $query = $storage
        ->getQuery()
        ->accessCheck(FALSE)
        ->condition('deleted', 0)
        ->condition('parent_entity', $parent->getEntityTypeId())
        ->condition('parent_id', $parent->id());
      if ($field_name) {
        $query->condition('field_name', $field_name);
      }
      $ids = $query->execute();
      if (!empty($ids)) {
        return array_values($storage->loadMultiple($ids));
      }
    }
    catch (\Exception $exception) {
      $this->logException($exception);
    }

    return [];
  }

  /**
   * Attach any existing field_tags to a host entity.
   *
   * This function sets the value of $item->fieldTag as an entity instance.
   * Don't confuse with $item->field_tag, which holds the value during entity
   * CRUD operations.
   *
   * If called a second time, nothing happens because
   * $entity->field_tag_attached is set to true when the field_tags are first
   * attached.  To force a reattachment you must apply
   * $entity->field_tag_attached = false before calling this method.
   *
   * Loaded entities already carry their tags (field_tag_entity_load()), so on
   * those this only remembers $entity for ::getItemsTaggedBy(). It queries
   * only for an entity built in memory.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The host entity to attach to.
   *
   * @return $this
   *   Self for chaining.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   */
  public function attachTags(EntityInterface $entity) {
    // We have to set this because this method may be chained and followed by
    // ::getItemsTaggedBy.
    $this->entity = $entity;
    // Loaded entities already carry their tags (field_tag_entity_load()); this
    // only does work for an entity built in memory or explicitly reset.
    if (empty($this->entity->field_tag_attached)) {
      $this->attachToEntities([$this->entity]);
    }

    return $this;
  }

  /**
   * Set $item->fieldTag on every tagged item of the given entities.
   *
   * One query covers all entities of one type. Items without a stored tag get
   * no fieldTag. Marks each entity with field_tag_attached = TRUE.
   *
   * @param \Drupal\Core\Entity\EntityInterface[] $entities
   *   Entities of one entity type.
   *
   * @see \field_tag_entity_load()
   */
  public function attachToEntities(array $entities): void {
    $parents = [];
    foreach ($entities as $entity) {
      if ($entity instanceof FieldableEntityInterface && $this->getTaggedFieldDefinitionsByEntity($entity)) {
        $entity->field_tag_attached = TRUE;
        if (!$entity->isNew()) {
          $parents[$entity->id()] = $entity;
        }
      }
    }
    if (!$parents) {
      return;
    }
    $rows_by_parent = [];
    try {
      $storage = $this->entityTypeManager->getStorage('field_tag');
      $ids = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('deleted', 0)
        ->condition('parent_entity', reset($parents)->getEntityTypeId())
        ->condition('parent_id', array_map('strval', array_keys($parents)), 'IN')
        ->exists('item_key')
        ->sort('id')
        ->execute();
      foreach ($ids ? $storage->loadMultiple($ids) : [] as $row) {
        $rows_by_parent[$row->get('parent_id')->value][$row->getFieldName()][] = $row;
      }
    }
    catch (\Exception $exception) {
      $this->logException($exception);

      return;
    }
    foreach ($parents as $id => $parent) {
      foreach ($this->getTaggedFieldDefinitionsByEntity($parent) as $definition) {
        $field_name = $definition->getName();
        // The definitions are cached per request; a field deleted since is
        // gone from the entity.
        if (!$parent->hasField($field_name)) {
          continue;
        }
        $list = $parent->get($field_name);
        $by_delta = self::matchRowsToItems($list, $rows_by_parent[$id][$field_name] ?? []);
        foreach ($list as $delta => $item) {
          if (isset($by_delta[$delta])) {
            $item->fieldTag = $by_delta[$delta];
          }
          elseif (isset($item->fieldTag)) {
            unset($item->fieldTag);
          }
        }
      }
    }
  }

  /**
   * Match stored rows to the items of a list by their keys.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface $list
   * @param \Drupal\field_tag\Entity\FieldTagInterface[] $rows
   *   The rows of the list's field, in id order.
   *
   * @return \Drupal\field_tag\Entity\FieldTagInterface[]
   *   Keyed by delta. Should several rows share a key, the newest wins.
   */
  public static function matchRowsToItems(FieldItemListInterface $list, array $rows): array {
    $by_hash = [];
    foreach ($rows as $row) {
      $item_key = $row->get('item_key')->value;
      if ($item_key === NULL || $item_key === '') {
        continue;
      }
      $hash = ItemKey::hash($item_key, (int) $row->get('occurrence')->value);
      if (!isset($by_hash[$hash]) || $by_hash[$hash]->id() < $row->id()) {
        $by_hash[$hash] = $row;
      }
    }
    $by_delta = [];
    if ($by_hash) {
      foreach (ItemKey::forList($list) as $delta => [$item_key, $occurrence]) {
        if ($item_key !== NULL && isset($by_hash[ItemKey::hash($item_key, $occurrence)])) {
          $by_delta[$delta] = $by_hash[ItemKey::hash($item_key, $occurrence)];
        }
      }
    }

    return $by_delta;
  }

  private function logException(\Throwable $exception): void {
    \Drupal::logger('field_tag')->error('%type: @message in %function (line %line of %file).', [
      '%type' => get_class($exception),
      '@message' => $exception->getMessage(),
      '%function' => __METHOD__,
      '%line' => $exception->getLine(),
      '%file' => $exception->getFile(),
    ]);
  }

  /**
   * Get the stored tags of a host entity's field, matched to its current items.
   *
   * @param \Drupal\Core\Entity\EntityInterface $parent
   *   The host entity: the entity that holds the tagged field.
   * @param string $field_name
   *   A field on $parent.
   *
   * @return \Drupal\field_tag\Entity\FieldTagInterface[]
   *   Keyed by the delta of the item each tag belongs to; untagged items are
   *   absent.
   *
   * @see \Drupal\field_tag\ItemKey
   */
  public function getFieldTagsByItem(EntityInterface $parent, string $field_name): array {
    if (!$parent instanceof FieldableEntityInterface || !$parent->hasField($field_name)) {
      return [];
    }

    return self::matchRowsToItems($parent->get($field_name), $this->getAllFieldTagsByParent($parent, $field_name));
  }

  /**
   * Return the target_id and value for an unsaved field tag field item.
   *
   * @param \Drupal\Core\TypedData\TypedDataInterface $item
   *   The single item from a FieldItemList.
   *
   * @return string|null
   *   If the item does not have field_tag as a key, meaning there is no CRUD
   *   indication, then NULL will be returned.  Otherwise a trimmed string
   *   value will be returned which is the tags value, possibly a CSV string.
   *   Any duplicated tags will be removed.  Commas not followed by a space
   *   will be replaced with ', '.
   */
  public function normalizeItemFieldTag(TypedDataInterface $item) {
    $item = $item->getValue();
    if (!array_key_exists('field_tag', $item)) {
      return NULL;
    }

    return implode(', ', Tags::create($item['field_tag'])
      ->all());
  }

  /**
   * Return the field item tagged by $tag if it exists.
   *
   * Pass $entity, or call ::attachTags() first to set it.
   *
   * @param string $tag
   *   The tag to look for.
   * @param string $field_name
   *   The field name on $entity.
   * @param \Drupal\Core\Entity\EntityInterface|null $entity
   *   The host entity; defaults to the one passed to ::attachTags().
   *
   * @return \Drupal\Core\Field\FieldItemInterface[]
   *   The items in $field_name tagged by $tag or [].  The keys are going to
   *   match the item list delta.
   */
  public function getItemsTaggedBy(string $tag, string $field_name, ?EntityInterface $entity = NULL): array {
    $entity = $entity ?? $this->entity ?? NULL;
    if (is_null($entity)) {
      throw new RuntimeException("Missing $entity; did you call ::attachTags() first?");
    }
    if (empty($field_name)) {
      throw new InvalidArgumentException("\$field_name may not be empty.");
    }
    $items = [];

    // I'm allowing $tag to be empty without an exception because it feels more
    // appropriate, and we'll just quietly return no items.
    if (empty(trim($tag))) {
      return $items;
    }
    if ($entity->hasField($field_name)) {
      foreach ($entity->get($field_name) as $delta => $item) {

        // During entity inserts we will have ->field_tag, and that should be
        // used.  During entity updates we might have both, and we should assume
        // that the unsaved version is more correct, so we should also use
        // field_tag.  In effect, we should use 'field_tag' over using
        // 'fieldTag', when it's present.
        $value = $item->getValue();
        if (array_key_exists('field_tag', $value)) {

          // Keep this as a nested IF because we want to always use "field_tag"
          // if the key is present and NOT fieldTag in such cases.
          if (Tags::create($value['field_tag'])->has($tag)) {
            $items[$delta] = $item;
          }
        }
        elseif ($item->fieldTag && $item->fieldTag->hasTag($tag)) {
          $items[$delta] = $item;
        }
      }
    }

    return $items;
  }

  /**
   * Normalize a field tag CSV list using ", " (quotes excluded).
   *
   * @param string $value
   *   The field tag value, a CSV string.
   *
   * @return string
   *   The normalized string with duplicate tags removed; leading/trailing
   *   commas removed, and spaces inserted after each comma.
   *
   * @deprecated  Use the following instead:
   *
   * If you wish to have ", " separation then do this:
   * @code
   * $normalized_value = implode(', ', \Drupal\field_tag\Tags::create($value)->all());
   * @endcode
   *
   * Otherwise for CSV, do this:
   *
   * @code
   * $normalized_value = (string) \Drupal\field_tag\Tags::create($value);
   * @endcode
   */
  public function normalizeFieldTagValue(string $value) {
    return implode(', ', Tags::create($value)->all());
  }

  /**
   * Convert a field tag value to an array.
   *
   * @param string $value
   *   A field tag value (csv) string.
   *
   * @return array
   *   An array of unique tags as indicated by $value.
   *
   * @deprecated Use `\Drupal\field_tag\Tags::create($value)->all()` instead.
   */
  public function getFieldTagsAsArray(string $value): array {
    $value = explode(',', $value);
    $tags = new Tags(...$value);

    return $tags->all();
  }

  /**
   * Get the tags a referenced paragraph has on its host entity's field.
   *
   * Because field tags for paragraphs are stored on the host entity's
   * referencing field and not on the paragraph entity, you may call this method with a
   * paragraph to get the field tags associated with it.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph entity, for which you want to get the tags that are
   *   attached to the host entity's referencing field.
   *
   * @return \Drupal\field_tag\Entity\FieldTag[]
   *   An indexed array, with arbitrary keys. In the case that the host
   *   entity references the same paragraph more than once on the same field, you will
   *   receive more than one result in the return array from this; this should
   *   be an edge case, so in most cases you should use $field_tags[0].
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   */
  public function getFieldTagsByParagraph(ParagraphInterface $paragraph): array {
    $parent = $paragraph->getParentEntity();
    $parent_field = $paragraph->parent_field_name->value ?? NULL;
    if (!$parent || !$parent_field || !$parent->hasField($parent_field)) {
      return [];
    }
    $target_id = $paragraph->id();
    $by_delta = $this->getFieldTagsByItem($parent, $parent_field);
    $field_tags = [];
    foreach ($parent->get($parent_field) as $delta => $item) {
      if ($item->target_id == $target_id && isset($by_delta[$delta]) && (string) $by_delta[$delta]) {
        $field_tags[] = $by_delta[$delta];
      }
    }

    return $field_tags;
  }

  /**
   * Get all entity type ids that can be tagged.
   *
   * @return array
   *
   * @see field_tag_entity_type_build()
   */
  public function getTaggableEntityTypeIds(): array {
    static $taggable_entity_type_ids;
    if (!isset($taggable_entity_type_ids)) {
      $taggable_entity_type_ids = [
        'node' => 'node',
        'block_content' => 'block_content',
        'paragraphs' => 'paragraph',
      ];
      foreach (array_keys($taggable_entity_type_ids) as $module) {
        if (!$this->moduleHandler->moduleExists($module)) {
          unset($taggable_entity_type_ids[$module]);
        }
      }
      $taggable_entity_type_ids = array_values($taggable_entity_type_ids);
    }

    return $taggable_entity_type_ids;
  }

  public function getTaggableFieldNamesByEntity(EntityInterface $entity): array {
    $definitions = $this->getTaggedFieldDefinitionsByEntity($entity);

    return array_map(function (FieldDefinitionInterface $definition) {
      return $definition->getName();
    }, $definitions);
  }

  /**
   * Determines if an entity_type/bundle has any fields with tags enabled.
   *
   * @param string $entity_type_id
   *   The entity type ID. Only entity types that implement
   *   \Drupal\Core\Entity\FieldableEntityInterface are supported.
   * @param string $bundle
   *   The bundle.
   *
   * @return bool
   *   True if any of the fields have field_tags enabled.
   */
  public function doesBundleUseFieldTags(string $entity_type_id, string $bundle) {
    $usages = &drupal_static(__METHOD__);
    $cid = "$entity_type_id.$bundle";
    if (!is_null($usages[$cid] ?? NULL)) {
      return $usages[$cid];
    }

    $usages[$cid] = FALSE;
    $field_definitions = $this->entityFieldManager
      ->getFieldDefinitions($entity_type_id, $bundle);
    foreach ($field_definitions as $field_definition) {
      if (!$field_definition instanceof FieldConfig) {
        continue;
      }
      $settings = $field_definition->getThirdPartySettings('field_tag');
      if ($settings['enabled'] ?? FALSE) {
        $usages[$cid] = TRUE;
        break;
      }
    }

    return $usages[$cid];
  }

  /**
   * Determines if a given entity instance has field tags on any fields.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   A single entity instance.
   *
   * @return bool
   *   True if any of the entity's fields have field_tags enabled.
   *
   * @deprecated Use \Drupal\field_tag\FieldTagService::getTaggedFieldDefinitionsByEntity() cast to boolean instead.
   */
  public function doesEntityUseFieldTags(EntityInterface $entity) {
    if ($entity instanceof FieldableEntityInterface) {
      return $this->doesBundleUseFieldTags($entity->getEntityTypeId(), $entity->bundle());
    }

    return FALSE;
  }

  /**
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *
   * @return \Drupal\field\FieldConfigInterface[]
   *   An indexed array of field definitions.
   */
  public function getTaggedFieldDefinitionsByEntity(EntityInterface $entity): array {
    if (!in_array($entity->getEntityTypeId(), $this->getTaggableEntityTypeIds())) {
      return [];
    }
    if ('field_tag' === $entity->getEntityTypeId() || !$entity instanceof FieldableEntityInterface) {
      return [];
    }

    $cid = $entity->getEntityTypeId() . '.' . $entity->bundle();
    static $index;
    if (isset($index[$cid])) {
      return $index[$cid];
    }

    $field_definitions = $this->entityFieldManager
      ->getFieldDefinitions($entity->getEntityTypeId(), $entity->bundle());
    $index[$cid] = [];
    foreach ($field_definitions as $field_definition) {
      if (!$field_definition instanceof FieldConfigInterface) {
        continue;
      }
      $settings = $field_definition->getThirdPartySettings('field_tag');
      if ($settings['enabled'] ?? FALSE) {
        $index[$cid][] = $field_definition;
      }
    }

    return $index[$cid];
  }

}
