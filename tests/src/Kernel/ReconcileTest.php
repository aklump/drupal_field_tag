<?php

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\field_tag\Event\FieldTagEvents;
use Drupal\field_tag\Event\TagEvent;

/**
 * Saving a parent stores each item's tags against that item.
 *
 * These are the scenarios measured on the GOP dev site before the item-key
 * storage, asserted as the behaviour that must hold now.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\Storage\Reconciler
 * @covers \Drupal\field_tag\ItemKey
 * @uses \Drupal\field_tag\Helpers\EntityUpdate
 * @uses \Drupal\field_tag\FieldTagService
 * @uses \Drupal\field_tag\Entity\FieldTag
 * @uses \Drupal\field_tag\Tags
 * @uses \Drupal\field_tag\Event\TagEvent
 * @uses \Drupal\field_tag\Storage\FieldTagStorageSchema
 */
class ReconcileTest extends FieldTagKernelTestBase {

  /**
   * @var array[] Each is [event name, tag value].
   */
  private array $events = [];

  protected function setUp(): void {
    parent::setUp();
    $dispatcher = $this->container->get('event_dispatcher');
    foreach ([FieldTagEvents::TAG_ADDED, FieldTagEvents::TAG_REMOVED] as $name) {
      $dispatcher->addListener($name, function (TagEvent $event) use ($name) {
        $this->events[] = [$name, $event->getFieldTag()->getValue()];
      });
    }
  }

  /**
   * Set field_related to the given [target index => field_tag or NULL] pairs.
   *
   * NULL leaves out the field_tag key, as code that doesn't mention tags does.
   */
  private function setRelated($node, array $pairs): void {
    $items = [];
    foreach ($pairs as [$index, $tag]) {
      $item = ['target_id' => $this->targets[$index]->id()];
      if ($tag !== NULL) {
        $item['field_tag'] = $tag;
      }
      $items[] = $item;
    }
    $node->set('field_related', $items);
    $node->save();
  }

  public function testTagAddedToUntaggedItemBelowATaggedOneIsSaved(): void {
    $node = $this->createArticle(['alpha', '', 'gamma', '']);
    $node = $this->reload($node);
    $this->setRelated($node, [[0, 'alpha'], [1, 'beta'], [2, 'gamma'], [3, '']]);

    $this->assertSame([
      $this->t(0) . '|0' => 'alpha',
      $this->t(1) . '|0' => 'beta',
      $this->t(2) . '|0' => 'gamma',
    ], $this->tagsByTarget($node, 'field_related'));
  }

  public function testSaveThatDoesNotMentionTagsChangesNothing(): void {
    $node = $this->createArticle(['alpha', '', 'gamma']);
    $before = $this->storedRows($node, 'field_related');
    $this->events = [];

    $this->reload($node)->save();

    $this->assertSame($before, $this->storedRows($node, 'field_related'));
    $this->assertSame([], $this->events);
  }

  public function testReorderedItemsKeepTheirTagsWithoutStatingThem(): void {
    $node = $this->createArticle(['alpha', 'beta', 'gamma']);
    $this->setRelated($this->reload($node), [[2, NULL], [1, NULL], [0, NULL]]);

    $this->assertSame([
      $this->t(0) . '|0' => 'alpha',
      $this->t(1) . '|0' => 'beta',
      $this->t(2) . '|0' => 'gamma',
    ], $this->tagsByTarget($node, 'field_related'));
    // The informational delta follows the item.
    $this->assertSame([
      ['delta' => '0', 'tag' => 'gamma'],
      ['delta' => '1', 'tag' => 'beta'],
      ['delta' => '2', 'tag' => 'alpha'],
    ], $this->storedRows($node, 'field_related'));
  }

  public function testReorderedItemsCarryingTheirTagsAsAFormDoes(): void {
    $node = $this->createArticle(['alpha', 'beta', 'gamma']);
    $this->setRelated($this->reload($node), [[2, 'gamma'], [0, 'alpha'], [1, 'beta']]);

    $this->assertSame([
      $this->t(0) . '|0' => 'alpha',
      $this->t(1) . '|0' => 'beta',
      $this->t(2) . '|0' => 'gamma',
    ], $this->tagsByTarget($node, 'field_related'));
  }

  public function testRemovingAMiddleItemDeletesOnlyItsTags(): void {
    $node = $this->createArticle(['alpha', 'beta', 'gamma']);
    $this->events = [];
    $this->setRelated($this->reload($node), [[0, NULL], [2, NULL]]);

    $this->assertSame([
      $this->t(0) . '|0' => 'alpha',
      $this->t(2) . '|0' => 'gamma',
    ], $this->tagsByTarget($node, 'field_related'));
    $this->assertSame([[FieldTagEvents::TAG_REMOVED, 'beta']], $this->events);
  }

