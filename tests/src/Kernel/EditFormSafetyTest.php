<?php

declare(strict_types=1);

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\node\NodeInterface;

/**
 * An editor who saves the form never loses tags they didn't touch.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\WidgetHandler
 * @covers \Drupal\field_tag\Storage\Reconciler
 */
class EditFormSafetyTest extends FieldTagKernelTestBase {

  use FormTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['field_tag_fault_test'];

  /**
   * A tagged node, last changed long enough ago to notice a newer edit.
   */
  private NodeInterface $node;

  /**
   * Create the form, a tagged node, and an editor who may tag.
   */
  protected function setUp(): void {
    parent::setUp();
    $this->setUpForm();
    $this->logInWith(['access content', 'bypass node access', 'access field tag inputs']);
    $node = $this->createArticle(['alpha', '', 'gamma']);
    $node->set('field_lines', [['value' => 'one', 'field_tag' => 'first'], ['value' => 'two']]);
    $node->setChangedTime($this->container->get('datetime.time')->getRequestTime() - 100);
    $node->save();
    $this->node = $this->reload($node);
  }

  /**
   * Assert that the node still has the tags it was created with.
   */
  private function assertOriginalTags(): void {
    $this->assertSame([
      $this->t(0) . '|0' => 'alpha',
      $this->t(2) . '|0' => 'gamma',
    ], $this->tagsByTarget($this->node, 'field_related'));
    $this->assertSame(['#0|0' => 'first'], $this->tagsByTarget($this->node, 'field_lines'));
  }

  /**
   * Opening and saving the form, with no edits, keeps every tag.
   */
  public function testSavingAnUntouchedFormKeepsTags(): void {
    $input = $this->openForm($this->node);
    $this->assertSame('alpha', $input['field_related'][0]['field_tag']);

    $form_state = $this->submitForm($this->node, $input);

    $this->assertSame([], $form_state->getErrors());
    $this->assertOriginalTags();
  }

  /**
   * An editor without the tagging permission can save without losing tags.
   */
  public function testAnEditorWithoutTheTagPermissionKeepsTags(): void {
    $this->logInWith(['access content', 'bypass node access']);
    $input = $this->openForm($this->node);
    $this->assertArrayNotHasKey('field_tag', $input['field_related'][0]);
    $input['title'][0]['value'] = 'Edited';

    $form_state = $this->submitForm($this->node, $input);

    $this->assertSame([], $form_state->getErrors());
    $this->assertSame('Edited', $this->reload($this->node)->label());
    $this->assertOriginalTags();
  }

  /**
   * Tags that couldn't be read when the form opened aren't cleared by it.
   */
  public function testAFailedReadWhileTheFormOpensDoesNotClearTags(): void {
    $state = $this->container->get('state');
    $state->set('field_tag_fault_test.fail_read', TRUE);
    try {
      $input = $this->openForm($this->node);
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString('Simulated failure', $exception->getMessage());
      // Refusing to open the form is safe: there is nothing to save.
      $input = NULL;
    }
    $state->set('field_tag_fault_test.fail_read', FALSE);

    if ($input !== NULL) {
      $this->submitForm($this->node, $input);
    }

    $this->assertOriginalTags();
  }

  /**
   * A failed read hides the tag inputs and says why.
   */
  public function testAFailedReadHidesTheInputsAndWarnsTheEditor(): void {
    $this->container->get('state')->set('field_tag_fault_test.fail_read', TRUE);
    $input = $this->openForm($this->node);

    $this->assertArrayNotHasKey('field_tag', $input['field_related'][0]);
    $warnings = $this->container->get('messenger')->messagesByType('warning');
    $this->assertStringContainsString('could not be read', (string) $warnings[0]);
  }

  /**
   * Each way a read can fail between opening a form and saving it.
   *
   * @return array
   *   [fail on opening, fail on submitting, the tag expected on item 1].
   */
  public static function dataProviderForBrowserSubmits(): array {
    return [
      'no failure' => [FALSE, FALSE, 'typed'],
      'while opening' => [TRUE, FALSE, NULL],
      'while submitting' => [FALSE, TRUE, 'typed'],
      'both' => [TRUE, TRUE, NULL],
    ];
  }

