<!--
id: how_tags_are_stored
tags: ''
-->

# How Tags Are Stored

This module provides the input and the storage for tagging field items; what the tags mean is up to your code. For code, see [Working Programmatically with Field Tags](@in_code) and [Code Examples](@code_examples), which is built from _field\_tag.api.php_.

Each tagged item has at most one `field_tag` row. The row records the item it belongs to by **identity**, never by position alone.

| Column | Meaning |
|---|---|
| `parent_entity`, `parent_id` | The host entity: the node, paragraph or other entity that holds the field. The columns say "parent" for historical reasons; this is not the Paragraphs module's parent. |
| `field_name` | The tagged field. |
| `item_key` | The item: its target ID for entity reference, paragraph, image and file items; `#` and the item's position (`#0`, `#1`…) for items with no target (text, string, link). |
| `occurrence` | `0`, or `1`, `2`… when the same target appears more than once in the field. |
| `delta` | The item's last known position (Drupal calls an item's position its delta). Informational only; rewritten on every save. |
| `tag` | The tags, comma-separated, e.g. `hero,thumb`. |
| `deleted` | `1` once the field's storage was deleted. |

A unique key on (`parent_entity`, `parent_id`, `field_name`, `item_key`, `occurrence`, `deleted`) makes a second row for the same item impossible.

## Because tags follow identity

- Reordering items, inserting an item above others, or removing an item never moves a tag onto another item.
- A paragraph keeps its tags wherever it is dragged.
- For fields without targets (`#0`, `#1`… keys), tags are positional: reordering text items does move their tags. Such fields are rarely tagged.

## What a save does

When a host entity is saved, each tagged field is reconciled item by item:

1. An item that **states** tags, i.e. its values include `field_tag` (a submitted form always does), gets exactly those tags. An empty string removes them.
2. An item that doesn't mention `field_tag` keeps its stored tags untouched.
3. A stored row whose item is no longer in the field is deleted, unless a translation or a pending draft still has the item.

A draft or a translation is the exception: it can only add tags to items that have none. See _Revisions and translations_.

`FieldTagEvents::TAG_ADDED` and `TAG_REMOVED` fire for what actually changed; a save that changes no tags fires nothing.

Changing a tag updates the host entity's changed time, as changing any field does. That is how Drupal stops an outdated edit form from overwriting newer content. Tags written without saving the host entity don't update it.

## What a load does

Every loaded entity of a tagged bundle gets each item's stored tags, in one query per load. This happens after the entity cache is read, so tags are never stale in the cache.

## Two properties on a field item

| Property | Type | Meaning |
|---|---|---|
| `$item->fieldTag` | `FieldTagInterface` or `NULL` | The item's stored tags, filled on load. Read-only: changing it saves nothing. |
| `$item->field_tag` | `string` | The tags to save, as a comma-separated string. Never filled on load. Setting it is how an item states its tags (see _What a save does_). |

```php
$node->get('field_images')->get(0)->field_tag = 'foo, bar, baz';
$node->save();
```

## Don't keep field_tag IDs

**Use a `field_tag` entity's ID only within one request.** A save can delete an item's row and create a new one, so the ID can change.

## Revisions and translations

Tags are not revisioned or translated. Every revision and translation of an entity shows the item's **current** tags. Reverting to an older revision keeps tags on the same items, because the items are matched by target, and items that were removed since have no tags.

Because the tags are shared, only the published original can change or delete them:

- **A draft** (a revision that isn't the published one) can tag the items it adds. Other tag changes are not saved, and the editor is told so. Make them when publishing the draft, or afterwards.
- **A translation** follows the same rule for a translatable field. If the field isn't translatable, all languages share its items, and any of them can change the tags.
