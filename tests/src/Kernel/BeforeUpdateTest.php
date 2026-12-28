<?php

declare(strict_types=1);

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;

/**
 * The 1.0 code runs on a 0.x database until drush updb is run.
 *
 * Between deploying the code and running the updates, the field_tag table has
 * no item_key or occurrence column. Tags must still load, by position as 0.x
 * read them, and saving must leave the stored tags alone.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\FieldTagService
 * @covers \Drupal\field_tag\Helpers\EntityUpdate
 * @uses \Drupal\field_tag\Conversion\Converter
 * @uses \Drupal\field_tag\Conversion\ConversionReport
 * @uses \Drupal\field_tag\ItemKey
 * @uses \Drupal\field_tag\Storage\Reconciler
 * @uses \Drupal\field_tag\Entity\FieldTag
 * @uses \Drupal\field_tag\Tags
 * @uses \Drupal\field_tag\Event\TagEvent
 * @uses \Drupal\field_tag\Storage\FieldTagStorageSchema
 */
class BeforeUpdateTest extends FieldTagKernelTestBase {

  private NodeInterface $node;

  protected function setUp(): void {
    parent::setUp();
    $this->node = Node::create([
      'type' => 'article',
      'title' => 'Legacy',
      'field_related' => [
        ['target_id' => $this->targets[2]->id()],
        ['target_id' => $this->targets[0]->id()],
      ],
    ]);
    $this->node->save();

    // Put the table back the way 0.x left it.
    $manager = $this->container->get('entity.definition_update_manager');
    foreach (['item_key', 'occurrence'] as $name) {
      $manager->uninstallFieldStorageDefinition($manager->getFieldStorageDefinition($name, 'field_tag'));
    }

    foreach (['hero', 'thumb'] as $delta => $tag) {
      $this->container->get('database')->insert('field_tag')->fields([
        'parent_entity' => 'node',
        'parent_id' => $this->node->id(),
        'field_name' => 'field_related',
        'delta' => $delta,
        'tag' => $tag,
        'deleted' => 0,
        'changed' => 0,
      ])->execute();
    }
  }

  /**
   * The stored rows of the fixture node, as delta => tag.
   */
  private function legacyRows(): array {
    return $this->container->get('database')
      ->query('SELECT delta, tag FROM {field_tag} WHERE parent_id = :id ORDER BY delta', [':id' => $this->node->id()])
      ->fetchAllKeyed();
  }

  public function testLoadingAttachesTagsByPosition(): void {
    $loaded = $this->reload($this->node);

    $this->assertSame('hero', $loaded->get('field_related')->get(0)->fieldTag?->getValue());
    $this->assertSame('thumb', $loaded->get('field_related')->get(1)->fieldTag?->getValue());
  }

  public function testAParagraphHostLookupWorks(): void {
    $by_delta = $this->container->get('field_tag')->getFieldTagsByItem($this->reload($this->node), 'field_related');

    $this->assertSame('thumb', $by_delta[1]->getValue());
  }

  public function testSavingLeavesTheStoredTagsAlone(): void {
    $loaded = $this->reload($this->node);
    $loaded->get('field_related')->get(0)->field_tag = 'changed';
    $loaded->save();

    $this->assertSame([0 => 'hero', 1 => 'thumb'], $this->legacyRows());
  }

  public function testTheDryRunReportsWithoutErrors(): void {
    $report = $this->container->get('field_tag.converter')->dryRun();

    $this->assertSame(1, $report->parents);
    $this->assertSame(2, $report->converted);
  }

}
