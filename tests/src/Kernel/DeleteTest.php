<?php

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field_tag\Event\FieldTagEvents;
use Drupal\field_tag\Event\TagEvent;

/**
 * Deleting a parent removes its tags; deleting a field flags them.
 *
 * @group field_tag
 * @covers \field_tag_entity_delete
 * @covers \field_tag_field_storage_config_delete
 * @uses \Drupal\field_tag\FieldTagService
 * @uses \Drupal\field_tag\ItemKey
 * @uses \Drupal\field_tag\Helpers\EntityUpdate
 * @uses \Drupal\field_tag\Storage\Reconciler
 * @uses \Drupal\field_tag\Entity\FieldTag
 * @uses \Drupal\field_tag\Tags
 * @uses \Drupal\field_tag\Event\TagEvent
 * @uses \Drupal\field_tag\Storage\FieldTagStorageSchema
 */
class DeleteTest extends FieldTagKernelTestBase {

  public function testDeletingTheParentRemovesItsRowsAndFiresOneEventEach(): void {
    $node = $this->createArticle(['alpha', '', 'beta']);
    $removed = [];
    $this->container->get('event_dispatcher')->addListener(FieldTagEvents::TAG_REMOVED, function (TagEvent $event) use (&$removed) {
      $removed[] = $event->getFieldTag()->getValue();
    });

    $node->delete();

    $this->assertSame([], $this->storedRows($node, 'field_related'));
    sort($removed);
    $this->assertSame(['alpha', 'beta'], $removed);
  }

  public function testDeletingTheFieldFlagsItsRowsAndTheyNoLongerAttach(): void {
    $node = $this->createArticle(['alpha']);
    $node->set('field_lines', [['value' => 'x', 'field_tag' => 'line']]);
    $node->save();

    FieldStorageConfig::loadByName('node', 'field_lines')->delete();

    $flags = $this->container->get('database')
      ->query("SELECT deleted FROM {field_tag} WHERE field_name = 'field_lines'")
      ->fetchCol();
    $this->assertSame(['1'], $flags);
    $this->assertSame([], $this->container->get('field_tag')->getAllFieldTagsByParent($node, 'field_lines'));
    $this->assertSame('alpha', $this->reload($node)->get('field_related')->get(0)->fieldTag->getValue());
  }

  public function testDeletingAFieldOfTheSameNameAgainReplacesTheOldFlaggedRows(): void {
    $node = $this->createArticle([]);
    $node->set('field_lines', [['value' => 'x', 'field_tag' => 'first']]);
    $node->save();
    FieldStorageConfig::loadByName('node', 'field_lines')->delete();

    $this->addField('node', 'article', 'field_lines', 'string', [], TRUE);
    $node = $this->reload($node);
    $node->set('field_lines', [['value' => 'x', 'field_tag' => 'second']]);
    $node->save();
    FieldStorageConfig::loadByName('node', 'field_lines')->delete();

    $tags = $this->container->get('database')
      ->query("SELECT tag FROM {field_tag} WHERE field_name = 'field_lines'")
      ->fetchCol();
    $this->assertSame(['second'], $tags);
  }

}
