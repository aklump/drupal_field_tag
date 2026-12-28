<!--
id: tag_help
tags: ''
-->

# Documenting Your Tags for Editors

Tags only mean something because your code looks for them, so editors need to know which ones exist. On a node edit form with at least one tagged field, field_tag adds two panels to the sidebar:

- **Tags used** lists every tag on this node.
- **Tags help** lists the tags your site documents, grouped by type, each with its description.

Both can be moved or turned off under _Manage form display_ for each content type (_Field tags used_ and _Field tag list_). They appear on node forms only.

## Describe your tags

Implement `hook_field_tag_tags_info()`. It returns the groups (`types`) and the tags in each:

```php
/**
 * Implements hook_field_tag_tags_info().
 */
function my_module_field_tag_tags_info(): array {
  return [
    'types' => [
      'image' => [
        'name' => t('Image'),
        'description' => t('Tags that apply to images.'),
      ],
    ],
    'tags' => [
      'image' => [
        [
          'tag' => 'hero',
          'description' => t('The large image at the top of the page.'),
        ],
        [
          'tag' => 'thumb',
          'description' => t('The image used in teasers.'),
        ],
        [
          'tag' => '#{id}',
          'description' => t('Gives the item an HTML ID, for linking to it.'),
          'match' => '/^#.+/',
        ],
      ],
    ],
  ];
}
```

For a tag that takes a value, such as `#{id}`, give a `match` regular expression: the tags it matches count as documented.

field_tag adds two groups of its own:

- **Unused:** documented tags that no item has.
- **Undocumented:** tags on items that nothing documents. Use it to find typos and tags your code no longer reads.

`hook_field_tag_tags_info_alter()` can change the result. It is cached, so rebuild Drupal's caches after changing your hook.
