<?php

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\node\Entity\Node;

/**
 * Position-keyed rows from field_tag < 1.0 are keyed to their items.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\Conversion\Converter
 * @covers \Drupal\field_tag\Conversion\ConversionReport
 * @uses \Drupal\field_tag\ItemKey
 * @uses \Drupal\field_tag\Helpers\EntityUpdate
 * @uses \Drupal\field_tag\Storage\Reconciler
 * @uses \Drupal\field_tag\FieldTagService
 * @uses \Drupal\field_tag\Entity\FieldTag
 * @uses \Drupal\field_tag\Tags
 * @uses \Drupal\field_tag\Event\TagEvent
 * @uses \Drupal\field_tag\Storage\FieldTagStorageSchema
 */
class ConversionTest extends FieldTagKernelTestBase {

  private Node $node;

  protected function setUp(): void {
    parent::setUp();
    $this->node = Node::create([
      'type' => 'article',
      'title' => 'Legacy',
      'field_related' => [
        ['target_id' => $this->targets[2]->id()],
        ['target_id' => $this->targets[0]->id()],
        ['target_id' => $this->targets[1]->id()],
      ],
      'field_untagged' => [['target_id' => $this->targets[3]->id()]],
    ]);
    $this->node->save();

    // Rows as field_tag 0.x wrote them: by delta, no item_key.
    $this->legacy('field_related', 0, 'hero');
    $this->legacy('field_related', 0, 'banner');
    $this->legacy('field_related', 1, 'thumb');
    $this->legacy('field_related', 1, 'thumb');
    $this->legacy('field_related', 2, '#standards,collapse');
    $this->legacy('field_related', 2, '#standards, collapse');
    $this->legacy('field_related', 7, 'past the end');
    $this->legacy('field_untagged', 0, 'not tagged any more');
    $this->legacy('field_related', 0, 'gone', 99999);
  }

  private function legacy(string $field_name, int $delta, string $tag, ?int $parent_id = NULL): void {
    $this->container->get('database')->insert('field_tag')->fields([
      'parent_entity' => 'node',
      'parent_id' => $parent_id ?? $this->node->id(),
      'field_name' => $field_name,
      'delta' => $delta,
      'tag' => $tag,
      'deleted' => 0,
      'changed' => 0,
      'item_key' => NULL,
      'occurrence' => 0,
    ])->execute();
  }

  private function converter() {
    return $this->container->get('field_tag.converter');
  }

  public function testDryRunReportsEverythingAndChangesNothing(): void {
    $before = $this->container->get('database')->query('SELECT * FROM {field_tag} ORDER BY id')->fetchAll();

    $report = $this->converter()->dryRun();

    $this->assertEquals($before, $this->container->get('database')->query('SELECT * FROM {field_tag} ORDER BY id')->fetchAll());
    $this->assertSame(2, $report->parents);
    $this->assertSame(3, $report->converted);
    $this->assertSame(2, $report->duplicatesSame);
    $this->assertSame(1, $report->duplicatesDiffering);
    $this->assertSame(3, $report->removedDuplicates);
    $this->assertSame(1, $report->removedPastItems);
    $this->assertSame(1, $report->removedUntaggedField);
    $this->assertSame(1, $report->removedOrphan);
    $this->assertStringContainsString('kept newest "banner" over', (string) $report);
  }

  public function testConversionKeysEachTagToTheItemAtItsPositionToday(): void {
    $this->converter()->convert();

    $this->assertSame(0, $this->converter()->countRemaining());
    $this->assertSame([
      $this->t(0) . '|0' => 'thumb',
      $this->t(1) . '|0' => '#standards,collapse',
      $this->t(2) . '|0' => 'banner',
    ], $this->tagsByTarget($this->node, 'field_related'));
    $this->assertSame([], $this->tagsByTarget($this->node, 'field_untagged'));
    $this->assertSame(0, (int) $this->container->get('database')
      ->query('SELECT COUNT(*) FROM {field_tag} WHERE parent_id = 99999')->fetchField());
  }

  public function testConvertedTagsFollowTheirItemsOnTheNextSave(): void {
    $this->converter()->convert();
    $node = $this->reload($this->node);
    $node->set('field_related', [
      ['target_id' => $this->targets[0]->id()],
      ['target_id' => $this->targets[1]->id()],
      ['target_id' => $this->targets[2]->id()],
    ]);
    $node->save();

    $by_delta = $this->container->get('field_tag')->getFieldTagsByItem($this->reload($node), 'field_related');
    $this->assertSame('thumb', $by_delta[0]->getValue());
    $this->assertSame('#standards,collapse', $by_delta[1]->getValue());
    $this->assertSame('banner', $by_delta[2]->getValue());
  }

  public function testBatchesOfParentsFinishTheJob(): void {
    $report = $this->converter()->convert(FALSE, 1);
    $this->assertSame(1, $report->parents);
    $this->assertGreaterThan(0, $this->converter()->countRemaining());
    $this->converter()->convert(FALSE, 1, $report);
    $this->assertSame(0, $this->converter()->countRemaining());
  }

}
