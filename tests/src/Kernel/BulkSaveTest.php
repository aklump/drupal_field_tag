<?php

declare(strict_types=1);

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\file\Entity\File;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\Tests\field_tag\Kernel\Legacy\FieldStorageHandler040;

/**
 * Bulk saves by code that knows nothing about tags leave every tag alone.
 *
 * Recreates July 12, 2023, when a bulk save on a site running 0.4.0 lost tags.
 * The same scenarios run against the 0.4.0 logic to prove they'd catch it.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\Storage\Reconciler
 */
class BulkSaveTest extends FieldTagKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['image'];

  /**
   * The IDs of the tagged nodes.
   *
   * @var int[]
   */
  private array $nids = [];

  /**
   * Create six nodes, each with tagged references, paragraphs, images, lines.
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    $this->addField('node', 'article', 'field_images', 'image', ['target_type' => 'file'], TRUE);
    for ($n = 0; $n < 6; $n++) {
      $values = ['type' => 'article', 'title' => "Bulk $n"];
      foreach (['alpha', '', 'beta,gamma', 'delta'] as $i => $tag) {
        $uri = "public://bulk-$n-$i.png";
        copy($this->root . '/core/misc/druplicon.png', $uri);
        $file = File::create(['uri' => $uri, 'status' => 1]);
        $file->save();
        $values['field_images'][] = ['target_id' => $file->id(), 'field_tag' => $tag];
        $values['field_related'][] = ['target_id' => $this->targets[$i]->id(), 'field_tag' => $tag];
        $values['field_copy'][] = ['entity' => $this->createParagraph("$n $i"), 'field_tag' => $tag];
        $values['field_lines'][] = ['value' => "Line $i", 'field_tag' => $tag];
      }
      $node = Node::create($values);
      $node->save();
      $this->nids[] = (int) $node->id();
    }
    $this->assertCount(6 * 4 * 3, $this->table(), 'Every tag was stored to begin with.');
  }

  /**
   * Read the whole field_tag table, except the time each row changed.
   *
   * @return array
   *   The rows, in ID order.
   */
  private function table(): array {
    return $this->container->get('database')
      ->query('SELECT id, parent_entity, parent_id, field_name, delta, item_key, occurrence, tag, deleted FROM {field_tag} ORDER BY id')
      ->fetchAll(\PDO::FETCH_ASSOC);
  }

  /**
   * Remove every loaded tag from a node's items, as 0.4.0 left them on load.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node to change in memory.
   */
  private function forgetTags(NodeInterface $node): void {
    foreach (['field_related', 'field_copy', 'field_images', 'field_lines'] as $field_name) {
      foreach ($node->get($field_name) as $item) {
        unset($item->fieldTag);
      }
    }
  }

  /**
   * Store a field's tags the way 0.4.0's field_tag_entity_update() did.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface $list
   *   The field being saved.
   */
  private function saveWith040(FieldItemListInterface $list): void {
    foreach ((new FieldStorageHandler040())->getStorageActions($list) as $action) {
      if ($action['action'] === FieldStorageHandler040::ACTION_DELETE) {
        // 0.4.0 also called delete() on rows it had never stored.
        if (!$action['fieldTag']->isNew()) {
          $action['fieldTag']->delete();
        }
      }
      elseif ($action['action'] === FieldStorageHandler040::ACTION_SAVE) {
        $action['fieldTag']->save();
      }
    }
  }

  /**
   * How the bulk save loads its nodes.
   *
   * @return array
   *   [reset the cache between rounds, forget the loaded tags].
   */
  public static function dataProviderForBulkSaves(): array {
    return [
      'cached' => [FALSE, FALSE],
      'fresh each round' => [TRUE, FALSE],
      'cached, tags not loaded' => [FALSE, TRUE],
      'fresh each round, tags not loaded' => [TRUE, TRUE],
    ];
  }

  /**
   * Saving all nodes three times changes no row.
   *
   * @param bool $reset
   *   Whether to load from the database each round.
   * @param bool $forget
   *   Whether the nodes are saved without their tags loaded.
   *
   * @dataProvider dataProviderForBulkSaves
   */
  public function testBulkSavesKeepEveryTag(bool $reset, bool $forget): void {
    $before = $this->table();
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    for ($round = 0; $round < 3; $round++) {
      if ($reset) {
        $storage->resetCache();
      }
      foreach ($storage->loadMultiple($this->nids) as $node) {
        if ($forget) {
          $this->forgetTags($node);
        }
        $node->setTitle("Round $round")->save();
      }
    }
    $this->assertSame($before, $this->table());
  }

  /**
   * The 0.4.0 logic loses every tag when tags aren't loaded: the 2023 fault.
   */
  public function test040LosesEveryTagWhenTagsAreNotLoaded(): void {
    foreach (Node::loadMultiple($this->nids) as $node) {
      $this->forgetTags($node);
      foreach (['field_related', 'field_copy', 'field_images', 'field_lines'] as $field_name) {
        $this->saveWith040($node->get($field_name));
      }
    }
    $this->assertSame([], $this->table());
  }

  /**
   * With tags loaded, the 0.4.0 logic deletes nothing but duplicates a row.
   *
   * So the loss above comes from tags not being loaded. The duplicate explains
   * GOP's doubled rows: 0.4.0 took the items past the number of stored rows
   * for new ones, so with one untagged item it stored the last item again.
   */
  public function test040DuplicatesARowWhenTagsAreLoaded(): void {
    $node = Node::load($this->nids[0]);
    $actions = (new FieldStorageHandler040())->getStorageActions($node->get('field_related'));

    $of_stored = array_filter($actions, fn(array $action) => !$action['fieldTag']->isNew());
    $this->assertSame([0, 0, 0], array_column($of_stored, 'action'), 'The three stored rows are left alone.');
    $added = array_values(array_filter($actions, fn(array $action) => $action['fieldTag']->isNew()));
    $this->assertCount(1, $added);
    $this->assertSame(FieldStorageHandler040::ACTION_SAVE, $added[0]['action']);
    $this->assertSame('delta', $added[0]['fieldTag']->getValue());
  }

  /**
   * Code that states one item's tag costs 0.4.0 the others; 1.0 keeps them.
   *
   * One way that only some of a field's tags could be lost.
   */
  public function testStatingOneTagKeepsTheOthers(): void {
    $node = Node::load($this->nids[0]);
    $this->forgetTags($node);
    $node->get('field_related')->get(0)->field_tag = 'alpha';
    $rows_before = $this->tagsByTarget($node, 'field_related');
    $node->save();
    $this->assertSame($rows_before, $this->tagsByTarget($node, 'field_related'));

    $node = $this->reload($node);
    $this->forgetTags($node);
    $node->get('field_related')->get(0)->field_tag = 'alpha';
    $this->saveWith040($node->get('field_related'));
    $this->assertSame([$this->t(0) . '|0' => 'alpha'], $this->tagsByTarget($node, 'field_related'));
  }

}
