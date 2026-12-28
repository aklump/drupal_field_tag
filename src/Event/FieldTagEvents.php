<?php

namespace Drupal\field_tag\Event;

/**
 * Contains all events thrown by Field Tag Removed.
 */
final class FieldTagEvents {

  /**
   * Occurs when tags are added to an item.
   *
   * The event's field tag holds only the tags that were added.
   *
   * @var string
   */
  const TAG_ADDED = 'field_tag.tag_added';

  /**
   * Occurs when tags are removed from an item.
   *
   * The event's field tag holds only the tags that were removed. It also fires
   * when a tagged item is removed from its field, when an item's tags are
   * cleared, and for each row when the host entity is deleted.
   *
   * @var string
   */
  const TAG_REMOVED = 'field_tag.tag_removed';

}
