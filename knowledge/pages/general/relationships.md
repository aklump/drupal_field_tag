<!--
id: relationships
tags: ''
-->

# Relationships

The field tag entities are related to a given field on a parent entity, and to a single item of that field: entity + field + item. The item is identified by its target ID when the field references entities (files, images, paragraphs, nodes), and by its position otherwise. See [How Tags Are Stored](@how_tags_are_stored).

_The diagrams below predate 1.0 and show the item as a delta._

![relationships](../../images/relationships.png)

There is a possible further relationship **when the field is an entity reference field** such as a file field or a paragraph. In this case the field tag will be related to the target entity as well.

![relationships](../../images/relationships_references.png)
