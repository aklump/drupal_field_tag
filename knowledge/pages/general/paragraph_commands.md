<!--
id: paragraph_commands
tags: ''
-->

# Adding Paragraphs with Tags

The _Field Tag Automation - Create Paragraphs_ submodule (`field_tag_paragraphs`) lets editors add paragraphs by typing a command in a paragraph's tag input. Unlike other tags, a command runs once, when the host entity is saved, and is then removed: it isn't stored as a tag.

## Set up

1. Enable `field_tag_paragraphs`. It needs the Paragraphs module.
1. Turn tagging on for a paragraph reference field, as for any tagged field.

Commands work on every tagged paragraph field; there is nothing else to configure.

## Commands

A command says which paragraph type to add and where, relative to the item whose tag input it was typed in:

```text
add {bundle} before
add {bundle} after
```

`{bundle}` is a paragraph type's machine name. Taking a cue from [Emmet](https://www.emmet.io/), a command can add several at once:

| Typed in an item's tag input | After saving |
|---|---|
| `add text after` | item, text |
| `add text before` | text, item |
| `add text*3 after` | item, text, text, text |
| `add text+image after` | item, text, image |
| `add text+image before` | text, image, item |

- `*` repeats one bundle 1 to 9 times.
- `+` lists bundles; they are added in the order written.
- A command can sit beside ordinary tags: with `hero, add text after`, the item keeps `hero` and a text paragraph follows it.
- Several items can carry commands in the same save; each adds its paragraphs next to its own item.
- The new paragraphs are empty and untagged. Edit the entity again to fill them in.

If a command names a bundle that doesn't exist, the editor sees an error and nothing is added; the command stays on the item as an ordinary tag. Correct it and save again.

## Custom names and settings

`hook_field_tag_paragraphs_bundle_alter()` can map a friendlier name to a bundle, so editors can type `add container after` for the `layout_region` bundle. It can also strip extra words from the command, so the command can carry a setting: the new paragraph has the command it came from as `$paragraph->_field_tag_paragraphs['field_tag']`, which a `hook_entity_presave()` can read. With both, `add spacer 32 after` adds a spacer with its gap set to 32. See _field\_tag\_paragraphs.api.php_ for both examples.
