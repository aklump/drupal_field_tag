<?php

namespace Drupal\Tests\field_tag\Kernel;

/**
 * Tags written with an entity can be read back after a fresh load.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\Helpers\EntityUpdate
 * @uses \Drupal\field_tag\FieldTagService
 * @uses \Drupal\field_tag\FieldStorageHandler
 * @uses \Drupal\field_tag\Entity\FieldTag
 * @uses \Drupal\field_tag\Tags
 * @uses \Drupal\field_tag\Helpers\Dedupe
 * @uses \Drupal\field_tag\Helpers\Compare
 * @uses \Drupal\field_tag\Helpers\GetComparisonValue
 * @uses \Drupal\field_tag\Event\TagEvent
 */
class FieldTagRoundTripTest extends FieldTagKernelTestBase {

  public function testTagsSavedOnCreateCanBeReadAfterReload(): void {
    $node = $this->createArticle(['alpha', 'beta, gamma']);

    $this->assertSame([
      ['delta' => '0', 'tag' => 'alpha'],
      ['delta' => '1', 'tag' => 'beta,gamma'],
    ], $this->storedRows($node, 'field_related'));

    $node = $this->reload($node);
    $service = $this->container->get('field_tag')->attachTags($node);
    $this->assertCount(1, $service->getItemsTaggedBy('alpha', 'field_related'));
    $this->assertSame([1], array_keys($service->getItemsTaggedBy('gamma', 'field_related')));
  }

}
