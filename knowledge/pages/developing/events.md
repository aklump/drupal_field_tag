<!--
id: events
tags: ''
-->

# Tag-Related Events

To react when tags are added or removed, subscribe to `\Drupal\field_tag\Event\FieldTagEvents::TAG_ADDED` and `\Drupal\field_tag\Event\FieldTagEvents::TAG_REMOVED`.

Each event is a `\Drupal\field_tag\Event\TagEvent`. `$event->getFieldTag()` is a copy of the item's row that holds **only the tags that changed**, not all of the item's tags. Get the host entity (the entity that holds the field) from it with `->getParentEntity()`.

```php
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\field_tag\Event\FieldTagEvents;
use Drupal\field_tag\Event\TagEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class HighlightsSubscriber implements EventSubscriberInterface {

  public function __construct(private CacheTagsInvalidatorInterface $cacheTagsInvalidator) {}

  public static function getSubscribedEvents(): array {
    return [
      FieldTagEvents::TAG_ADDED => 'invalidateBlockCache',
      FieldTagEvents::TAG_REMOVED => 'invalidateBlockCache',
    ];
  }

  public function invalidateBlockCache(TagEvent $event): void {
    // The "highlights" block (id 17) lists items tagged "highlights", so
    // rebuild it when that tag is added or removed anywhere.
    if ($event->getFieldTag()->hasTag('highlights')) {
      $this->cacheTagsInvalidator->invalidateTags(['block_content:17']);
    }
  }

}
```

## When events fire

| What happens | Events |
|---|---|
| A host entity is saved and an item's tags change | `TAG_ADDED` for the tags added, `TAG_REMOVED` for those removed. |
| A host entity is saved and no tags change | None. |
| An item is removed from the field, or its tags are cleared | `TAG_REMOVED` with the tags it had. |
| A host entity is deleted | `TAG_REMOVED` for each of its rows, which are deleted. |
| A tagged field's storage is deleted | None. Its rows are kept and flagged `deleted = 1`. |
| `drush updb` converts 0.x rows | None. |
