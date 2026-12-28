<!--
id: relationships
tags: ''
-->

# Relationships

A field tag entity belongs to one item of one field on one **host entity**, the entity that holds the field. The host is usually a node, a custom block (`block_content`) or a paragraph, but any content entity type can be one: an entity type can hold tags as soon as one of its fields has tagging turned on.

The row names the host (in the `parent_entity` and `parent_id` columns; the names predate this wording and have nothing to do with the Paragraphs module's parent), the field (`field_name`), and the item, by `item_key` and `occurrence`. Each item has at most one row. See [How Tags Are Stored](@how_tags_are_stored).

## Fields without targets: the key is the position

Text, string and link items have no target, so `item_key` is `#N` where `N` is the item's position. Reordering these items moves the tags with the positions.

![Rows on a text field, keyed by position](../../images/relationships.png)

## Fields with targets: the key is the target

When the field references something (images, files, paragraphs, nodes), `item_key` is the target's ID. The row follows that target wherever it moves in the field. When the same target appears more than once, `occurrence` tells the copies apart: `0` for the first, `1` for the second, and so on.

![Rows on an image field, keyed by file ID](../../images/relationships_references.png)

If the editor drags file 7 to the top, it moves to position 0, and the `thumb` row still finds it by key `7 · 0`. The row also stores the item's position, in its `delta` column (Drupal's name for position), but only as the last known one.

## Which entity is the host?

The host is the entity whose field has tagging turned on. With paragraphs, that can be either the node or the paragraph, depending on which field you tag.

### Tagging a node's paragraph field: the node is the host

`field_main_copy` is a field on the node, and tagging is on for it. The node holds the tags, and each paragraph is just the item's target. This is the usual case.

![Node 42 is the host; its paragraphs are targets](../../images/host_node.png)

### Tagging a field on a paragraph: the paragraph is the host

`field_image` is a field on the paragraph type, and tagging is on for it. Now paragraph 101 holds the tags. The node's `field_main_copy` isn't tagged, so the node plays no part.

![Paragraph 101 is the host of its own image field](../../images/host_paragraph.png)

Both can happen at once, if both fields are tagged. Each field's rows then name that field's own host.

_The diagrams are built from `knowledge/mermaid/*.mmd` when the book is bound._
