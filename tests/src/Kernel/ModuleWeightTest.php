<?php

declare(strict_types=1);

namespace Drupal\Tests\field_tag\Kernel;

/**
 * Other modules see the new tags when they respond to a save.
 *
 * @group field_tag
 * @covers ::field_tag_install
 * @covers ::field_tag_update_9004
 */
class ModuleWeightTest extends FieldTagKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['a_field_tag_order_test'];

  /**
   * Load the install file, and sort the modules as a site does.
   */
  protected function setUp(): void {
    parent::setUp();
    $this->container->get('module_handler')->loadInclude('field_tag', 'install');
    module_set_weight('field_tag', 0);
  }

  /**
   * The ways a site gets the weight.
   *
   * @return array
   *   [function name, its arguments].
   */
  public static function dataProviderForWays(): array {
    return [
      'on a new site' => ['field_tag_install', [FALSE]],
      'on an existing site' => ['field_tag_update_9004', []],
    ];
  }

  /**
   * A module that sorts before field_tag still sees the tags being saved.
   *
   * @param string $function
   *   The function that sets the weight; it is loaded in ::setUp().
   * @param array $arguments
   *   Its arguments.
   *
   * @dataProvider dataProviderForWays
   */
  public function testOtherModulesSeeTheNewTags(string $function, array $arguments): void {
    $this->assertSame('old', $this->tagSeenWhileSaving(), 'With equal weights it sees the old tag.');
    $function(...$arguments);
    $this->assertSame('new', $this->tagSeenWhileSaving());
  }

  /**
   * A weight that is already lower is kept.
   */
  public function testALowerWeightIsKept(): void {
    module_set_weight('field_tag', -50);
    field_tag_update_9004();
    $this->assertSame(-50, $this->config('core.extension')->get('module.field_tag'));
  }

  /**
   * Installing from exported configuration leaves the weight to it.
   */
  public function testInstallingFromConfigurationChangesNoWeight(): void {
    field_tag_install(TRUE);
    $this->assertSame(0, $this->config('core.extension')->get('module.field_tag'));
  }

  /**
   * Change a tag from "old" to "new" and report what the other module saw.
   *
   * @return string
   *   The tag stored when the other module's hook_entity_update() ran.
   */
  private function tagSeenWhileSaving(): string {
    $node = $this->reload($this->createArticle(['old']));
    $node->get('field_related')->get(0)->field_tag = 'new';
    $node->save();

    return $this->container->get('state')->get('a_field_tag_order_test.seen')[0];
  }

}
