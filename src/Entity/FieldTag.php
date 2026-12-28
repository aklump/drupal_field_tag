<?php

namespace Drupal\field_tag\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Entity\RevisionableInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Logger\LoggerChannelTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\field_tag\ItemKey;
use Drupal\field_tag\Tags;
use Exception;

/**
 * Defines the Field tag entity.
 *
 * Create an entity by doing this:
 *
 * @code
 * $field_tag_entity = \Drupal\field_tag\Entity\FieldTag::createFromTags(
 *   \Drupal\field_tag\Tags::create('do', 're', 'mi'),
 *   $node,
 *   'field_foo',
 *   2
 * );
 * @endcode
 *
 * @ingroup field_tag
 *
 * @ContentEntityType(
 *   id = "field_tag",
 *   label = @Translation("Field tag"),
 *   handlers = {
 *     "storage" = "Drupal\Core\Entity\Sql\SqlContentEntityStorage",
 *     "storage_schema" = "Drupal\field_tag\Storage\FieldTagStorageSchema",
 *   },
 *   base_table = "field_tag",
 *   data_table = "field_tag_field_data",
 *   translatable = FALSE,
 *   render_cache = FALSE,
 *   admin_permission = "administer field tag entities",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "tag",
 *   },
 * )
 */
class FieldTag extends ContentEntityBase implements FieldTagInterface, \JsonSerializable {

  use EntityChangedTrait;
  use LoggerChannelTrait;

  /**
   * Load the FieldTag of the item now at a position in a host entity's field.
   *
   * The position is resolved to the item's key (see \Drupal\field_tag\ItemKey)
   * on the host entity as it is in memory, so the tag returned is the one that
   * belongs to that item, wherever it was when it was tagged.
   *
   * If the item has no stored tag, a new, unsaved instance is returned with
   * the item's context already applied.
   *
   * @param \Drupal\Core\Entity\EntityInterface $parent
   *   The host entity: the entity that holds the tagged field.
   * @param string $field_name
   *   The name of the field the tag is attached to.
   * @param int $delta
   *   Optional item index, defaults to 0.
   *
   * @return \Drupal\field_tag\Entity\FieldTagInterface
   *   An existing (in the db) or new instance with supplied context.
   *
   * @deprecated in field_tag:1.0.0 and is removed from field_tag:2.0.0. Use
   *   \Drupal\field_tag\FieldTagService::getFieldTagsByItem() instead.
   */
  public static function loadByParentField(EntityInterface $parent, string $field_name, int $delta = 0): FieldTagInterface {
    if (!$parent->isNew()) {
      $by_delta = \Drupal::service('field_tag')->getFieldTagsByItem($parent, $field_name);
      if (isset($by_delta[$delta])) {
        return $by_delta[$delta];
      }
    }

    return static::createFromTags(new Tags(), $parent, $field_name, $delta);
  }

  /**
   * {@inheritdoc}
   */
  protected function urlRouteParameters($rel) {
    $uri_route_parameters = parent::urlRouteParameters($rel);

    if ($rel === 'revision_revert' && $this instanceof RevisionableInterface) {
      $uri_route_parameters[$this->getEntityTypeId() . '_revision'] = $this->getRevisionId();
    }
    elseif ($rel === 'revision_delete' && $this instanceof RevisionableInterface) {
      $uri_route_parameters[$this->getEntityTypeId() . '_revision'] = $this->getRevisionId();
    }

    return $uri_route_parameters;
  }

