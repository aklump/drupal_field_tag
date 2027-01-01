<?php

declare(strict_types=1);

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\node\NodeInterface;

/**
 * A tag edit updates the node's changed time exactly when a field edit would.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\Helpers\EntityPresave
 */
class ChangedTimeTest extends FieldTagKernelTestBase {

  /**
   * The changed time of the node before each test's save.
   */
  const OLD = 1000000;

  /**
   * A tagged node, last changed long ago.
   */
  private NodeInterface $node;

  /**
   * Create the node.
   */
  protected function setUp(): void {
    parent::setUp();
    $node = $this->createArticle(['alpha', '']);
    $node = $this->reload($node);
    $node->setChangedTime(self::OLD)->save();
    $this->node = $this->reload($node);
    $this->assertSame(self::OLD, (int) $this->node->getChangedTime());
  }

  /**
   * The tag to state on an item, and whether that is a change.
   *
   * @return array
   *   [delta, field_tag value, whether the changed time is updated].
   */
  public static function dataProviderForEdits(): array {
    return [
      'changed' => [0, 'beta', TRUE],
      'cleared' => [0, '', TRUE],
      'added' => [1, 'beta', TRUE],
      'the same tag again' => [0, 'alpha', FALSE],
      'still no tag' => [1, '', FALSE],
      'not mentioned' => [0, NULL, FALSE],
    ];
  }

  /**
   * Only a save that changes a tag updates the changed time.
   *
   * @param int $delta
   *   The item to edit.
   * @param string|null $tag
   *   The value to state, or NULL for a save that doesn't mention tags.
   * @param bool $is_change
   *   Whether the changed time should be updated.
   *
   * @dataProvider dataProviderForEdits
   */
  public function testChangedTime(int $delta, ?string $tag, bool $is_change): void {
    if ($tag !== NULL) {
      $this->node->get('field_related')->get($delta)->field_tag = $tag;
    }
    $this->node->save();
    $expected = $is_change ? $this->container->get('datetime.time')->getRequestTime() : self::OLD;
    $this->assertSame($expected, (int) $this->reload($this->node)->getChangedTime());
  }

  /**
   * A changed time set by hand, as a migration does, is kept.
   */
  public function testAChangedTimeSetByHandIsKept(): void {
    $this->node->get('field_related')->get(0)->field_tag = 'beta';
    $this->node->setChangedTime(self::OLD + 5)->save();
    $this->assertSame(self::OLD + 5, (int) $this->reload($this->node)->getChangedTime());
  }

}