  /**
   * As a browser submits it, no failed read clears tags or drops typed ones.
   *
   * @param bool $fail_open
   *   Whether reading fails while the form opens.
   * @param bool $fail_submit
   *   Whether reading fails while the submitted form is built.
   * @param string|null $expected
   *   The tag that item 1 should end up with.
   *
   * @dataProvider dataProviderForBrowserSubmits
   */
  public function testABrowserSubmitSurvivesFailedReads(bool $fail_open, bool $fail_submit, ?string $expected): void {
    $state = $this->container->get('state');
    $state->set('field_tag_fault_test.fail_read', $fail_open);
    $input = $this->openForm($this->node);
    if (isset($input['field_related'][1]['field_tag'])) {
      $input['field_related'][1]['field_tag'] = 'typed';
    }
    // Only the form is built with the fault; the save itself reads normally,
    // or it would be rolled back (see FailedSaveTest).
    $state->set('field_tag_fault_test.fail_read', $fail_submit);
    $form_state = $this->submitAsBrowser($this->node, $input, fn() => $state->set('field_tag_fault_test.fail_read', FALSE));

    $this->assertSame([], $form_state->getErrors());
    $this->assertTrue($form_state->isExecuted());
    $this->assertSame(array_filter([
      $this->t(0) . '|0' => 'alpha',
      $this->t(1) . '|0' => $expected,
      $this->t(2) . '|0' => 'gamma',
    ]), $this->tagsByTarget($this->node, 'field_related'));
    $this->assertSame(['#0|0' => 'first'], $this->tagsByTarget($this->node, 'field_lines'));
  }

  /**
   * An editor whose form is out of date is stopped, even by a tag-only edit.
   */
  public function testAnOutdatedFormCannotOverwriteATagEditedInAnotherForm(): void {
    $a_node = clone $this->node;
    $a_input = $this->openForm($a_node);

    $b_input = $a_input;
    $b_input['field_related'][0]['field_tag'] = 'from B';
    $this->assertSame([], $this->submitForm($this->node, $b_input)->getErrors());

    $errors = $this->submitForm($a_node, $a_input)->getErrors();

    $this->assertStringContainsString('has either been modified by another user', implode(' ', $errors));
    $this->assertSame('from B', $this->tagsByTarget($this->node, 'field_related')[$this->t(0) . '|0']);
  }

  /**
   * An outdated form is also stopped when code, not a form, changed the tag.
   */
  public function testAnOutdatedFormCannotOverwriteATagEditedByCode(): void {
    $a_node = clone $this->node;
    $a_input = $this->openForm($a_node);

    $by_code = $this->reload($this->node);
    $by_code->get('field_related')->get(0)->field_tag = 'from code';
    $by_code->save();

    $errors = $this->submitForm($a_node, $a_input)->getErrors();

    $this->assertStringContainsString('has either been modified by another user', implode(' ', $errors));
    $this->assertSame('from code', $this->tagsByTarget($this->node, 'field_related')[$this->t(0) . '|0']);
  }

  /**
   * Going to the preview and back to the form keeps tags typed before it.
   */
  public function testPreviewAndBackKeepsTypedTags(): void {
    $input = $this->openForm($this->node);
    $input['field_related'][1]['field_tag'] = 'typed';
    $this->submitForm($this->node, ['op' => 'Preview'] + $input);
    $this->assertOriginalTags();
    $uuid = $this->node->uuid();
    $preview = $this->container->get('tempstore.private')->get('node_preview')->get($uuid);
    $this->assertNotNull($preview, 'The preview was stored.');

    // "Back to content editing" opens the form with the preview's UUID.
    $request = $this->container->get('request_stack')->getCurrentRequest();
    $request->query->set('uuid', $uuid);
    $input = $this->openForm($this->node);
    $request->query->remove('uuid');
    $this->assertSame(['alpha', 'typed', 'gamma'], array_slice(array_column($input['field_related'], 'field_tag'), 0, 3));

    $this->assertSame([], $this->submitForm($this->node, $input)->getErrors());
    $this->assertSame([
      $this->t(0) . '|0' => 'alpha',
      $this->t(1) . '|0' => 'typed',
      $this->t(2) . '|0' => 'gamma',
    ], $this->tagsByTarget($this->node, 'field_related'));
  }

}
