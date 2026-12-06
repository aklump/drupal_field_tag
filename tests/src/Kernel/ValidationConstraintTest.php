<?php

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\node\Entity\Node;

/**
 * A validation rule from hook_field_tag_validation_rules() runs on a real
 * entity.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\Plugin\Validation\Constraint\FieldTagConstraintValidator
 * @uses \Drupal\field_tag\Plugin\Validation\Constraint\FieldTagConstraint
 * @uses \Drupal\field_tag\Service\ValidationService
 * @uses \Drupal\field_tag\Rule\Rule
 * @uses \Drupal\field_tag\Rule\CheckRequirements
 * @uses \Drupal\field_tag\FieldTagService
 * @uses \Drupal\field_tag\Tags
 * @uses \Drupal\field_tag\ItemKey
 * @uses \Drupal\field_tag\Entity\FieldTag
 */
class ValidationConstraintTest extends FieldTagKernelTestBase {

  protected static $modules = ['field_tag_test'];

  private function article(array $tags): Node {
    $items = [];
    foreach ($tags as $i => $tag) {
      $items[] = ['target_id' => $this->targets[$i]->id(), 'field_tag' => $tag];
    }

    return Node::create(['type' => 'article', 'title' => 'V', 'field_related' => $items]);
  }

  public function testOneHeroPasses(): void {
    $this->assertCount(0, $this->article(['hero', 'thumb'])->validate());
  }

  public function testTwoHeroesViolateTheMaximum(): void {
    $violations = $this->article(['hero', 'hero, thumb'])->validate();

    $this->assertCount(1, $violations);
    $this->assertStringContainsString('hero', (string) $violations->get(0)->getMessage());
  }

}
