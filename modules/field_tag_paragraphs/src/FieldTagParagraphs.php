<?php

namespace Drupal\field_tag_paragraphs;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Field\EntityReferenceFieldItemList;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\field\FieldConfigInterface;
use Drupal\field_tag\FieldTagService;
use Drupal\field_tag\Tags;

/**
 * Provide functionality to the field_tag_paragraphs module.
 */
class FieldTagParagraphs {

  use StringTranslationTrait;

  /**
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * @var \Drupal\field_tag\FieldTagService
   */
  protected $fieldTagService;

  /**
   * @var \Drupal\Core\Messenger\MessengerInterface
   */
  protected $messenger;

  /**
   * @var \Drupal\Core\Entity\EntityTypeBundleInfoInterface
   */
  protected $entityTypeBundleInfo;

  /**
   * @var \Drupal\Core\Extension\ModuleHandlerInterface
   */
  protected $moduleHandler;

  /**
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   * @param \Drupal\field_tag\FieldTagService $field_tag_service
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   */
  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    FieldTagService $field_tag_service,
    MessengerInterface $messenger,
    EntityTypeBundleInfoInterface $entity_type_bundle_info,
    ModuleHandlerInterface $module_handler
  ) {
    $this->entityTypeManager = $entity_type_manager;
    $this->fieldTagService = $field_tag_service;
    $this->messenger = $messenger;
    $this->entityTypeBundleInfo = $entity_type_bundle_info;
    $this->moduleHandler = $module_handler;
  }

  /**
   * Look in field on entity for any tags that say to create paragraphs.
   *
   * Only tags an item states (its "field_tag" value, as a submitted form sets
   * it) are read. All commands in the field are collected first, then the list
   * is rebuilt once, so several commands in one save each act on their own
   * item. A command's tag is removed from its item; the new paragraphs are
   * untagged. Bundles are inserted in the order written: "add a+b after"
   * gives item, a, b; "add a+b before" gives a, b, item.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The parent entity to process.
   * @param \Drupal\field\FieldConfigInterface $field_config
   *   The field on $entity to look through for action tags.
   */
  public function processEntityField(EntityInterface $entity, FieldConfigInterface $field_config) {
    $items = $entity->get($field_config->getName());
    if (!$items instanceof EntityReferenceFieldItemList || $items->isEmpty()) {
      return;
    }

    $plans = [];
    foreach ($items as $delta => $item) {
      $tags = $this->fieldTagService->normalizeItemFieldTag($item);
      if (empty($tags)) {
        continue;
      }
      // TODO Expose this pattern via settings.
      $matches = [];
      Tags::create($tags)->match('/^add (.+) (before|after)$/i', $matches);
      foreach ($matches as [$original_tag, $subject, $location]) {
        $bundles = $this->resolveBundles($original_tag, $subject);
        if ($bundles === NULL) {
          continue;
        }
        $plans[$delta][strtolower($location)][] = [$original_tag, $bundles];
      }
    }
    if (!$plans) {
      return;
    }

    try {
      $stack = [];
      foreach ($items->getValue() as $delta => $value) {
        $before = $after = [];
        $tags = Tags::create((string) ($value['field_tag'] ?? ''));
        foreach ($plans[$delta]['before'] ?? [] as [$original_tag, $bundles]) {
          array_push($before, ...$this->createParagraphs($original_tag, $bundles));
          $tags = $tags->diff(Tags::create($original_tag));
        }
        foreach ($plans[$delta]['after'] ?? [] as [$original_tag, $bundles]) {
          array_push($after, ...$this->createParagraphs($original_tag, $bundles));
          $tags = $tags->diff(Tags::create($original_tag));
        }
        if (isset($plans[$delta])) {
          $value['field_tag'] = (string) $tags;
        }
        array_push($stack, ...$before, ...[$value], ...$after);
      }
      $items->setValue($stack);
    }
    catch (\Exception $exception) {
      \Drupal::logger('field_tag_paragraphs')->error('@message', ['@message' => $exception->getMessage()]);
      $this->messenger->addError($this->t('Processing field tag actions has failed due to an unknown reason.'));
    }
  }

  /**
   * The paragraph bundles a command names, or NULL when one is invalid.
   */
  protected function resolveBundles(string $original_tag, string $subject): ?array {
    // Look for Emmet-like syntax, e.g. "add foo*3 after".
    $subject = preg_replace_callback('/^(.+)(?:\*(\d))$/', function ($multiplication) {
      return implode('+', array_fill(0, $multiplication[2], $multiplication[1]));
    }, $subject);

    // Explode Emmet-like syntax, e.g. "add foo+bar+baz after".
    $bundles = [];
    $all = $this->entityTypeBundleInfo->getAllBundleInfo()['paragraph'] ?? [];
    foreach (explode('+', $subject) as $bundle) {
      $this->moduleHandler->alter('field_tag_paragraphs_bundle', $bundle, $original_tag);
      if (!isset($all[$bundle])) {
        $this->messenger->addError($this->t('The command %command references an invalid paragraph bundle: %bundle.', [
          '%command' => $original_tag,
          '%bundle' => $bundle,
        ]));

        return NULL;
      }
      $bundles[] = $bundle;
    }

    return $bundles;
  }

  /**
   * Create and save one paragraph per bundle.
   *
   * @return array[]
   *   Field item values for the new paragraphs, untagged.
   */
  protected function createParagraphs(string $original_tag, array $bundles): array {
    $all = $this->entityTypeBundleInfo->getAllBundleInfo()['paragraph'];
    $values = [];
    foreach ($bundles as $bundle) {
      $paragraph = $this->entityTypeManager
        ->getStorage('paragraph')
        ->create([
          'type' => $bundle,
          // This can be read in hook_entity_presave to augment the paragraph
          // with additional fields at the custom level.
          '_field_tag_paragraphs' => ['field_tag' => $original_tag],
        ]);
      $paragraph->save();
      $this->messenger->addStatus($this->t('%label paragraph has been created.', [
        '%label' => $all[$bundle]['label'],
      ]));
      $values[] = ['entity' => $paragraph, 'field_tag' => ''];
    }

    return $values;
  }

}
