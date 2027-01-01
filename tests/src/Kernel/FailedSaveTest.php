<?php

declare(strict_types=1);

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\Core\Entity\EntityStorageException;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;

/**
 * A save that fails partway changes neither the node nor any of its tags.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\Storage\Reconciler
 */
class FailedSaveTest extends FieldTagKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['field_tag_fault_test'];

  /**
   * Each fault, and the value it needs.
   *
   * @return array
   *   [state key, state value].
   */
  public static function dataProviderForFaults(): array {
    return [
      'reading' => ['fail_read', TRUE],
      'writing the second tag' => ['fail_write', 'beta2'],
      'deleting the removed item\'s tag' => ['fail_delete', 'gamma'],
      'after all tags are stored' => ['fail_after', TRUE],
    ];
  }

  /**
   * Change every tag and remove an item, with a fault along the way.
   *
   * @param string $fault
   *   The fault to switch on.
   * @param bool|string $value
   *   The value that switches it on.
   *
   * @dataProvider dataProviderForFaults
   */
  public function testAFailedUpdateLeavesTheNodeAndItsTagsAsTheyWere(string $fault, bool|string $value): void {
    $node = $this->createArticle(['alpha', 'beta', 'gamma']);
    $before = $this->tagsByTarget($node, 'field_related');
    $node = $this->reload($node);
    $node->setTitle('Changed');
    $node->set('field_related', [
      ['target_id' => $this->targets[0]->id(), 'field_tag' => 'alpha2'],
      ['target_id' => $this->targets[1]->id(), 'field_tag' => 'beta2'],
    ]);
    $this->container->get('state')->set("field_tag_fault_test.$fault", $value);
    $this->assertSaveFails($node);
    $this->container->get('state')->delete("field_tag_fault_test.$fault");

    $this->assertSame($before, $this->tagsByTarget($node, 'field_related'));
    $node = $this->reload($node);
    $this->assertSame('Tagged', $node->label());
    $this->assertCount(3, $node->get('field_related'));
  }

  /**
   * A new node whose tags can't be written isn't created without them.
   */
  public function testAFailedInsertLeavesNothingBehind(): void {
    $this->container->get('state')->set('field_tag_fault_test.fail_write', 'beta');
    $node = Node::create([
      'type' => 'article',
      'title' => 'Never saved',
      'field_related' => [
        ['target_id' => $this->targets[0]->id(), 'field_tag' => 'alpha'],
        ['target_id' => $this->targets[1]->id(), 'field_tag' => 'beta'],
      ],
    ]);
    $this->assertSaveFails($node);

    $database = $this->container->get('database');
    $this->assertSame(0, (int) $database->query('SELECT COUNT(*) FROM {field_tag}')->fetchField());
    $this->assertSame(0, (int) $database->query("SELECT COUNT(*) FROM {node_field_data} WHERE title = 'Never saved'")->fetchField());
  }

  /**
   * Save a node and expect it to fail loudly.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node to save.
   */
  private function assertSaveFails(NodeInterface $node): void {
    try {
      $node->save();
      $this->fail('The save should have failed.');
    }
    catch (EntityStorageException $exception) {
      $this->assertStringContainsString('Simulated failure', $exception->getMessage());
    }
  }

}
