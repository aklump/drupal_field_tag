<?php

namespace Drupal\field_tag\Helpers;

use Drupal;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\field_tag\Storage\Reconciler;

/**
 * Stores the tags of every tagged field after its host entity is saved.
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

  /**
   * Reconcile every tagged field of a saved host entity.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The host entity that was just inserted or updated.
   */
  public function __invoke(EntityInterface $entity) {
    if ('field_tag' === $entity->getEntityTypeId()) {
      return;
    }
    if (!$this->fieldTagService->isConverted()) {
      // The table is still as 0.x left it; writing keyed rows now would fail
      // or be mismatched by the conversion. Leave the stored tags alone.
      if ($this->fieldTagService->getTaggedFieldDefinitionsByEntity($entity)) {
        Drupal::logger('field_tag')->warning('Tags on @type @id were not saved: run drush updb to finish updating field_tag.', [
          '@type' => $entity->getEntityTypeId(),
          '@id' => $entity->id(),
        ]);
      }

      return;
    }
    foreach ($this->fieldTagService->getTaggedFieldDefinitionsByEntity($entity) as $field) {
      if (!$entity->hasField($field->getName())) {
        continue;
      }
      $list = $entity->get($field->getName());
      if ($list instanceof FieldItemListInterface) {
        if (!$this->reconciler->reconcile($list)) {
          Drupal::messenger()->addWarning(t('Some tag changes in %field were not saved. Drafts and translations share the tags of the published original, so change them there.', [
            '%field' => $field->getLabel(),
          ]));
        }
      }
    }
    // Bring each item's fieldTag in line with what was just stored.
    $this->fieldTagService->attachToEntities([$entity]);
  }

}
