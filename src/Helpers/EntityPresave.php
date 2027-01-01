<?php

declare(strict_types=1);

namespace Drupal\field_tag\Helpers;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\field_tag\FieldTagService;
use Drupal\field_tag\Storage\Reconciler;
use Drupal\field_tag\Tags;

/**
 * Makes a tag edit count as a change to the host entity, as a field edit does.
 *
 * Core updates an entity's changed time when a save alters a field's value, and
 * uses that time to stop an outdated form from overwriting newer content. Core
 * doesn't see tags as part of a field's value, so this covers them.
 *
 * @see \Drupal\Core\Field\Plugin\Field\FieldType\ChangedItem::preSave()
 * @see \Drupal\Core\Entity\Plugin\Validation\Constraint\EntityChangedConstraintValidator
 * @see \field_tag_entity_presave()
 */
final class EntityPresave {

  private FieldTagService $fieldTagService;

  /**
   * EntityPresave constructor.
   *
   * @param \Drupal\field_tag\FieldTagService $field_tag_service
   *   The field tag service.
   */
  public function __construct(FieldTagService $field_tag_service) {
    $this->fieldTagService = $field_tag_service;
  }

  /**
   * Update the changed time if this save will change tags.
   *
   * As in core, a changed time that was already updated, or set by hand, is
   * left as it is.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The host entity that is about to be saved.
   */
  public function __invoke(EntityInterface $entity): void {
    if (!$entity instanceof ContentEntityInterface || !$entity instanceof EntityChangedInterface || $entity->isNew()) {
      return;
    }
    $original = method_exists($entity, 'getOriginal') ? $entity->getOriginal() : ($entity->original ?? NULL);
    $langcode = $entity->language()->getId();
    if (!$original instanceof ContentEntityInterface || !$original->hasTranslation($langcode)) {
      return;
    }
    if ((int) $entity->getChangedTime() !== (int) $original->getTranslation($langcode)->getChangedTime()) {
      return;
    }
    if ($this->willChangeTags($entity)) {
      $entity->setChangedTime(\Drupal::time()->getRequestTime());
    }
  }

  /**
   * Whether saving an entity will store tags that differ from today's.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The host entity.
   *
   * @return bool
   *   TRUE if an item states tags that differ from its stored tags. Nothing is
   *   read from storage unless an item states tags.
   */
  private function willChangeTags(ContentEntityInterface $entity): bool {
    foreach ($this->fieldTagService->getTaggedFieldDefinitionsByEntity($entity) as $definition) {
      $field_name = $definition->getName();
      if (!$entity->hasField($field_name)) {
        continue;
      }
      $list = $entity->get($field_name);
      $stated = [];
      foreach ($list as $delta => $item) {
        $tags = Reconciler::statedTags($item);
        if ($tags !== NULL) {
          $stated[$delta] = (string) $tags;
        }
      }
      // Until drush updb has run, tags aren't saved.
      if (!$stated || !$this->fieldTagService->isConverted()) {
        continue;
      }
      $stored = $this->fieldTagService->readFieldTagsByItem($entity, $field_name);
      if ($stored === NULL) {
        continue;
      }
      $may_change = Reconciler::mayChangeStoredTags($list);
      foreach ($stated as $delta => $tags) {
        $current = isset($stored[$delta]) ? (string) Tags::create($stored[$delta]->getValue()) : '';
        if ($tags !== $current && ($may_change || !isset($stored[$delta]))) {
          return TRUE;
        }
      }
    }

    return FALSE;
  }

}
