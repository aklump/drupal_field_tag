<!--
id: vocabulary
tags: ''
-->

# Vocabulary

The words these docs use, simplest first.

## Content

| Term | Meaning |
|---|---|
| **Tag** | One label, such as `hero`. Not case-sensitive; may contain spaces. |
| **Tags value** | All of an item's tags as one comma-separated string, such as `hero, thumb`. This is what an editor types in the tag input. |
| **Item** | One value of a field. A field that allows three images has up to three items. |
| **Position** | An item's place in its field, counting from `0`. Drupal calls this the item's **delta**, and code and the `delta` column use that name. It changes whenever items are reordered, added or removed. |
| **Target** | What an item points to, when it points to something: the file of an image item, the paragraph of a paragraph item, the node of an entity reference item. Text, string and link items have no target. |
| **Host entity** | The entity that holds the field: usually a node, a custom block or a paragraph, but any content entity with fields can be one. |
| **Tagged field** | A field with _Field Tag_ turned on in its settings, so each item gets a tag input. |

## Storage

| Term | Meaning |
|---|---|
| **Field tag** (`field_tag` entity) | The stored tags of one item: one row in the `field_tag` table. Each item has at most one. |
| **Item key** (`item_key`) | How a row finds its item: the target's ID, or `#` and the position (`#0`, `#1`…) for items with no target. |
| **Occurrence** (`occurrence`) | Tells apart items with the same target in one field: `0` for the first, `1` for the second, and so on. |
| **`parent_entity`, `parent_id`** | The columns that name the host entity. The names are older than the term "host entity". |
| **Deleted** (`deleted`) | `1` on rows whose field's storage was deleted. They stay in the table but are never loaded. |
| **Conversion** | What `drush updb` does when upgrading from 0.x: gives each old row its item key and merges duplicates. Preview it with the **dry run** (see [Upgrading](@upgrading)). |

## Code

| Term | Meaning |
|---|---|
| **`$item->fieldTag`** | The item's stored field tag, filled when the host entity loads. Read-only. |
| **`$item->field_tag`** | The tags value to save. Never filled on load. |
| **States tags** | An item states tags when its values include `field_tag`, as a submitted form always does. On save, an item that states tags gets exactly those (an empty string removes them); an item that doesn't keeps the tags it has. |
| **Rule** | A validation rule for tags, from `hook_field_tag_validation_rules()`. See [Tag Validation Rules](@validation). |
| **`TAG_ADDED`, `TAG_REMOVED`** | The events fired when an item's tags change. See [Tag-Related Events](@events). |
| **Paragraph command** | A tag such as `add foo after` or `add foo+bar before` on a paragraph field, read by the _field\_tag\_paragraphs_ module on save. It adds new, empty paragraphs of those types next to the item, then the command's tag is removed. See [Adding Paragraphs with Tags](@paragraph_commands). |

## Not to be confused with

**The Paragraphs module's parent.** Paragraphs calls the entity a paragraph belongs to its _parent_ (`getParentEntity()`, `parent_id`, `parent_type` on the paragraph). These docs say **host entity** instead, for the entity that holds a tagged field. When a node's paragraph field is tagged, the node is both the paragraphs' parent and the host. When a field on a paragraph is tagged, the paragraph itself is the host. See [Relationships](@relationships).
