<?php

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;

/**
 * Tags on a paragraphs field belong to the paragraph, wherever it moves.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\FieldTagService::getFieldTagsByParagraph
 * @covers \Drupal\field_tag\Storage\Reconciler
 * @uses \Drupal\field_tag\ItemKey
 * @uses \Drupal\field_tag\Helpers\EntityUpdate
 * @uses \Drupal\field_tag\FieldTagService
 * @uses \Drupal\field_tag\Entity\FieldTag
 * @uses \Drupal\field_tag\Tags
 * @uses \Drupal\field_tag\Event\TagEvent
 * @uses \Drupal\field_tag\Storage\FieldTagStorageSchema
 */
class ParagraphHostTest extends FieldTagKernelTestBase {

  /**
   * @var \Drupal\paragraphs\Entity\Paragraph[]
   */
  private array $paragraphs = [];

  private function createHost(array $tags): NodeInterface {
    $items = [];
    foreach ($tags as $i => $tag) {
      $this->paragraphs[$i] = $this->createParagraph("P$i");
      $items[] = ['entity' => $this->paragraphs[$i], 'field_tag' => $tag];
    }
    $node = Node::create(['type' => 'article', 'title' => 'Host', 'field_copy' => $items]);
    $node->save();

    return $node;
  }

  /**
   * Point field_copy at the given paragraphs, in order, without stating tags.
   */
  private function setCopy(NodeInterface $node, array $indexes): void {
    $node->set('field_copy', array_map(fn($i) => ['entity' => $this->paragraphs[$i]], $indexes));
    $node->save();
  }

  /**
   * The tag of a paragraph, as the GOP theme reads it.
   */
  private function tagOf(int $index): string {
    $paragraph = $this->reload($this->paragraphs[$index]);
    $tags = $this->container->get('field_tag')->getFieldTagsByParagraph($paragraph);

    return $tags ? $tags[0]->getValue() : '';
  }

  public function testMovedParagraphsKeepTheirTags(): void {
    $node = $this->createHost(['hidden', '', 'sidebar']);
    $this->setCopy($this->reload($node), [2, 0, 1]);

    $this->assertSame('hidden', $this->tagOf(0));
    $this->assertSame('', $this->tagOf(1));
    $this->assertSame('sidebar', $this->tagOf(2));
  }

  public function testRemovedParagraphTakesItsTagsAndTheOthersStay(): void {
    $node = $this->createHost(['hidden', 'collapse', 'sidebar']);
    $this->setCopy($this->reload($node), [1, 2]);

    $this->assertSame([
      $this->paragraphs[1]->id() . '|0' => 'collapse',
      $this->paragraphs[2]->id() . '|0' => 'sidebar',
    ], $this->tagsByTarget($node, 'field_copy'));
  }

  public function testNewParagraphInsertedBeforeOthersDoesNotShiftTheirTags(): void {
    $node = $this->createHost(['hidden', 'sidebar']);
    $node = $this->reload($node);
    $this->paragraphs[2] = $this->createParagraph('P2');
    $node->set('field_copy', [
      ['entity' => $this->paragraphs[2], 'field_tag' => 'new'],
      ['entity' => $this->paragraphs[0]],
      ['entity' => $this->paragraphs[1]],
    ]);
    $node->save();

    $this->assertSame('new', $this->tagOf(2));
    $this->assertSame('hidden', $this->tagOf(0));
    $this->assertSame('sidebar', $this->tagOf(1));
  }

  public function testRevertingToAnOlderRevisionKeepsTagsOnTheSameParagraphs(): void {
    $node = $this->createHost(['hidden', 'collapse', 'sidebar']);
    $first_revision_id = $node->getRevisionId();
    $node = $this->reload($node);
    $node->setNewRevision(TRUE);
    $this->setCopy($node, [2, 0, 1]);

    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $old = $storage->loadRevision($first_revision_id);
    $old->setNewRevision(TRUE);
    $old->isDefaultRevision(TRUE);
    $old->save();

    $this->assertSame('hidden', $this->tagOf(0));
    $this->assertSame('collapse', $this->tagOf(1));
    $this->assertSame('sidebar', $this->tagOf(2));
  }

}
