<?php

declare(strict_types=1);

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\language\Entity\ConfigurableLanguage;

/**
 * Saving a draft or a translation never harms the published page's tags.
 *
 * @group field_tag
 * @covers \Drupal\field_tag\Helpers\EntityUpdate
 * @covers \Drupal\field_tag\Storage\Reconciler
 */
class DraftsAndTranslationsTest extends FieldTagKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language', 'content_translation'];

  /**
   * Removing an item in a draft keeps the published item's tag.
   */
  public function testRemovingAnItemInADraftKeepsThePublishedTag(): void {
    $node = $this->createArticle(['alpha', 'beta']);
    $before = $this->tagsByTarget($node, 'field_related');
    $draft = $this->draftOf($node);
    $draft->set('field_related', [['target_id' => $this->targets[0]->id()]]);
    $draft->save();

    $this->assertCount(2, $this->reload($node)->get('field_related'), 'The published page still has both items.');
    $this->assertSame($before, $this->tagsByTarget($node, 'field_related'));
  }

  /**
   * Clearing a tag in a draft keeps the published item's tag.
   */
  public function testEditingATagInADraftKeepsThePublishedTag(): void {
    $node = $this->createArticle(['alpha', 'beta']);
    $before = $this->tagsByTarget($node, 'field_related');
    $draft = $this->draftOf($node);
    $draft->get('field_related')->get(0)->field_tag = '';
    $draft->save();

    $this->assertSame($before, $this->tagsByTarget($node, 'field_related'));
  }

  /**
   * Saving a draft with the same items and no tag edits keeps every tag.
   */
  public function testSavingAnUneditedDraftKeepsTags(): void {
    $node = $this->createArticle(['alpha', 'beta']);
    $before = $this->tagsByTarget($node, 'field_related');
    $this->draftOf($node)->save();
    $this->assertSame($before, $this->tagsByTarget($node, 'field_related'));
  }

  /**
   * A translation with fewer items keeps the original's tags.
   */
  public function testATranslationWithFewerItemsKeepsTheOriginalsTags(): void {
    $this->enableTranslation();
    $node = $this->reload($this->createArticle(['alpha', 'beta']));
    $before = $this->tagsByTarget($node, 'field_related');
    $node->addTranslation('es', [
      'title' => 'Etiquetado',
      'field_related' => [['target_id' => $this->targets[0]->id()]],
    ])->save();

    $this->assertCount(2, $this->reload($node)->get('field_related'), 'The original still has both items.');
    $this->assertSame($before, $this->tagsByTarget($node, 'field_related'));
  }

  /**
   * A draft can tag an item it adds, and that tag survives until publishing.
   */
  public function testATagOnAnItemOnlyTheDraftHasSurvivesSavingThePublishedPage(): void {
    $node = $this->createArticle(['alpha', 'beta']);
    $draft = $this->draftOf($node);
    $draft->get('field_related')->appendItem(['target_id' => $this->targets[2]->id(), 'field_tag' => 'new']);
    $draft->save();
    $all = [$this->t(0) . '|0' => 'alpha', $this->t(1) . '|0' => 'beta', $this->t(2) . '|0' => 'new'];
    $this->assertSame($all, $this->tagsByTarget($node, 'field_related'));

    $this->reload($node)->setTitle('Published edit')->save();
    $this->assertSame($all, $this->tagsByTarget($node, 'field_related'));
  }

  /**
   * Publishing a draft applies its removals and its tag changes.
   */
  public function testPublishingADraftAppliesItsChanges(): void {
    $node = $this->createArticle(['alpha', 'beta', 'gamma']);
    $draft = $this->draftOf($node);
    $draft->set('field_related', [
      ['target_id' => $this->targets[0]->id()],
      ['target_id' => $this->targets[1]->id()],
    ]);
    $draft->save();
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $publish = $storage->createRevision($storage->loadRevision($draft->getRevisionId()), TRUE);
    $publish->get('field_related')->get(1)->field_tag = 'changed';
    $publish->save();

    $this->assertSame([
      $this->t(0) . '|0' => 'alpha',
      $this->t(1) . '|0' => 'changed',
    ], $this->tagsByTarget($node, 'field_related'));
  }

  /**
   * The editor is told only when a draft's tag change wasn't saved.
   */
  public function testTheEditorIsWarnedWhenADraftsTagChangeIsNotSaved(): void {
    $node = $this->createArticle(['alpha', 'beta']);
    $messenger = $this->container->get('messenger');
    $draft = $this->draftOf($node);
    $draft->get('field_related')->get(0)->field_tag = 'alpha';
    $draft->save();
    $this->assertSame([], $messenger->messagesByType('warning'));

    $draft = $this->draftOf($node);
    $draft->get('field_related')->get(0)->field_tag = 'other';
    $draft->save();
    $this->assertStringContainsString('were not saved', (string) $messenger->messagesByType('warning')[0]);
  }

  /**
   * Removing an item from the original keeps the tag a translation shows.
   */
  public function testRemovingAnItemFromTheOriginalKeepsTheTranslationsTag(): void {
    $this->enableTranslation();
    $node = $this->reload($this->createArticle(['alpha', 'beta']));
    $before = $this->tagsByTarget($node, 'field_related');
    $node->addTranslation('es', ['title' => 'Etiquetado', 'field_related' => $node->get('field_related')->getValue()])->save();
    $node = $this->reload($node);
    $node->set('field_related', [['target_id' => $this->targets[0]->id()]])->save();
    $this->assertSame($before, $this->tagsByTarget($node, 'field_related'));

    // Once no language has the item, its tag goes.
    $node = $this->reload($node);
    $node->getTranslation('es')->set('field_related', [['target_id' => $this->targets[0]->id()]]);
    $node->save();
    $this->assertSame([$this->t(0) . '|0' => 'alpha'], $this->tagsByTarget($node, 'field_related'));
  }

  /**
   * Any language may change the tags of a field that all languages share.
   */
  public function testATranslationCanChangeTagsOfAnUntranslatableField(): void {
    $this->enableTranslation();
    FieldConfig::loadByName('node', 'article', 'field_related')->setTranslatable(FALSE)->save();
    $node = $this->reload($this->createArticle(['alpha', 'beta']));
    $node->addTranslation('es', ['title' => 'Etiquetado'])->save();
    $translation = $this->reload($node)->getTranslation('es');
    $translation->get('field_related')->get(0)->field_tag = 'cambiado';
    $translation->save();
    $this->assertSame([
      $this->t(0) . '|0' => 'cambiado',
      $this->t(1) . '|0' => 'beta',
    ], $this->tagsByTarget($node, 'field_related'));
  }

  /**
   * Add Spanish and make articles translatable.
   */
  private function enableTranslation(): void {
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('es')->save();
    $this->container->get('content_translation.manager')->setEnabled('node', 'article', TRUE);
  }

  /**
   * Start a draft: a new revision that isn't the published one.
   *
   * @param \Drupal\Core\Entity\EntityInterface $node
   *   The published node.
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface
   *   The unsaved draft.
   */
  private function draftOf(EntityInterface $node): ContentEntityInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('node');

    return $storage->createRevision($this->reload($node), FALSE);
  }

}
