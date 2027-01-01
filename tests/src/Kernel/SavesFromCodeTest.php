<?php

declare(strict_types=1);

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\field_tag\Helpers\EntityUpdate;

/**
 * Tags survive the ways custom code saves nodes.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\Helpers\EntityUpdate
 * @covers \Drupal\field_tag\Storage\Reconciler
 */
class SavesFromCodeTest extends FieldTagKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['field_tag_fault_test'];

  /**
   * The tags of createArticle(['alpha', 'beta']).
   *
   * @return string[]
   *   As ::tagsByTarget() returns them.
   */
  private function alphaBeta(): array {
    return [$this->t(0) . '|0' => 'alpha', $this->t(1) . '|0' => 'beta'];
  }

  /**
   * Setting a field to the targets it already has keeps their tags.
   */
  public function testSettingTheSameTargetsAgainKeepsTags(): void {
    $node = $this->reload($this->createArticle(['alpha', 'beta']));
    $node->set('field_related', [$this->targets[0]->id(), $this->targets[1]->id()])->save();
    $this->assertSame($this->alphaBeta(), $this->tagsByTarget($node, 'field_related'));

    $node->set('field_related', $this->reload($node)->get('field_related')->getValue())->save();
    $this->assertSame($this->alphaBeta(), $this->tagsByTarget($node, 'field_related'));
  }

  /**
   * Emptying and refilling a field before one save keeps its tags.
   */
  public function testRefillingAFieldBeforeSavingKeepsTags(): void {
    $node = $this->reload($this->createArticle(['alpha', 'beta']));
    $node->set('field_related', []);
    $node->get('field_related')->appendItem(['target_id' => $this->targets[1]->id()]);
    $node->get('field_related')->appendItem(['target_id' => $this->targets[0]->id()]);
    $node->save();
    $this->assertSame($this->alphaBeta(), $this->tagsByTarget($node, 'field_related'));
  }

  /**
   * Saving a field while it is empty deletes its tags, by design.
   */
  public function testSavingAFieldWhileEmptyDeletesItsTagsForGood(): void {
    $node = $this->reload($this->createArticle(['alpha', 'beta']));
    $node->set('field_related', [])->save();
    $node->set('field_related', [$this->targets[0]->id(), $this->targets[1]->id()])->save();
    $this->assertSame([], $this->tagsByTarget($node, 'field_related'));
  }

  /**
   * Cloning a node leaves the original's tags alone; the clone has none.
   */
  public function testCloningLeavesTheOriginalsTags(): void {
    $node = $this->reload($this->createArticle(['alpha', 'beta']));
    $clone = $node->createDuplicate();
    $clone->save();
    $this->assertSame($this->alphaBeta(), $this->tagsByTarget($node, 'field_related'));
    $this->assertSame([], $this->tagsByTarget($clone, 'field_related'));

    $clone->delete();
    $this->assertSame($this->alphaBeta(), $this->tagsByTarget($node, 'field_related'));
  }

  /**
   * Saving a tagged node from another entity's presave keeps its tags.
   */
  public function testSavingInsideAnotherEntitysPresaveKeepsTags(): void {
    $inner = $this->createArticle(['alpha', 'beta']);
    $outer = $this->reload($this->createArticle(['alpha', 'beta']));
    $this->container->get('state')->set('field_tag_fault_test.save_in_presave', ['Outer', $inner->id()]);
    $outer->setTitle('Outer')->save();

    $this->assertSame($this->alphaBeta(), $this->tagsByTarget($inner, 'field_related'));
    $this->assertSame($this->alphaBeta(), $this->tagsByTarget($outer, 'field_related'));
  }

  /**
   * Storing one tag without saving the node changes only that tag.
   *
   * GOP's restore_field_tags update works this way.
   */
  public function testStoringTagsWithoutSavingTheNode(): void {
    $node = $this->reload($this->createArticle(['alpha', 'beta', '']));
    $node->get('field_related')->get(2)->field_tag = 'restored';
    (new EntityUpdate())($node);
    $expected = $this->alphaBeta() + [$this->t(2) . '|0' => 'restored'];
    $this->assertSame($expected, $this->tagsByTarget($node, 'field_related'));

    $this->reload($node)->save();
    $this->assertSame($expected, $this->tagsByTarget($node, 'field_related'));
  }

  /**
   * Text and link items have no ID, so code that inserts one shifts the tags.
   *
   * By design, and documented: such items are keyed by position. The edit form
   * isn't affected, because it states every item's tag.
   */
  public function testCodeInsertingAnItemWithoutATargetLeavesTagsByPosition(): void {
    $node = $this->createArticle([]);
    $node->set('field_lines', [['value' => 'one', 'field_tag' => 'first'], ['value' => 'two']])->save();
    $node = $this->reload($node);
    $node->set('field_lines', ['new', 'one', 'two'])->save();
    $this->assertSame(['#0|0' => 'first'], $this->tagsByTarget($node, 'field_lines'));
  }

}