  /**
   * {@inheritdoc}
   */
  public function getParentEntity(): ?EntityInterface {
    try {
      $entity_type_id = $this->get('parent_entity')->value;
      $entity_id = $this->get('parent_id')->value;
      if (!$entity_type_id || empty($entity_id)) {
        return NULL;
      }

      return $this->entityTypeManager()
        ->getStorage($entity_type_id)
        ->load($entity_id);
    }
    catch (Exception $exception) {
      $this->getLogger('field_tag')->error('@message', ['@message' => $exception->getMessage()]);

      return NULL;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getValue(): string {
    return strval(Tags::create($this->tag->value));
  }

  public function setValue(string $value): FieldTagInterface {
    $this->tag->value = strval(Tags::create($value));

    return $this;
  }

  public function setDelta(int $delta): FieldTagInterface {
    $this->delta->value = $delta;

    return $this;
  }


  /**
   * {@inheritdoc}
   */
  public function getTargetEntity(): ?EntityInterface {
    $parent = $this->getParentEntity();
    $field_name = $this->getFieldName();
    if (!$parent instanceof FieldableEntityInterface || !$parent->hasField($field_name)) {
      return NULL;
    }
    $list = $parent->get($field_name);
    $item_key = (string) $this->get('item_key')->value;
    $occurrence = (int) $this->get('occurrence')->value;
    foreach (ItemKey::forList($list) as $delta => [$key, $nth]) {
      if ($key === $item_key && $nth === $occurrence) {
        return $list->get($delta)->entity ?? NULL;
      }
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getTags(): array {
    return $this->all();
  }

  /**
   * {@inheritdoc}
   */
  public function all(): array {
    return Tags::create($this->tag->value)->all();
  }

  /**
   * {@inheritdoc}
   */
  public function hasTag(string $tag, bool $use_regex = FALSE): bool {
    $tags = new Tags($this->tag->value);
    if ($use_regex) {
      return count($tags->match($tag)) > 0;
    }

    return $tags->has($tag);
  }

  /**
   * {@inheritdoc}
   */
  public function matchTags(string $regex): array {
    $matches = [];
    Tags::create($this->tag->value)->match($regex, $matches);

    return $matches;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type) {
    $fields = [];
    if ($entity_type->hasKey('id')) {
      $fields[$entity_type->getKey('id')] = BaseFieldDefinition::create('integer')
        ->setLabel(new TranslatableMarkup('ID'))
        ->setReadOnly(TRUE)
        ->setSetting('unsigned', TRUE);
    }

    $fields['parent_entity'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Parent entity type'));

    $fields['parent_id'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('The id of the parent entity'));

    $fields['field_name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Parent field name'));

    $fields['delta'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Parent field delta'))
      ->setDescription(t('The last known position of the item; informational, rewritten on every save.'));

    $fields['item_key'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Item key'))
      ->setDescription(t('Identifies the tagged item: the target ID for reference, paragraph, image and file items; "#<delta>" for items without a target.'))
      ->setSetting('max_length', 64);

    $fields['occurrence'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Occurrence'))
      ->setDescription(t('0 normally; 1, 2… when the same target appears more than once in the field.'))
      ->setDefaultValue(0);

    $fields['tag'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Tag'));

    $fields['deleted'] = BaseFieldDefinition::create('boolean')
      ->setDefaultValue(FALSE)
      ->setLabel(t('Deleted'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('The time that the field_tag was last edited.'));

    return $fields;
  }

  /**
   * {@inheritdoc}
   */
  public function __toString() {
    return $this->getValue();
  }

  /**
   * Create a new, unsaved entity for the item at a position in a host
   * entity's field.
   *
   * The item's key is computed from the host entity as it is in memory; when the
   * position holds no keyable item, the position itself is used.
   *
   * @param \Drupal\field_tag\Tags $tags
   * @param \Drupal\Core\Entity\EntityInterface $parent
   * @param string $field_name
   * @param int $delta
   *
   * @return \Drupal\field_tag\Entity\FieldTag
   */
  public static function createFromTags(Tags $tags, EntityInterface $parent, string $field_name, int $delta = 0): FieldTag {
    $item_key = ItemKey::positionKey($delta);
    $occurrence = 0;
    if ($parent instanceof FieldableEntityInterface && $parent->hasField($field_name)) {
      $keys = ItemKey::forList($parent->get($field_name));
      if (isset($keys[$delta][0])) {
        [$item_key, $occurrence] = $keys[$delta];
      }
    }

    return static::create([
      'tag' => strval($tags),
      'parent_entity' => $parent->getEntityTypeId(),
      'parent_id' => $parent->id(),
      'field_name' => $field_name,
      'delta' => $delta,
      'item_key' => $item_key,
      'occurrence' => $occurrence,
    ]);
  }

  /**
   * @inheritDoc
   */
  public function addTag(string $tag): FieldTagInterface {
    $this->tag->value = strval(Tags::create($this->tag->value)->add($tag));

    return $this;
  }

  public function removeTag(string $tag): FieldTagInterface {
    $tags = new Tags($this->tag->value);
    $this->tag->value = (string) $tags->filter(function (string $item) use ($tag) {
      return $item !== $tag;
    });

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getFieldName(): string {
    return $this->field_name->value ?? '';
  }

  /**
   * {@inheritdoc}
   */
  public function getDelta(): int {
    return $this->delta->value ?? 0;
  }

  #[\ReturnTypeWillChange]
  public function jsonSerialize() {
    $numeric = function ($value) {
      if (is_numeric($value)) {
        return $value * 1;
      }
    };

    $data = [
      'delta' => $this->getDelta(),
      'value' => $this->getValue(),
      'id' => $numeric($this->id()),
      'parent_type' => NULL,
      'parent_id' => NULL,
      'field_name' => $this->getFieldName(),
    ];
    $parent = $this->getParentEntity();
    if ($parent) {
      $data['parent_type'] = $parent->getEntityTypeId();
      $data['parent_id'] = $numeric($parent->id());
    }

    return $data;
  }

}
