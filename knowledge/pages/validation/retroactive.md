<!--
id: retroactive
tags: ''
-->

# Retroactive Validation

Adding [validation rules](@validation) to a site that already has tags? First find out which tags are in use and where, so the rules fit the content and don't reject pages that are fine. These queries run against the `field_tag` table; the column names in their results match the rule criteria (`only_on_entities` is `Rule::ENTITY`, and so on).

Every tag, with the entity type and field it is used on, for any host entity type:

```sql
select distinct tag           as tag_value,
                parent_entity as only_on_entities,
                field_name    as only_on_fields
from field_tag
where deleted < 1
order by tag_value;
```

Each row's `tag` holds all of one item's tags, comma-separated, so a result can read `hero,thumb`.

The bundles live in each entity type's own table. Here are nodes and paragraphs:

```sql
select distinct tag           as tag_value,
                parent_entity as only_on_entities,
                n.type        as only_on_bundles,
                field_name    as only_on_fields
from field_tag ft
         join node n on n.nid = ft.parent_id
where deleted < 1
  and parent_entity = 'node'
order by tag_value;
```

```sql
select distinct tag           as tag_value,
                parent_entity as only_on_entities,
                p.type        as only_on_bundles,
                field_name    as only_on_fields
from field_tag ft
         join paragraphs_item p on p.id = ft.parent_id
where deleted < 1
  and parent_entity = 'paragraph'
order by tag_value;
```

Then you can analyze single tags with something like this; notice the `tag like...` addition.

```sql
select distinct tag           as tag_value,
                parent_entity as only_on_entities,
                n.type        as only_on_bundles,
                field_name    as only_on_fields
from field_tag ft
         join node n on n.nid = ft.parent_id
where deleted < 1
  and parent_entity = 'node'
  and tag like "%vimeo%";
```
