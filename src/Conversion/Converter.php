<?php

namespace Drupal\field_tag\Conversion;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\field_tag\FieldTagService;
use Drupal\field_tag\ItemKey;
use Drupal\field_tag\Tags;

/**
 * Converts position-keyed tag rows (field_tag < 1.0) to item keys.
 *
 * Each unconverted row (item_key IS NULL) is matched to the item that sits at
 * its delta in the host entity as it is now — exactly what visitors see before the
 * conversion — and given that item's key. Then:
 * - every kept value is normalized to the canonical "a,b" form;
 * - several rows for one item: the newest is kept, the others deleted (rows
 *   whose values differ only in spacing count as the same value);
 * - a row whose delta is past the end of the field, whose field is no longer
 *   tagged, or whose host entity no longer exists: deleted.
 * Every such case is listed in the report.
 *
 * Writes go straight to the table, so no tag events fire.
 *
 * @see field_tag_update_9002()
 */
final class Converter {

  private Connection $database;

  private EntityTypeManagerInterface $entityTypeManager;

  private FieldTagService $fieldTagService;

  public function __construct(Connection $database, EntityTypeManagerInterface $entity_type_manager, FieldTagService $field_tag_service) {
    $this->database = $database;
    $this->entityTypeManager = $entity_type_manager;
    $this->fieldTagService = $field_tag_service;
  }

  /**
   * How many rows still need converting.
   */
  public function countRemaining(): int {
    $query = $this->database->select('field_tag', 'ft');
    if ($this->isKeyed()) {
      $query->isNull('ft.item_key');
    }

    return (int) $query
      ->countQuery()
      ->execute()
      ->fetchField();
  }

  /**
   * Whether the item_key column exists yet (field_tag_update_9001 has run).
   *
   * Before it does, every row counts as unconverted, so the dry run can be
   * used to preview the conversion before updating the database.
   */
  private function isKeyed(): bool {
    return $this->database->schema()->fieldExists('field_tag', 'item_key');
  }

  /**
   * Preview the whole conversion without changing anything.
   */
  public function dryRun(): ConversionReport {
    return $this->convert(TRUE);
  }

  /**
   * Convert the rows of up to $parent_limit host entities.
   *
   * @param bool $dry_run
   *   TRUE to only report.
   * @param int|null $parent_limit
   *   Host entities to process in this call; NULL for all. Ignored for a dry run,
   *   which always covers everything.
   */
  public function convert(bool $dry_run = FALSE, ?int $parent_limit = NULL, ?ConversionReport $report = NULL): ConversionReport {
    $report = $report ?? new ConversionReport();
    if (!$dry_run && !$this->isKeyed()) {
      throw new \RuntimeException('Run field_tag_update_9001() before converting.');
    }
    $query = $this->database->select('field_tag', 'ft')
      ->fields('ft', ['parent_entity', 'parent_id'])
      ->distinct()
      ->orderBy('parent_entity')
      ->orderBy('parent_id');
    if ($this->isKeyed()) {
      $query->isNull('ft.item_key');
    }
    if (!$dry_run && $parent_limit) {
      $query->range(0, $parent_limit);
    }
    foreach ($query->execute()->fetchAll() as $parent) {
      $this->convertParent($parent->parent_entity, (int) $parent->parent_id, $dry_run, $report);
    }

    return $report;
  }

