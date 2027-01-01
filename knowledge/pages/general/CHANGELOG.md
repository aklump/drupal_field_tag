<!--
id: changelog
tags: ''
-->

# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Todo

- When field_tag_paragraph processes an item, redirect to the node edit form to immediately begin editing.

## [Unreleased]

## [1.1.1] - 2027-01-01

### Changed

- The module's weight is now -10 instead of 0, so its tags are stored before other modules respond to a save. Before, a module whose name sorts before `field_tag` still read the old tags in `hook_entity_update()`. Run `drush updb`, then export your configuration: importing an older `core.extension.yml` sets the weight back to 0.

## [1.1.0] - 2027-01-01

### Added

- `FieldTagService::readFieldTagsByItem()`, which returns `NULL` when tags can't be read. Use it when the result may be written back.

### Changed

- Saving a host entity with only tag changes now updates its changed time, as core does for any field change.
- A draft (a revision that isn't the published one) or a translation can add tags to untagged items, but no longer changes or deletes stored tags. The editor is warned when a tag change isn't saved.

### Fixed

- If tags could not be read while an edit form was opening, saving that form deleted them. The tag inputs are now left out, with a warning, and the stored tags are kept.
- An edit form opened before code changed a tag could overwrite it. The form is now stopped, as it is for any other field.
- Removing an item, or clearing its tag, in a draft or a translation deleted the published page's tag.
- Saving the published page deleted the tags of items that only a pending draft or a translation has.

## [1.0.1] - 2026-12-30

### Changed

- Tests only; the module works the same as 1.0.0. The deprecated `FieldTag::loadByParentField()` now has its own legacy test.

## [1.0.0] - 2026-12-28

Read _Upgrading from 0.x_ before running `drush updb`.

### Added

- Tags are attached on load: every item of a tagged field has `$item->fieldTag` without calling `attachTags()`.
- `FieldTagService::getFieldTagsByItem()` and `FieldTagService::attachToEntities()`.
- A dry run of the data conversion: `drush php:eval 'print \Drupal::service("field_tag.converter")->dryRun();'`.
- Updates 9001–9003 convert existing rows, merge duplicates (the newest wins) and add a one-row-per-item unique key.
- Any content entity type can hold tags: an entity type is taggable once one of its fields has tagging turned on. Before, only nodes, custom blocks and paragraphs could, and tags on other types (commerce products, groups…) were read but never saved.
- Documentation: a Vocabulary page, Relationships diagrams, Adding Paragraphs with Tags, Documenting Your Tags for Editors, and a full list of validation rule criteria.
- Kernel tests for saving, loading, conversion, paragraphs, paragraph commands, deleting, validation and the migrate source.

### Changed

- Tags are stored by item (its target ID, or its position for items with no target), not by delta. Reordering, adding or removing items no longer moves, duplicates or drops tags.
- `$item->field_tag` only sets tags. It is not filled on load. An item saved without it keeps its tags; an empty string clears them.
- Each tag input on the edit form defaults to its own item's tags.
- `field_tag_paragraphs`: several bundles in one command are inserted in the order written ("add a+b after" gives item, a, b).
- `TAG_ADDED` and `TAG_REMOVED` fire only for tags that changed.
- Requires PHP 8.2 and Drupal ^9.5, ^10 or ^11.

### Deprecated

- `FieldTag::loadByParentField()`. Use `FieldTagService::getFieldTagsByItem()`.

### Removed

- `FieldStorageHandler`, `Dedupe` and `ExportTestData`.

### Fixed

- Saving a node could drop a newly typed tag, create duplicate rows, or move tags onto other items.
- Deleting a tagged field's storage now flags its rows as deleted; before, it flagged none.
- `field_tag_paragraphs`: a second command in the same save could act on the wrong item. A command naming a bundle that doesn't exist now adds nothing and keeps its tag.
- After reordering items, an edit form rebuilt by AJAX could show a tag input with another item's tags.
- Between deploying 1.0 and running `drush updb`, tags are read by position as in 0.x instead of failing with "'item_key' not found", and saving leaves them alone.

## [0.7.5] - 2024-11-26

### Fixed

- Fix bug with event dispatch argument order.

## [0.7.0] - 2024-06-13

### Added

- Support for Drupal 10

## [0.6.3] - 2024-03-27

### Fixed

- Tagging of block_content has been fixed. It broke somewhere along the way and there is no test coverage yet. Still no test coverage.

## [0.6.0] - 2024-03-13

### Added

- The `Drupal\field_tag\Rule\Rule::CALLABLE` condition. See docs for usage info.

## [0.5.0] - 2023-08-13

### Added

- `hook_field_tag_validation_rules()`  You can now add constraints to your field_tag use cases. See _field_tag.api.php_ for more info.

## [0.4.0] - 2023-03-01

### Changed

- The `\Drupal\field_tag\Event\TagEvent` now delivers an instance of FieldTag that has only the added or removed tags. You will most likely **need to update your event handlers**. Here is an example of a diff.

```
- if ('some_tag' === $event->getTag()) {
+ if ($event->getFieldTag()->hasTag('some_tag')) {
```

### Deprecated

- `\Drupal\field_tag\FieldTagService::normalizeFieldTagValue`. Use `implode(', ', \Drupal\field_tag\Tags::create($value)->all());`
- `\Drupal\field_tag\FieldTagService::doesEntityUseFieldTags`. Use `\Drupal\field_tag\FieldTagService::getTaggedFieldDefinitionsByEntity()` cast to boolean
- `\Drupal\field_tag\FieldTagService::getFieldTagsAsArray`. Use `Tags::create($value)->all()` instead.
- `\Drupal\field_tag\Event\TagEvent::getEntity` use `\Drupal\field_tag\Event\TagEvent::getFieldTag->getParentEntity()` instead.
- `\Drupal\field_tag\Event\TagEvent::getTag` use `\Drupal\field_tag\Event\TagEvent::getFieldTag()->getValue()` instead.

### Removed

- lorem

### Fixed

- lorem

### Security

- lorem

## [0.3.0] - 2022-02-09

### Added

- Dispatch event `\Drupal\field_tag\Event\FieldTagEvents::TAG_ADDED` when a tag is added to a parent.
- Dispatch event `\Drupal\field_tag\Event\FieldTagEvents::TAG_REMOVED` when a tag is removed from a parent.

## [0.2.0] - 2022-01-18

### Added

- Field tag paragraphs module
- `FieldTag::removeTag()` method.

## [0.0.19] - 2020-04-22

### Fixed

- More bugs that might loose the field tags during certain operations.

### Added

- Manual tests for QA.

## [0.0.17] - 2020-04-16

### Fixed

- A bug that might loose the field tags for an field item, on multiple item fields, if items with lower deltas were removed via AJAX.

## [8.x-0.0.13] - 2020-03-16

### Changed

- `loadFromParent` has been replaced by `loadByParentField`.
- `\Drupal\field_tag\FieldTagService::attachTags` now sets the FieldTag instance as `$item->fieldTag` instead of `$item->field_tag`. The latter should only be used when you are setting the value, as this is what will be saved when the entity is saved.
