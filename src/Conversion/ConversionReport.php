<?php

namespace Drupal\field_tag\Conversion;

/**
 * What a conversion did, or would do.
 */
final class ConversionReport {

  public int $parents = 0;

  public int $converted = 0;

  public int $duplicatesSame = 0;

  public int $duplicatesDiffering = 0;

  public int $removedDuplicates = 0;

  public int $removedPastItems = 0;

  public int $removedUntaggedField = 0;

  public int $removedOrphan = 0;

  /**
   * @var string[]
   */
  public array $notes = [];

  public function note(string $note): void {
    $this->notes[] = $note;
  }

  public function __toString(): string {
    $lines = [
      sprintf('Parents: %d', $this->parents),
      sprintf('Rows keyed to their items: %d', $this->converted),
      sprintf('Items with duplicate rows: %d (same value: %d, differing: %d); older rows removed: %d', $this->duplicatesSame + $this->duplicatesDiffering, $this->duplicatesSame, $this->duplicatesDiffering, $this->removedDuplicates),
      sprintf('Removed, no item at that position: %d', $this->removedPastItems),
      sprintf('Removed, field no longer tagged: %d', $this->removedUntaggedField),
      sprintf('Removed, parent no longer exists: %d', $this->removedOrphan),
    ];
    if ($this->notes) {
      $lines[] = '';
      $lines = array_merge($lines, $this->notes);
    }

    return implode(PHP_EOL, $lines) . PHP_EOL;
  }

}
