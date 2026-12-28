# Field Tag Paragraphs Drupal Module

## Summary

Lets editors add paragraphs by typing a command in a paragraph's tag input. For example, on a tagged paragraph reference field, `add text after` adds an empty `text` paragraph after that item when the entity is saved. The command is then removed; it doesn't persist as a tag.

Taking inspiration from [Emmet](https://www.emmet.io/), a command can add several: `add text*3 before`, `add text+image after`.

## Installation

It ships with field_tag. Enable `field_tag_paragraphs`; it needs the Paragraphs module. There is nothing to configure: commands work on every tagged paragraph reference field.

## More

See _Adding Paragraphs with Tags_ in the field_tag [documentation](https://aklump.github.io/field_tag), and _field_tag_paragraphs.api.php_ for custom names and settings.
