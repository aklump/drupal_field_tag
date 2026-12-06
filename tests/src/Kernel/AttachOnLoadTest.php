<?php

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\Core\Database\Database;
use Drupal\field_tag\Event\FieldTagEvents;
use Drupal\node\Entity\Node;

/**
 * Loaded entities carry their stored tags without anyone asking.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\FieldTagService::attachToEntities
 * @covers \Drupal\field_tag\FieldTagService::attachTags
 * @covers \Drupal\field_tag\FieldTagService::matchRowsToItems
 * @uses \Drupal\field_tag\FieldTagService
 * @uses \Drupal\field_tag\ItemKey
 * @uses \Drupal\field_tag\Helpers\EntityUpdate
 * @uses \Drupal\field_tag\Storage\Reconciler
 * @uses \Drupal\field_tag\Entity\FieldTag
 * @uses \Drupal\field_tag\Tags
 * @uses \Drupal\field_tag\Event\TagEvent
 * @uses \Drupal\field_tag\Storage\FieldTagStorageSchema
 */
class AttachOnLoadTest extends FieldTagKernelTestBase {

  /**
   * The fieldTag value of each item, keyed by delta; '' for none.
   */
  private function attached($node, string $field_name = 'field_related'): array {
    $values = [];
    foreach ($node->get($field_name) as $delta => $item) {
      $values[$delta] = $item->fieldTag ? $item->fieldTag->getValue() : '';
    }

    return $values;
  }

  /**
   * Count the queries against {field_tag} that $callback runs.
   */
  private function countTagQueries(callable $callback): int {
    $logger = Database::startLog('field_tag_test');
    $callback();
    $count = 0;
    foreach ($logger->get('field_tag_test') as $entry) {
      if (preg_match('/\bfield_tag\b/', $entry['query']) && stripos(ltrim($entry['query']), 'SELECT') === 0) {
        $count++;
      }
    }
    Database::getLog('field_tag_test');

    return $count;
  }

  public function testALoadedEntityCarriesItsTags(): void {
    $node = $this->createArticle(['alpha', '', 'beta, gamma']);

    $loaded = $this->reload($node);

    $this->assertSame(['alpha', '', 'beta,gamma'], $this->attached($loaded));
    $this->assertTrue($loaded->field_tag_attached);
  }

  public function testTheStaticCacheKeepsTheTags(): void {
    $node = $this->createArticle(['alpha']);
    $this->reload($node);

    $again = $this->container->get('entity_type.manager')->getStorage('node')->load($node->id());

    $this->assertSame(['alpha'], $this->attached($again));
  }

  public function testAttachTagsIsANoOpOnALoadedEntity(): void {
    $node = $this->reload($this->createArticle(['alpha', 'beta']));
    $service = $this->container->get('field_tag');

    $queries = $this->countTagQueries(fn() => $service->attachTags($node));

    $this->assertSame(0, $queries);
    $this->assertSame([1], array_keys($service->attachTags($node)->getItemsTaggedBy('beta', 'field_related')));
  }

  public function testOneQueryCoversAWholeLoadMultiple(): void {
    $ids = [];
    foreach (['a', 'b', 'c'] as $tag) {
      $ids[] = $this->createArticle([$tag])->id();
    }
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $storage->resetCache();

    $nodes = [];
    $queries = $this->countTagQueries(function () use ($storage, $ids, &$nodes) {
      $nodes = $storage->loadMultiple($ids);
    });

    // One entity query for the ids, one load of the rows.
    $this->assertLessThanOrEqual(2, $queries);
    $this->assertSame(['a', 'b', 'c'], array_map(fn($n) => $this->attached($n)[0], array_values($nodes)));
  }

  public function testUntaggedBundlesCostNoQuery(): void {
    \Drupal\node\Entity\NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $page = Node::create(['type' => 'page', 'title' => 'Plain']);
    $page->save();
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $storage->resetCache();

    $this->assertSame(0, $this->countTagQueries(fn() => $storage->load($page->id())));
  }

  public function testSavingALoadedEntityChangesNoTags(): void {
    $node = $this->createArticle(['alpha', '', 'gamma']);
    $before = $this->storedRows($node, 'field_related');
    $events = [];
    $dispatcher = $this->container->get('event_dispatcher');
    foreach ([FieldTagEvents::TAG_ADDED, FieldTagEvents::TAG_REMOVED] as $name) {
      $dispatcher->addListener($name, function () use ($name, &$events) {
        $events[] = $name;
      });
    }

    $loaded = $this->reload($node);
    $loaded->save();

    $this->assertSame($before, $this->storedRows($node, 'field_related'));
    $this->assertSame([], $events);
  }

  public function testAfterASaveTheInMemoryEntityShowsWhatWasStored(): void {
    $node = $this->reload($this->createArticle(['alpha', 'beta']));
    $node->set('field_related', [
      ['target_id' => $this->targets[1]->id()],
      ['target_id' => $this->targets[0]->id(), 'field_tag' => ''],
      ['target_id' => $this->targets[2]->id(), 'field_tag' => 'new'],
    ]);
    $node->save();

    $this->assertSame(['beta', '', 'new'], $this->attached($node));
  }

  public function testAnOlderRevisionShowsTheCurrentTagsOfItsItems(): void {
    $node = $this->createArticle(['alpha', 'beta']);
    $first = $node->getRevisionId();
    $node = $this->reload($node);
    $node->setNewRevision(TRUE);
    $node->set('field_related', [
      ['target_id' => $this->targets[1]->id(), 'field_tag' => 'beta, more'],
    ]);
    $node->save();

    $old = $this->container->get('entity_type.manager')->getStorage('node')->loadRevision($first);

    // Tags are not revisioned: the removed item has none, the kept one has
    // its current tags.
    $this->assertSame(['', 'beta,more'], $this->attached($old));
  }

}
