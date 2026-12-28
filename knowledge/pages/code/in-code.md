<!--
id: in_code
tags: ''
-->

# Working Programmatically with Field Tags

## Read tags

Loaded entities already carry their tags. Each item of a tagged field has `$item->fieldTag`, a `FieldTagInterface`, or nothing when the item is untagged.

```php
foreach ($node->get('field_images') as $delta => $item) {
  if ($item->fieldTag && $item->fieldTag->hasTag('hero')) {
    // …
  }
}
```

Find items by tag:

```php
$items = \Drupal::service('field_tag')
  ->getItemsTaggedBy('hero', 'field_images', $node);
```

The result is keyed by each item's position (its delta). `getItemsTaggedBy()` prefers an item's unsaved `field_tag` value over its stored `fieldTag`, so it also works on an entity you are about to save.

`attachTags($node)` is kept for compatibility: on a loaded entity it queries nothing, and it remembers `$node` for a later `getItemsTaggedBy()` called without the third argument.

The stored tags of one field, keyed by position:

```php
$by_delta = \Drupal::service('field_tag')->getFieldTagsByItem($node, 'field_images');
```

The tags on a paragraph, as set on its host field:

```php
$field_tags = \Drupal::service('field_tag')->getFieldTagsByParagraph($paragraph);
```

## Write tags

Set `field_tag` on the item and save the host entity. The value is a comma-separated string. An empty string removes the item's tags.

```php
$node->get('field_images')->get(0)->field_tag = 'hero, thumb';
$node->save();

// When building items.
$node->get('field_images')->appendItem(['target_id' => $fid, 'field_tag' => 'cover']);
```

Items you don't give a `field_tag` keep their tags, wherever they move. To clear every tag in a field, set `field_tag` to `''` on each item.

Changing `$item->fieldTag` in memory does not save anything.

## React to changes

Subscribe to `FieldTagEvents::TAG_ADDED` and `FieldTagEvents::TAG_REMOVED`. `$event->getFieldTag()` is a copy of the row holding only the tags that were added or removed.

[See Code Examples](@code_examples)