  public function testInsertingAnItemAtTheFrontLeavesTheOthersAlone(): void {
    $node = $this->createArticle(['alpha', 'beta']);
    $this->setRelated($this->reload($node), [[3, 'new'], [0, NULL], [1, NULL]]);

    $this->assertSame([
      $this->t(0) . '|0' => 'alpha',
      $this->t(1) . '|0' => 'beta',
      $this->t(3) . '|0' => 'new',
    ], $this->tagsByTarget($node, 'field_related'));
  }

  public function testAnEmptyStatedValueClearsTheItemsTags(): void {
    $node = $this->createArticle(['alpha', 'beta']);
    $this->events = [];
    $this->setRelated($this->reload($node), [[0, NULL], [1, '']]);

    $this->assertSame([$this->t(0) . '|0' => 'alpha'], $this->tagsByTarget($node, 'field_related'));
    $this->assertSame([[FieldTagEvents::TAG_REMOVED, 'beta']], $this->events);
  }

  public function testTheSameTargetTwiceKeepsTwoTagSets(): void {
    $node = $this->createArticle([]);
    $this->setRelated($node, [[0, 'first'], [1, 'other'], [0, 'second']]);
    $this->setRelated($this->reload($node), [[0, NULL], [0, NULL], [1, NULL]]);

    $this->assertSame([
      $this->t(0) . '|0' => 'first',
      $this->t(0) . '|1' => 'second',
      $this->t(1) . '|0' => 'other',
    ], $this->tagsByTarget($node, 'field_related'));
  }

  public function testAFieldWithoutTargetsKeepsTagsByPosition(): void {
    $node = $this->createArticle([]);
    $node->set('field_lines', [
      ['value' => 'one', 'field_tag' => 'first'],
      ['value' => 'two', 'field_tag' => ''],
      ['value' => 'three', 'field_tag' => 'third'],
    ]);
    $node->save();
    $node = $this->reload($node);
    $node->set('field_lines', [['value' => 'three'], ['value' => 'two'], ['value' => 'one']]);
    $node->save();

    $this->assertSame([
      '#0|0' => 'first',
      '#2|0' => 'third',
    ], $this->tagsByTarget($node, 'field_lines'));
  }

  public function testChangingTagsFiresEventsWithOnlyWhatChanged(): void {
    $node = $this->createArticle(['alpha, beta']);
    $this->assertSame([[FieldTagEvents::TAG_ADDED, 'alpha,beta']], $this->events);
    $this->events = [];

    $this->setRelated($this->reload($node), [[0, 'beta, gamma']]);

    $this->assertSame([
      [FieldTagEvents::TAG_ADDED, 'gamma'],
      [FieldTagEvents::TAG_REMOVED, 'alpha'],
    ], $this->events);
  }

  public function testReadersMatchTagsToTheItemsTheyBelongTo(): void {
    $node = $this->createArticle(['alpha', '', 'gamma']);
    $this->setRelated($this->reload($node), [[2, NULL], [1, NULL], [0, NULL]]);

    $node = $this->reload($node);
    $service = $this->container->get('field_tag');
    $by_delta = $service->getFieldTagsByItem($node, 'field_related');
    $this->assertSame([0, 2], array_keys($by_delta));
    $this->assertSame('gamma', $by_delta[0]->getValue());
    $this->assertSame('alpha', $by_delta[2]->getValue());
    $this->assertSame($this->t(2), $by_delta[0]->getTargetEntity()->id());

    $tagged = $service->attachTags($node)->getItemsTaggedBy('alpha', 'field_related');
    $this->assertSame([2], array_keys($tagged));
  }

  /**
   * The deprecated static loader still finds the tag on the item, until 2.0.0.
   *
   * @group legacy
   */
  public function testLoadByParentFieldFindsTheTagOfTheItem(): void {
    $node = $this->createArticle(['alpha', '', 'gamma']);
    $this->setRelated($this->reload($node), [[2, NULL], [1, NULL], [0, NULL]]);

    $tag = \Drupal\field_tag\Entity\FieldTag::loadByParentField($this->reload($node), 'field_related', 0);

    $this->assertSame('gamma', $tag->getValue());
  }

  public function testTheDatabaseRejectsASecondRowForTheSameItem(): void {
    $node = $this->createArticle(['alpha']);
    $duplicate = \Drupal\field_tag\Entity\FieldTag::createFromTags(\Drupal\field_tag\Tags::create('dup'), $node, 'field_related', 0);

    $this->expectException(\Drupal\Core\Entity\EntityStorageException::class);
    $duplicate->save();
  }

}
