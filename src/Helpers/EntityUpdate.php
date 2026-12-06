<?php

namespace Drupal\field_tag\Helpers;

use Drupal;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\field_tag\Storage\Reconciler;

/**
 * Stores the tags of every tagged field after its parent entity is saved.
 *
 * @see \field_tag_entity_insert()
 * @see \field_tag_entity_update()
 * @see \Drupal\field_tag\Storage\Reconciler
 */
class EntityUpdate {

  /**
   * @var \Drupal\field_tag\FieldTagService
   */
  private $fieldTagService;

  private Reconciler $reconciler;

  public function __construct() {
    $this->fieldTagService = Drupal::service('field_tag');
    $this->reconciler = new Reconciler(
      Drupal::entityTypeManager(),
      Drupal::service('event_dispatcher'),
    );
  }

  public function __invoke(EntityInterface $entity) {
    if ('field_tag' === $entity->getEntityTypeId()) {
      return;
    }
    foreach ($this->fieldTagService->getTaggedFieldDefinitionsByEntity($entity) as $field) {
      if (!$entity->hasField($field->getName())) {
        continue;
      }
      $list = $entity->get($field->getName());
      if ($list instanceof FieldItemListInterface) {
        $this->reconciler->reconcile($list);
      }
    }
    // Bring each item's fieldTag in line with what was just stored.
    $this->fieldTagService->attachToEntities([$entity]);
  }

}
