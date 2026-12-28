<!--
id: validation
tags: api
-->

# Tag Validation Rules

Without rules, an editor can type any tag on any tagged field. Rules let you require tags, limit how often a tag is used, or keep a tag to certain entity types, bundles or fields. A rule that is broken shows as an error on the edit form, and the entity isn't saved.

## Write rules

Return them from `hook_field_tag_validation_rules()`, then rebuild Drupal's caches. Rebuild them again after every rule change.

```php
use Drupal\field_tag\Rule\Rule;

/**
 * Implements hook_field_tag_validation_rules().
 */
function my_module_field_tag_validation_rules(): array {
  return [
    // Every blog entry needs exactly one image tagged "thumb".
    (new Rule())
      ->condition(Rule::BUNDLE, 'blog_entry')
      ->condition(Rule::HAS_FIELD, 'field_images')
      ->require(Rule::TAG_VALUE, 'thumb')
      ->require(Rule::TAG_MIN_PER_FIELD, 1)
      ->require(Rule::TAG_MAX_PER_FIELD, 1),

    // The language tags may only be used on field_articles of nodes.
    (new Rule())
      ->condition(Rule::TAG_REGEX, '/^(english|spanish|french)$/')
      ->require(Rule::ENTITY, 'node')
      ->require(Rule::TAGGED_FIELD, 'field_articles'),
  ];
}
```

The rules are [entity and field constraints](https://www.drupal.org/docs/drupal-apis/entity-api/entity-validation-api/entity-validation-api-overview); see `\Drupal\field_tag\Plugin\Validation\Constraint\FieldTagConstraint`.

## How a rule is read

A rule has two parts:

1. **Conditions** say when the rule applies. It applies only when **every** condition is true; otherwise it is skipped.
1. **Requirements** say what must then be true. **Every** requirement must hold, or the rule is broken.

Each criterion may be used once per rule. `TAG_VALUE` and `TAG_REGEX` can't be used together. A value can be a list when the operator is `'in'`:

```php
->condition(Rule::BUNDLE, ['page', 'blog_entry'], 'in')
```

## Conditions

| Criterion | The rule applies when… |
|---|---|
| `Rule::TAG_VALUE` | the tag is used in this scope. |
| `Rule::TAG_REGEX` | a tag matching this regular expression is used. |
| `Rule::ENTITY` | the host entity is of this type (`node`, `paragraph`…). |
| `Rule::BUNDLE` | the host entity is of this bundle. |
| `Rule::HAS_FIELD` | the field being checked is this one. |
| `Rule::CALLABLE` | your function returns `TRUE` (below). |

## Requirements

| Criterion | Requires… |
|---|---|
| `Rule::TAG_VALUE`, `Rule::TAG_REGEX` | Which tag the counts below are about. |
| `Rule::ENTITY` | The tag is used only on this entity type. |
| `Rule::BUNDLE` | The tag is used only on this bundle. |
| `Rule::TAGGED_FIELD` | The tag is used only on this field. |
| `Rule::TAG_MIN_PER_ENTITY`, `Rule::TAG_MAX_PER_ENTITY` | At least, or at most, this many uses on the host entity, across all its fields. |
| `Rule::TAG_MIN_PER_FIELD`, `Rule::TAG_MAX_PER_FIELD` | At least, or at most, this many uses in the field. |
| `Rule::TAG_MIN_PER_ITEM` | At least this many uses on each item. |

`Rule::TAG_MAX_PER_ITEM` is accepted but not yet checked.

## When rules are checked

When the entity is validated. An entity form validates on every submit, so editors see the error on the form. Code that saves an entity directly is not checked unless it calls `$entity->validate()` first.

## A condition of your own

`Rule::CALLABLE` takes a function of the host entity and the field being checked; either may be `NULL`. The rule applies only if it returns `TRUE`; returning nothing counts as `FALSE`. A rule may have one callable.

```php
$callable = function (
  ?\Drupal\Core\Entity\EntityInterface $entity,
  ?\Drupal\Core\Field\FieldItemListInterface $item_list
): bool {
  // Only published content needs the tag.
  return $entity instanceof \Drupal\Core\Entity\EntityPublishedInterface
    && $entity->isPublished();
};

$rule = (new Rule())
  ->condition(Rule::CALLABLE, $callable)
  ->require(Rule::TAG_VALUE, 'foo')
  ->require(Rule::TAG_MIN_PER_ENTITY, 1);
```

See [Required Tags](@required_tags) for worked examples, and [Retroactive Validation](@retroactive) for finding the tags already in use before you write rules.