  private function convertParent(string $entity_type_id, int $parent_id, bool $dry_run, ConversionReport $report): void {
    $query = $this->database->select('field_tag', 'ft')
      ->fields('ft')
      ->condition('parent_entity', $entity_type_id)
      ->condition('parent_id', $parent_id)
      ->orderBy('id');
    if ($this->isKeyed()) {
      $query->isNull('item_key');
    }
    $rows = $query->execute()->fetchAll();
    $report->parents++;

    $parent = NULL;
    try {
      if ($this->entityTypeManager->hasDefinition($entity_type_id)) {
        $parent = $this->entityTypeManager->getStorage($entity_type_id)->load($parent_id);
      }
    }
    catch (\Exception $exception) {
      $parent = NULL;
    }

    $by_field = [];
    foreach ($rows as $row) {
      $by_field[$row->field_name][] = $row;
    }

    foreach ($by_field as $field_name => $field_rows) {
      $where = "$entity_type_id $parent_id $field_name";

      // Rows already flagged deleted (their field storage was deleted) get a
      // key that can never collide, and are otherwise left alone.
      $live_rows = [];
      foreach ($field_rows as $row) {
        if ($row->deleted) {
          $this->setKey($row, ItemKey::positionKey((int) $row->delta), (int) $row->id, $dry_run);
          $report->converted++;
        }
        else {
          $live_rows[] = $row;
        }
      }
      if (!$live_rows) {
        continue;
      }

      if (!$parent instanceof FieldableEntityInterface) {
        $this->remove($live_rows, $dry_run);
        $report->removedOrphan += count($live_rows);
        $report->note("$where: parent no longer exists; removed " . self::describe($live_rows));
        continue;
      }
      if (!$this->isTagged($parent, $field_name)) {
        $this->remove($live_rows, $dry_run);
        $report->removedUntaggedField += count($live_rows);
        $report->note("$where: field is not tagged; removed " . self::describe($live_rows));
        continue;
      }

      $keys = ItemKey::forList($parent->get($field_name));
      $groups = [];
      foreach ($live_rows as $row) {
        $key = $keys[(int) $row->delta] ?? NULL;
        if ($key === NULL || $key[0] === NULL) {
          $this->remove([$row], $dry_run);
          $report->removedPastItems++;
          $report->note("$where delta {$row->delta}: no item there; removed " . self::describe([$row]));
          continue;
        }
        $groups[ItemKey::hash($key[0], $key[1])][] = [$row, $key];
      }

      foreach ($groups as $group) {
        // Rows are in id order; the newest is last.
        [$keep, $key] = array_pop($group);
        if ($group) {
          $values = array_unique(array_map(fn($pair) => self::normalize($pair[0]->tag), $group));
          $differing = array_diff($values, [self::normalize($keep->tag)]);
          $differing ? $report->duplicatesDiffering++ : $report->duplicatesSame++;
          $this->remove(array_column($group, 0), $dry_run);
          $report->removedDuplicates += count($group);
          if ($differing) {
            $report->note("$where delta {$keep->delta}: kept newest \"{$keep->tag}\" over " . self::describe(array_column($group, 0)));
          }
        }
        $this->setKey($keep, $key[0], $key[1], $dry_run);
        $report->converted++;
      }
    }

    if ($parent && !$dry_run) {
      $this->entityTypeManager->getStorage('field_tag')->resetCache();
    }
  }

  private function isTagged(FieldableEntityInterface $parent, string $field_name): bool {
    foreach ($this->fieldTagService->getTaggedFieldDefinitionsByEntity($parent) as $definition) {
      if ($definition->getName() === $field_name) {
        return TRUE;
      }
    }

    return FALSE;
  }

  private function setKey(object $row, string $item_key, int $occurrence, bool $dry_run): void {
    if ($dry_run) {
      return;
    }
    $this->database->update('field_tag')
      ->fields([
        'item_key' => $item_key,
        'occurrence' => $occurrence,
        'tag' => self::normalize((string) $row->tag),
      ])
      ->condition('id', $row->id)
      ->execute();
  }

  private function remove(array $rows, bool $dry_run): void {
    if ($dry_run || !$rows) {
      return;
    }
    $this->database->delete('field_tag')
      ->condition('id', array_map(fn($row) => $row->id, $rows), 'IN')
      ->execute();
  }

  /**
   * The canonical stored form of a tag value, as the Reconciler writes it.
   */
  private static function normalize(string $tag): string {
    return (string) Tags::create($tag);
  }

  private static function describe(array $rows): string {
    return implode(', ', array_map(fn($row) => "#{$row->id} \"{$row->tag}\"", $rows));
  }

}
