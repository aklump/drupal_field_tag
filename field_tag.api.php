<?php

/**
 * @file
 * Defines the API functions provided by the field_tag module.
 */

// There are two classes to consider when working with field tags.  The
// low-level class \Drupal\field_tag\Tags is purely utilitarian and has no
// dependencies and may be more intuitive in some cases; it has no concept of
// host entity.  The other class, which represents the FieldTag entity is
// \Drupal\field_tag\Entity\FieldTag and should also be taken into account.

/**
 * Create a field tag object attached to a host entity.
 *
 * The object is not saved. To save tags, set ->field_tag on the item instead
 * (below); a save of the host entity keeps one row per item.
 */
$instance = \Drupal\field_tag\Entity\FieldTag::createFromTags(
  \Drupal\field_tag\Tags::create('foo,bar'),
  $host_entity,
  'field_foo',
);

/**
 * Create a field tag object by array
 */
$array_of_tags = ['foo', 'bar'];
$instance = \Drupal\field_tag\Entity\FieldTag::createFromTags(
  \Drupal\field_tag\Tags::create(...$array_of_tags),
  $host_entity,
  'field_foo',
);
TRUE === $instance->hasTag('foo');

/**
 * Programmatically tagging fields.
 *
 * Set ->field_tag on the item, then save the host entity. The string replaces the
 * item's tags; an empty string removes them. Items you don't give a field_tag
 * keep their tags. Changing ->fieldTag saves nothing.
 */
$entity->get('field_images')->get(0)->field_tag = 'foo, bar, baz';
$entity->get('field_images')->get(1)->field_tag = '';
$entity->save();

/**
 * Reading an item's tags.
 *
 * A loaded entity already carries its tags: each item of a tagged field has
 * ->fieldTag, a FieldTag entity, or NULL when the item has no tags.
 */
foreach ($entity->get('field_images') as $delta => $item) {
  if ($field_tag_entity = $item->fieldTag) {
    // Check for one tag; not case-sensitive.
    $has_tag = $field_tag_entity->hasTag('hero');

    // The tags as a string; both yield the same result.
    $value = $field_tag_entity->getValue();
    $value = (string) $field_tag_entity;

    // The tags as an array.
    $tags = $field_tag_entity->all();
  }
}

/**
 * The stored tags of one field, keyed by position (delta).
 *
 * Items without tags are absent from the array.
 */
$by_delta = \Drupal::service('field_tag')
  ->getFieldTagsByItem($entity, 'field_images');
$hero_is_first = isset($by_delta[0]) && $by_delta[0]->hasTag('hero');

/**
 * Get the file URI of the first image tagged 'hero'.
 *
 * getItemsTaggedBy() returns the field items, keyed by position (delta).
 */
$hero_items = \Drupal::service('field_tag')
  ->getItemsTaggedBy('hero', 'field_images', $node);
$hero_item = reset($hero_items);
if ($hero_item && ($image_file = $hero_item->entity)) {
  $uri = $image_file->getFileUri();
}

/**
 * Check whether a paragraph is tagged on its host.
 *
 * In this example, a node has a paragraph reference field, field_paragraphs,
 * and tagging is set up on that field (on the node, not on the paragraph).
 * Given the paragraph, check whether its host tagged it 'golden'.
 */
$is_golden = FALSE;
foreach (\Drupal::service('field_tag')->getFieldTagsByParagraph($paragraph) as $field_tag) {
  if ($field_tag->hasTag('golden')) {
    $is_golden = TRUE;
  }
}

/**
 * Use a tag on a paragraph as its HTML id.
 *
 * Find the first tag that begins with '#', such as "#downloads", entered on
 * the host's reference field.
 */
$tags = [];
foreach (\Drupal::service('field_tag')->getFieldTagsByParagraph($paragraph) as $field_tag) {
  $tags = array_merge($tags, $field_tag->all());
}
$anchors = array_values(array_filter($tags, fn(string $tag) => str_starts_with($tag, '#')));
$id = $anchors ? substr($anchors[0], 1) : NULL;

/**
 * Implements hook_field_tag_tags_info().
 *
 * Provides information about the available field tags and facilitates grouping.
 *
 * @return array
 *   An array with these keys:
 *   - types
 *   - tags
 *   Types should be keyed by the machine name that is used to key the tags
 *   array.  Each value in types should contain:
 *   - name string|\Drupal\Core\StringTranslation\TranslatableMarkup The name
 *   of the group.
 *   - description string|\Drupal\Core\StringTranslation\TranslatableMarkup The
 *   description of the group. Tags should be keyed by the type and each type
 *   array is an array of tags with the following keys:
 *   - tag string|\Drupal\Core\StringTranslation\TranslatableMarkup The
 *   lowercase tag value.
 *   - description string|\Drupal\Core\StringTranslation\TranslatableMarkup A
 *   description of the tag, how it is used, examples, links, etc.
 */
function hook_field_tag_tags_info() {
  return [
    'types' => [
      'visibility' => [
        'name' => t('Visibility'),
        'description' => t('Affect the visibility and/or device visibility.'),
      ],
      'image' => [
        'name' => t('Image'),
        'description' => t('Field tags that apply to images.'),
      ],
    ],
    'tags' => [
      'layout' => [
        [
          'tag' => '1 of foo',
          'description' => t('Tags that follow this pattern define a group that is sequenced every page load; only one item is loaded per HTTP request.  You can see this at work on Sanctuaries of Silence (/node/9146), it\'s how we get a different VR experience to show up on each load.  The group `{id}` can be any arbitrary value, e.g. "vr", "foo", "bar".'),
        ],
        [
          'tag' => '#foo',
          'description' => t('Where <code>foo</code> is an HTML ID, e.g., <code>#downloads</code>.  See _Creating HTML Anchors Using Tags_.'),
        ],
      ],
      'language' => [
        [
          'tag' => 'english',
          'description' => t('Indicates the tagged item is in the English language.  Used for downloads and resources.'),
        ],
        [
          'tag' => 'spanish',
          'description' => t('Indicates the tagged item is in the Spanish language.  Used for downloads and resources.'),
        ],
      ],
    ],
  ];
}

/**
 * Allow extensions to provide tag usage rules for entities and fields.
 *
 * @return \Drupal\field_tag\Rule\Rule[]
 */
function hook_field_tag_validation_rules(): array {
  return [
    (new \Drupal\field_tag\Rule\Rule())
      ->condition(\Drupal\field_tag\Rule\Rule::TAG_VALUE, 'thumb')
      ->condition(\Drupal\field_tag\Rule\Rule::ENTITY, 'node')
      ->condition(\Drupal\field_tag\Rule\Rule::BUNDLE, [
        'page',
        'blog_entry',
      ], 'in')
      ->condition(\Drupal\field_tag\Rule\Rule::HAS_FIELD, 'field_photos')
      ->require(\Drupal\field_tag\Rule\Rule::TAG_MIN_PER_FIELD, 1),

    (new \Drupal\field_tag\Rule\Rule())
      ->condition(\Drupal\field_tag\Rule\Rule::TAG_REGEX, '/^(english|spanish|french)$/')
      ->require(\Drupal\field_tag\Rule\Rule::ENTITY, 'node')
      ->require(\Drupal\field_tag\Rule\Rule::TAGGED_FIELD, 'field_articles'),
  ];
}
