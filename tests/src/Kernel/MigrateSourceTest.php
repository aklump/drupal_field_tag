<?php

namespace Drupal\Tests\field_tag\Kernel;

/**
 * The content_entity migrate source carries each item's tags as field_tag.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\Plugin\migrate\source\FieldTagContentEntity
 * @covers \field_tag_migrate_source_info_alter
 * @uses \Drupal\field_tag\FieldTagService
 * @uses \Drupal\field_tag\ItemKey
 * @uses \Drupal\field_tag\Helpers\EntityUpdate
 * @uses \Drupal\field_tag\Storage\Reconciler
 * @uses \Drupal\field_tag\Entity\FieldTag
 * @uses \Drupal\field_tag\Tags
 * @uses \Drupal\field_tag\Event\TagEvent
 * @uses \Drupal\field_tag\Storage\FieldTagStorageSchema
 */
class MigrateSourceTest extends FieldTagKernelTestBase {

  protected static $modules = ['migrate', 'migrate_drupal'];

  public function testSourceRowsCarryTagsOnTheirItems(): void {
    $node = $this->createArticle(['alpha', '', 'gamma']);
    // Reorder without stating tags; the source must follow the items.
    $node = $this->reload($node);
    $node->set('field_related', [
      ['target_id' => $this->targets[2]->id()],
      ['target_id' => $this->targets[0]->id()],
    ]);
    $node->save();
    $this->container->get('plugin.manager.migrate.source')->clearCachedDefinitions();

    $migration = $this->container->get('plugin.manager.migration')->createStubMigration([
      'id' => 'field_tag_source_test',
      'source' => ['plugin' => 'content_entity:node', 'bundle' => 'article'],
      'process' => [],
      'destination' => ['plugin' => 'null'],
    ]);
    $rows = [];
    foreach ($migration->getSourcePlugin() as $row) {
      if ((int) $row->getSourceProperty('nid') === (int) $node->id()) {
        $rows[] = $row;
      }
    }

    $this->assertCount(1, $rows);
    $related = $rows[0]->getSourceProperty('field_related');
    $this->assertSame('gamma', $related[0]['field_tag']);
    $this->assertSame('alpha', $related[1]['field_tag']);
  }

}
