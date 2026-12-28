<?php

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\Core\Entity\EntityInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;

/**
 * Shared fixture: an "article" node type with tagged fields of each kind.
 *
 * - field_related: entity_reference to nodes, unlimited, tagged.
 * - field_copy: entity_reference_revisions to paragraphs, unlimited, tagged.
 * - field_lines: string, unlimited, tagged (a field with no target ID).
 * - field_untagged: entity_reference to nodes, unlimited, NOT tagged.
 *
 * Paragraph type "text" has a string field_body.
 */
abstract class FieldTagKernelTestBase extends KernelTestBase {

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
    'field_tag',
  ];

  /**
   * Nodes that the tagged reference fields point at, keyed 0..n.
   *
   * @var \Drupal\node\NodeInterface[]
   */
  protected array $targets = [];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('field_tag');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'node', 'filter']);

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    ParagraphsType::create(['id' => 'text', 'label' => 'Text'])->save();
    $this->addField('paragraph', 'text', 'field_body', 'string', [], FALSE);

    $this->addField('node', 'article', 'field_related', 'entity_reference', ['target_type' => 'node'], TRUE);
    $this->addField('node', 'article', 'field_copy', 'entity_reference_revisions', ['target_type' => 'paragraph'], TRUE);
    $this->addField('node', 'article', 'field_lines', 'string', [], TRUE);
    $this->addField('node', 'article', 'field_untagged', 'entity_reference', ['target_type' => 'node'], FALSE);

    for ($i = 0; $i < 5; $i++) {
      $target = Node::create(['type' => 'article', 'title' => "Target $i"]);
      $target->save();
      $this->targets[$i] = $target;
    }
  }

  /**
   * Add an unlimited-cardinality field, optionally with field tagging enabled.
   */
  protected function addField(string $entity_type_id, string $bundle, string $field_name, string $type, array $storage_settings, bool $tagged): void {
    if (!FieldStorageConfig::loadByName($entity_type_id, $field_name)) {
      FieldStorageConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type_id,
        'type' => $type,
        'cardinality' => -1,
        'settings' => $storage_settings,
      ])->save();
    }
    $field = FieldConfig::create([
      'field_name' => $field_name,
      'entity_type' => $entity_type_id,
      'bundle' => $bundle,
      'label' => $field_name,
    ]);
    if ($tagged) {
      $field->setThirdPartySetting('field_tag', 'enabled', TRUE);
    }
    $field->save();
  }

  /**
   * Create and save an article whose field_related holds $tags_by_delta.
   *
   * @param string[] $tags_by_delta
   *   One entry per item; the item at delta N references $this->targets[N] and
   *   carries the entry as its field_tag value.
   */
  protected function createArticle(array $tags_by_delta, string $field_name = 'field_related'): NodeInterface {
    $items = [];
    foreach (array_values($tags_by_delta) as $delta => $tags) {
      $items[] = ['target_id' => $this->targets[$delta]->id(), 'field_tag' => $tags];
    }
    $node = Node::create([
      'type' => 'article',
      'title' => 'Tagged',
      $field_name => $items,
    ]);
    $node->save();

    return $node;
  }

  /**
   * Create a saved "text" paragraph.
   */
  protected function createParagraph(string $body): Paragraph {
    $paragraph = Paragraph::create(['type' => 'text', 'field_body' => $body]);
    $paragraph->save();

    return $paragraph;
  }

  /**
   * Load a fresh copy of an entity, bypassing every cache.
   */
  protected function reload(EntityInterface $entity): EntityInterface {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage($entity->getEntityTypeId());
    $storage->resetCache([$entity->id()]);

    return $storage->load($entity->id());
  }

  /**
   * The stored tag of each referenced item, keyed by "<target ID>|<occurrence>".
   *
   * @return string[]
   *   Sorted by key; read straight from the table.
   */
  protected function tagsByTarget(EntityInterface $parent, string $field_name): array {
    $rows = $this->container->get('database')
      ->select('field_tag', 'ft')
      ->fields('ft', ['item_key', 'occurrence', 'tag'])
      ->condition('parent_entity', $parent->getEntityTypeId())
      ->condition('parent_id', $parent->id())
      ->condition('field_name', $field_name)
      ->condition('deleted', 0)
      ->execute()
      ->fetchAll();
    $tags = [];
    foreach ($rows as $row) {
      $key = $row->item_key . '|' . $row->occurrence;
      $this->assertArrayNotHasKey($key, $tags, "Only one row per item: $key");
      $tags[$key] = $row->tag;
    }
    ksort($tags);

    return $tags;
  }

  /**
   * Target IDs as strings, for building tagsByTarget() expectations.
   */
  protected function t(int $index): string {
    return (string) $this->targets[$index]->id();
  }

  /**
   * Read the stored rows for one parent field straight from the table.
   *
   * @return array[]
   *   Each row has the keys delta, tag; sorted by delta then id.
   */
  protected function storedRows(EntityInterface $parent, string $field_name): array {
    return $this->container->get('database')
      ->select('field_tag', 'ft')
      ->fields('ft', ['delta', 'tag'])
      ->condition('parent_entity', $parent->getEntityTypeId())
      ->condition('parent_id', $parent->id())
      ->condition('field_name', $field_name)
      ->condition('deleted', 0)
      ->orderBy('delta')
      ->orderBy('id')
      ->execute()
      ->fetchAll(\PDO::FETCH_ASSOC);
  }

}
