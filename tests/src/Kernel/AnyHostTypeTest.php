<?php

declare(strict_types=1);

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\entity_test\Entity\EntityTest;
use Drupal\paragraphs\Entity\Paragraph;

/**
 * Any content entity type can host tags once one of its fields is tagged.
 *
 * Here the host is entity_test, standing in for types such as
 * commerce_product or group.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\FieldTagService
 * @uses \Drupal\field_tag\Conversion\Converter
 * @uses \Drupal\field_tag\Conversion\ConversionReport
 * @uses \Drupal\field_tag\ItemKey
 * @uses \Drupal\field_tag\Helpers\EntityUpdate
 * @uses \Drupal\field_tag\Storage\Reconciler
 * @uses \Drupal\field_tag\Entity\FieldTag
 * @uses \Drupal\field_tag\Tags
 * @uses \Drupal\field_tag\Event\TagEvent
 * @uses \Drupal\field_tag\Storage\FieldTagStorageSchema
 * @uses \Drupal\field_tag\Plugin\Validation\Constraint\FieldTagConstraint
 * @uses \Drupal\field_tag\Plugin\Validation\Constraint\FieldTagConstraintValidator
 */
class AnyHostTypeTest extends FieldTagKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'file',
    'node',
    'entity_reference_revisions',
    'paragraphs',
    'entity_test',
    'field_tag',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('entity_test');
    $this->addField('entity_test', 'entity_test', 'field_help_copy', 'entity_reference_revisions', ['target_type' => 'paragraph'], TRUE);
    $this->addField('entity_test', 'entity_test', 'field_plain', 'string', [], FALSE);
  }

  /**
   * Create and save an entity_test whose field_help_copy holds paragraphs.
   *
   * @param string[] $tags
   *   One field_tag value per paragraph item.
   *
   * @return array
   *   [the host entity, its paragraphs in order].
   */
  private function createHost(array $tags): array {
    $paragraphs = [];
    $items = [];
    foreach ($tags as $tag) {
      $paragraph = $this->createParagraph('copy');
      $paragraphs[] = $paragraph;
      $items[] = [
        'target_id' => $paragraph->id(),
        'target_revision_id' => $paragraph->getRevisionId(),
        'field_tag' => $tag,
      ];
    }
    $host = EntityTest::create(['name' => 'Host', 'field_help_copy' => $items]);
    $host->save();

    return [$host, $paragraphs];
  }

  public function testTheEntityTypeOfATaggedFieldIsTaggable(): void {
    $this->assertContains('entity_test', $this->container->get('field_tag')->getTaggableEntityTypeIds());
  }

  public function testTagsOnAnotherEntityTypeAreSavedAndAttachedOnLoad(): void {
    [$host] = $this->createHost(['awards', 'submission.start, authenticated']);

    $loaded = $this->reload($host);

    $this->assertTrue($loaded->get('field_help_copy')->get(0)->fieldTag->hasTag('awards'));
    $this->assertSame('submission.start,authenticated', $loaded->get('field_help_copy')->get(1)->fieldTag->getValue());
  }

  public function testAParagraphHostedByAnotherEntityTypeGetsItsTags(): void {
    [, $paragraphs] = $this->createHost(['awards', 'submission.start']);

    $paragraph = Paragraph::load($paragraphs[1]->id());
    $field_tags = $this->container->get('field_tag')->getFieldTagsByParagraph($paragraph);

    $this->assertCount(1, $field_tags);
    $this->assertSame('submission.start', $field_tags[0]->getValue());
  }

  public function testConversionKeepsRowsOnAnotherEntityType(): void {
    [$host, $paragraphs] = $this->createHost(['', '']);
    $this->container->get('database')->insert('field_tag')->fields([
      'parent_entity' => 'entity_test',
      'parent_id' => $host->id(),
      'field_name' => 'field_help_copy',
      'delta' => 1,
      'tag' => 'awards',
      'deleted' => 0,
      'changed' => 0,
      'item_key' => NULL,
      'occurrence' => 0,
    ])->execute();

    $report = $this->container->get('field_tag.converter')->convert();

    $this->assertSame(0, $report->removedUntaggedField);
    $by_delta = $this->container->get('field_tag')->getFieldTagsByItem($this->reload($host), 'field_help_copy');
    $this->assertSame('awards', $by_delta[1]->getValue());
    $this->assertSame((string) $paragraphs[1]->id(), $by_delta[1]->get('item_key')->value);
  }

  public function testTaggingAFieldAddsTheValidationConstraintToItsEntityType(): void {
    $constraints = $this->container->get('entity_type.manager')
      ->getDefinition('entity_test')
      ->getConstraints();

    $this->assertArrayHasKey('FieldTagFieldTag', $constraints);
  }

  public function testAnEntityTypeWithNoTaggedFieldIsNotTaggable(): void {
    $this->assertNotContains('user', $this->container->get('field_tag')->getTaggableEntityTypeIds());
  }

}
