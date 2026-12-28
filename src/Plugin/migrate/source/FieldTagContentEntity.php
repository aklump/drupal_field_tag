<?php

namespace Drupal\field_tag\Plugin\migrate\source;

use Drupal\migrate_drupal\Plugin\migrate\source\ContentEntity;

/**
 * Source plugin to get content entities from the current version of Drupal.
 *
 * This plugin differs from "content_entity:node" in that this plugin attaches
 * field tags to source entities.  It should be used anytime field tags are
 * involved.
 *
 * This is not a true plugin--there is no plugin annotation--as the class is
 * merely swapped out in \field_tag_migrate_source_info_alter() so that the
 * developer doesn't have to do anything special in their migration
 * configurations.
 */
class FieldTagContentEntity extends ContentEntity {

  /**
   * Loads and yields entities, one at a time.
   *
   * @param array $ids
   *   The entity IDs.
   *
   * @return \Generator
   *   An iterable of the loaded entities.
   */
  protected function yieldEntities(array $ids) {
    $storage = $this->entityTypeManager
      ->getStorage($this->entityType->id());
    $field_tag_service = \Drupal::service('field_tag');

    foreach ($ids as $id) {
      /** @var \Drupal\Core\Entity\ContentEntityInterface $entity */
      $entity = $storage->load($id);

      // Put each item's stored tags in its values as "field_tag", so they
      // appear in the source row (toArray() doesn't include fieldTag).
      foreach ($field_tag_service->getTaggedFieldDefinitionsByEntity($entity) as $definition) {
        $field_name = $definition->getName();
        $list = $entity->get($field_name);
        foreach ($field_tag_service->getFieldTagsByItem($entity, $field_name) as $delta => $tag) {
          $list->get($delta)->field_tag = (string) $tag;
        }
      }

      yield $this->toArray($entity);
      if ($this->configuration['include_translations']) {
        foreach ($entity->getTranslationLanguages(FALSE) as $language) {
          yield $this->toArray($entity->getTranslation($language->getId()));
        }
      }
    }
  }

}
