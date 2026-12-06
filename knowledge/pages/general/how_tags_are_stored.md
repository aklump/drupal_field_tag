<!--
id: how_tags_are_stored
tags: ''
-->

# How Tags Are Stored

Each tagged item has at most one `field_tag` row. The row records the item it belongs to by **identity**, never by position alone.

| Column | Meaning |
|---|---|
| `parent_entity`, `parent_id` | The entity that holds the field. |
| `field_name` | The tagged field. |
| `item_key` | The item: its target ID for entity reference, paragraph, image and file items; `#<delta>` for items with no target (text, string, link). |
| `occurrence` | `0`, or `1`, `2`… when the same target appears more than once in the field. |
| `delta` | The item's last known position. Informational only; rewritten on every save. |
| `tag` | The tags, comma-separated, e.g. `hero,thumb`. |
| `deleted` | `1` once the field's storage was deleted. |

A unique key on (`parent_entity`, `parent_id`, `field_name`, `item_key`, `occurrence`, `deleted`) makes a second row for the same item impossible.

## Because tags follow identity

- Reordering items, inserting an item above others, or removing an item never moves a tag onto another item.
- A paragraph keeps its tags wherever it is dragged.
- For fields without targets (`#<delta>` keys), tags are positional: reordering text items does move their tags. Such fields are rarely tagged.

## What a save does

When a parent entity is saved, each tagged field is reconciled item by item:

1. An item that **states** tags, i.e. its values include `field_tag` (a submitted form always does), gets exactly those tags. An empty string removes them.
2. An item that doesn't mention `field_tag` keeps its stored tags untouched.
3. A stored row whose item is no longer in the field is deleted.

`FieldTagEvents::TAG_ADDED` and `TAG_REMOVED` fire for what actually changed; a save that changes no tags fires nothing.

## What a load does

Every loaded entity of a tagged bundle gets each item's stored tags as `$item->fieldTag` (a `FieldTag` entity), in one query per load. This happens after the entity cache is read, so tags are never stale in the cache. `$item->field_tag` (the string) is **not** filled on load: it only ever means "set these tags".

## Revisions and translations

Tags are not revisioned or translated. Every revision and translation of an entity shows the item's **current** tags. Reverting to an older revision keeps tags on the same items, because the items are matched by target, and items that were removed since have no tags.
