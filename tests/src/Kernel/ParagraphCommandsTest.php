<?php

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\ParagraphsType;

/**
 * "add <bundle> before|after" tags create paragraphs beside their item.
 *
 * @group field_tag
 * @covers \Drupal\field_tag_paragraphs\FieldTagParagraphs
 * @uses \Drupal\field_tag\FieldTagService
 * @uses \Drupal\field_tag\ItemKey
 * @uses \Drupal\field_tag\Helpers\EntityUpdate
 * @uses \Drupal\field_tag\Storage\Reconciler
 * @uses \Drupal\field_tag\Entity\FieldTag
 * @uses \Drupal\field_tag\Tags
 * @uses \Drupal\field_tag\Event\TagEvent
 * @uses \Drupal\field_tag\Storage\FieldTagStorageSchema
 */
class ParagraphCommandsTest extends FieldTagKernelTestBase {

  protected static $modules = [
    'field_tag_paragraphs',
    'field_tag_paragraphs_test',
  ];

  protected function setUp(): void {
    parent::setUp();
    ParagraphsType::create(['id' => 'spacer', 'label' => 'Spacer'])->save();
    ParagraphsType::create(['id' => 'quote', 'label' => 'Quote'])->save();
  }

  /**
   * Save a host whose field_copy has one text paragraph per tag.
   */
  private function saveHost(array $tags): NodeInterface {
    $items = [];
    foreach ($tags as $i => $tag) {
      $items[] = ['entity' => $this->createParagraph("P$i"), 'field_tag' => $tag];
    }
    $node = Node::create(['type' => 'article', 'title' => 'Host', 'field_copy' => $items]);
    $node->save();

    return $node;
  }

  /**
   * Each item of field_copy as "<bundle or body>:<stored tag>".
   */
  private function layout(NodeInterface $node): array {
    $node = $this->reload($node);
    $out = [];
    foreach ($node->get('field_copy') as $item) {
      $paragraph = $item->entity;
      $name = $paragraph->bundle() === 'text' ? $paragraph->get('field_body')->value : $paragraph->bundle();
      $out[] = $name . ':' . ($item->fieldTag ? $item->fieldTag->getValue() : '');
    }

    return $out;
  }

  public function testAddAfterInsertsTheParagraphAndConsumesTheCommand(): void {
    $node = $this->saveHost(['hidden', 'sidebar,add spacer after', 'collapse']);

    $this->assertSame(['P0:hidden', 'P1:sidebar', 'spacer:', 'P2:collapse'], $this->layout($node));
  }

  public function testMultipliedBundlesBefore(): void {
    $node = $this->saveHost(['add spacer*3 before']);

    $this->assertSame(['spacer:', 'spacer:', 'spacer:', 'P0:'], $this->layout($node));
  }

  public function testSeveralBundlesKeepTheirWrittenOrderOnBothSides(): void {
    $node = $this->saveHost(['add spacer+quote before, add quote+spacer after']);

    $this->assertSame(['spacer:', 'quote:', 'P0:', 'quote:', 'spacer:'], $this->layout($node));
  }

  public function testCommandsOnTwoItemsInOneSaveEachActOnTheirOwnItem(): void {
    $node = $this->saveHost(['add spacer after, first', 'middle', 'last, add quote before']);

    $this->assertSame(['P0:first', 'spacer:', 'P1:middle', 'quote:', 'P2:last'], $this->layout($node));
  }

  public function testTheBundleAlterHookMapsCommandNames(): void {
    $node = $this->saveHost(['add container after']);

    $this->assertSame(['P0:', 'spacer:'], $this->layout($node));
  }

  public function testTheNewParagraphCarriesTheCommandDuringItsPresave(): void {
    \Drupal::state()->set('field_tag_paragraphs_test.seen', []);
    $this->saveHost(['add spacer after']);

    // Saved on creation and again with the host; both presaves see it.
    $this->assertSame(['add spacer after'], array_values(array_unique(\Drupal::state()->get('field_tag_paragraphs_test.seen'))));
  }

  public function testAnInvalidBundleCreatesNothingAndKeepsTheCommand(): void {
    $node = $this->saveHost(['add nonsense after', 'keep, add spacer after']);

    $this->assertSame(['P0:add nonsense after', 'P1:keep', 'spacer:'], $this->layout($node));
    $errors = $this->container->get('messenger')->messagesByType('error');
    $this->assertCount(1, $errors);
    $this->assertStringContainsString('nonsense', (string) $errors[0]);
  }

  public function testAPlainResaveCreatesNothing(): void {
    $node = $this->saveHost(['add spacer after']);
    $this->reload($node)->save();

    $this->assertSame(['P0:', 'spacer:'], $this->layout($node));
  }

}
