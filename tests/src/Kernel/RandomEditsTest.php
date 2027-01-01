<?php

declare(strict_types=1);

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\Core\Entity\EntityInterface;

/**
 * Hundreds of random edits leave exactly the tags a simple list predicts.
 *
 * The model is a list of [target index, tag], which knows nothing about item
 * keys or occurrences. A failure names its seed and lists every step so far;
 * add the seed to the data provider to repeat it.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\Storage\Reconciler
 * @covers \Drupal\field_tag\ItemKey
 */
class RandomEditsTest extends FieldTagKernelTestBase {

  /**
   * How many saves each seed makes.
   */
  const STEPS = 250;

  /**
   * Seeds, and whether edits state every tag (as the edit form does).
   *
   * @return array
   *   [seed, state every tag].
   */
  public static function dataProviderForSeeds(): array {
    return [
      'form, seed 1' => [1, TRUE],
      'form, seed 2' => [2, TRUE],
      'code, seed 3' => [3, FALSE],
      'code, seed 4' => [4, FALSE],
    ];
  }

  /**
   * Make random edits, comparing the stored tags with the model after each.
   *
   * @param int $seed
   *   The random seed.
   * @param bool $as_form
   *   TRUE to state every item's tag and allow the same target twice, FALSE to
   *   state only tags that the edit changes. Without stated tags nothing can
   *   tell two items with one target apart, so targets are then unique.
   *
   * @dataProvider dataProviderForSeeds
   */
  public function testRandomEdits(int $seed, bool $as_form): void {
    mt_srand($seed);
    $node = $this->createArticle([]);
    $model = [];
    $log = [];
    for ($step = 0; $step < self::STEPS; $step++) {
      $stated = [];
      // One to three edits per save.
      for ($i = mt_rand(1, 3); $i > 0; $i--) {
        $log[] = "$step: " . $this->edit($model, $stated, !$as_form);
      }
      if (mt_rand(0, 1)) {
        $node = $this->reload($node);
        $log[] = "$step: reload";
      }
      $items = [];
      foreach ($model as [$index, $tag, $uid]) {
        $item = ['target_id' => $this->targets[$index]->id()];
        if ($as_form || isset($stated[$uid])) {
          $item['field_tag'] = $tag;
        }
        $items[] = $item;
      }
      $node->set('field_related', $items);
      $node->save();
      $message = "Seed $seed, step $step:\n" . implode("\n", $log);
      $expected = array_map(fn(array $entry) => [$entry[0], $entry[1]], $model);
      $this->assertSame($expected, $this->readBack($node), $message);

      // Saving again without mentioning tags must change nothing.
      $node = $this->reload($node);
      $node->save();
      $this->assertSame($expected, $this->readBack($node), "Plain save. $message");
      $tagged = count(array_filter(array_column($model, 1)));
      $this->assertCount($tagged, $this->storedRows($node, 'field_related'), "No leftover rows. $message");
    }
  }

  /**
   * Make one random edit to the model.
   *
   * @param array[] $model
   *   The list of [target index, tag, unique ID].
   * @param bool[] $stated
   *   The unique IDs whose tag this save must state.
   * @param bool $unique
   *   Whether a target may appear only once.
   *
   * @return string
   *   What was done.
   */
  private function edit(array &$model, array &$stated, bool $unique): string {
    static $uid = 0;
    $count = count($model);
    $tag = ['', 'a', 'b', 'c,d', 'e'][mt_rand(0, 4)];
    $free = array_values(array_diff(array_keys($this->targets), $unique ? array_column($model, 0) : []));
    $operation = $count === 0 ? 'insert' : ['insert', 'insert', 'remove', 'move', 'tag', 'none'][mt_rand(0, 5)];
    if ($operation === 'insert' && (!$free || $count > 8)) {
      $operation = 'remove';
    }
    $at = $count ? mt_rand(0, $count - 1) : 0;
    switch ($operation) {
      case 'insert':
        $index = $free[mt_rand(0, count($free) - 1)];
        $uid++;
        array_splice($model, $at, 0, [[$index, $tag, $uid]]);
        $stated[$uid] = TRUE;
        return "insert target $index at $at tagged '$tag'";

      case 'remove':
        array_splice($model, $at, 1);
        return "remove $at";

      case 'move':
        $to = mt_rand(0, $count - 1);
        $entry = array_splice($model, $at, 1);
        array_splice($model, $to, 0, $entry);
        return "move $at to $to";

      case 'tag':
        $model[$at][1] = $tag;
        $stated[$model[$at][2]] = TRUE;
        return "tag $at '$tag'";
    }

    return 'no edit';
  }

  /**
   * Read the items and tags as a page would, from a fresh load.
   *
   * @param \Drupal\Core\Entity\EntityInterface $node
   *   The node to read.
   *
   * @return array[]
   *   The list of [target index, tag].
   */
  private function readBack(EntityInterface $node): array {
    $indexes = array_flip(array_map(fn(EntityInterface $target) => $target->id(), $this->targets));
    $found = [];
    foreach ($this->reload($node)->get('field_related') as $item) {
      $found[] = [$indexes[$item->target_id], $item->fieldTag ? $item->fieldTag->getValue() : ''];
    }

    return $found;
  }

}
