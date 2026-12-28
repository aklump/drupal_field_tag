<!--
id: upgrading
tags: ''
-->

# Upgrading from 0.x

Version 0.x stored tags by the item's position in its field (its delta, in Drupal's terms). Saving could drop a tag typed on an untagged item, duplicate rows, and move tags to other items when items were reordered. 1.0 stores tags by item identity; see [How Tags Are Stored](@how_tags_are_stored).

## Requirements

- PHP 8.2 or newer.
- Drupal 9.5, 10 or 11.

## What the update does

`drush updb` runs three updates:

| Update | Does |
|---|---|
| `field_tag_update_9001` | Adds the `item_key` and `occurrence` columns. |
| `field_tag_update_9002` | Gives every existing row the key of the item at its position **today**, which is exactly what visitors see before the update. Then: several rows for one item are merged (the newest wins); rows past the end of their field, on fields whose tagging has been turned off, or whose host entity is gone are deleted. Every merge or removal is listed in the update's output and in the log. No tag events fire. |
| `field_tag_update_9003` | Adds the one-row-per-item unique key and an index on the host entity columns. |

## Runbook, per site

1. Back up the database: `drush sql-dump --gzip --result-file=pre-field-tag-1.sql`.
2. Deploy the code.
3. Preview the conversion; nothing is changed:

    ```shell
    drush php:eval 'print \Drupal::service("field_tag.converter")->dryRun();'
    ```

   Read the report. "Kept newest … over …" lines name items whose duplicate rows disagreed; check those pages after the update.

   Check every "field is not tagged" line: its rows will be deleted. If one of those fields should still be tagged, turn tagging back on for it before step 4.

4. `drush updb -y`, then `drush cr`.
5. Check that nothing is left unconverted or duplicated:

    ```shell
    drush sqlq "SELECT COUNT(*) FROM field_tag WHERE item_key IS NULL"
    ```

   It should print `0`.

6. Visit a few pages whose layout depends on tags and compare them with production before the deploy.

To roll back, restore the dump from step 1 together with the previous code.

## Between deploying and updating

Until `drush updb` has run, the new code reads tags the way 0.x did, by position, so pages look as they did before the deploy. Saving an entity leaves its stored tags unchanged and logs a warning to run `drush updb`: tags typed in that window are not saved. Run the updates straight after the deploy.

## Code changes to review

- Any content entity type with a tagged field can hold tags, not only nodes, custom blocks and paragraphs. Since 0.6.4, saving tags on other entity types, such as products or groups, silently did nothing, while their existing tags were still read. 1.0 reads and saves them; check those tags after the update.

- `$item->fieldTag` is set on every load. Calling `attachTags()` first still works; it no longer queries.
- Setting `$item->field_tag` is how code sets tags. Leaving it out leaves the item's tags alone; in 0.x, a save sometimes lost or moved them. It is no longer filled on load, so code that read tags from `$item->field_tag` must read `$item->fieldTag` instead.
- `FieldTag::loadByParentField()` is deprecated; use `FieldTagService::getFieldTagsByItem()`.
- `FieldStorageHandler`, `Dedupe` and `ExportTestData` were removed. An update hook of your own that calls `Dedupe` and has already run needs no change; one that hasn't run yet would fail, and `updb` does the same cleanup anyway.
- Event subscribers get only the tags that changed, and a save that changes no tags fires nothing.
- `field_tag_paragraphs`: several bundles in one command are now inserted in the order written ("add a+b after" gives item, a, b), and several commands in one save each act on their own item.
