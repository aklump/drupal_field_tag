<?php

namespace Drupal\field_tag;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Field\FieldItemInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\file\Plugin\Field\FieldType\FileItem;

final class WidgetHandler {

  /**
   * @var \Drupal\Core\Field\FieldItemListInterface
   */
  private $itemList;

  /**
   * @var \Drupal\Core\Session\AccountInterface
   */
  private $account;

  /**
   * @var \Drupal\Core\Entity\EntityInterface|NULL
   */
  private $entity;

  /**
   * @var string
   */
  private $fieldName;

  /**
   * @var \Drupal\Core\Form\FormStateInterface
   */
  private FormStateInterface $formState;

  public function __construct(FormStateInterface $form_state, array $context, AccountInterface $account) {
    $this->formState = $form_state;
    $this->itemList = $context['items'];
    $this->account = $account;
    $this->entity = $context['items']->getParent();
    if ($this->entity) {
      $this->entity = $context['items']->getParent()->getEntity();
    }
    $field_definition = $this->itemList->getFieldDefinition();
    $this->fieldName = $field_definition->getName();
  }

  /**
   * The default value of each row's tag input, keyed by delta.
   *
   * Each row gets its own item's value: the item's "field_tag" when it states
   * one (an entity being built from a submitted form), otherwise the tag
   * stored for that item (matched by item key, not position). Values are never
   * taken from other rows, so a reorder or an AJAX rebuild can't move them.
   *
   * After the first build, Form API uses each input's own submitted value,
   * which travels with its row; these defaults matter for new rows.
   *
   * @return string[]
   *   Rows that should show an input, keyed by delta; '' for untagged.
   */
  public function getValues(): array {
    $stored = $this->getStoredValues();
    $values = [];
    foreach ($this->itemList as $item) {
      $delta = $item->getName();
      if (!is_numeric($delta) || !$this->showFieldTagInputByFieldItem($item)) {
        continue;
      }
      $item_values = $item->getValue();
      $value = is_array($item_values) && isset($item_values['field_tag'])
        ? (string) $item_values['field_tag']
        : ($stored[$delta] ?? '');
      // For the widget we want to have ", " separation.
      $values[$delta] = implode(', ', Tags::create($value)->all());
    }
    if (!$values) {
      // An empty field still offers an input on its first row.
      $values[0] = '';
    }

    return $values;
  }

  /**
   * @return array
   *   All stored values keyed by delta.
   */
  private function getStoredValues(): array {
    $stored_values = [];
    if (!$this->entity || $this->entity->isNew()) {
      return $stored_values;
    }
    $by_delta = \Drupal::service('field_tag')
      ->getFieldTagsByItem($this->entity, $this->fieldName);
    foreach ($this->itemList as $item) {
      $delta = $item->getName();
      $stored_values[$delta] = isset($by_delta[$delta]) ? $by_delta[$delta]->getValue() : '';
    }

    return $stored_values;
  }

  /**
   * Determine if a field item should be tagged when it's empty.
   *
   * @param \Drupal\Core\Field\FieldItemInterface $item
   *
   *
   * @return bool
   */
  private function showFieldTagInputByFieldItem(FieldItemInterface $item): bool {
    // Empty file items are waiting for an upload, the UI looks cluttering when
    // the tagging input is there as well, therefore I will suppress them in
    // that state.
    if ($item instanceof FileItem) {
      // Note: at the time of writing FileItem::isEmpty() did not work
      // correctly, so I have to do a check here to really see if it's an empty
      // FileItem or not.
      if (empty($item->fids)) {
        return FALSE;
      }

      return TRUE;
    }

    return TRUE;
  }

  public function getSettings(): array {
    return $this->itemList->getFieldDefinition()
      ->getThirdPartySettings('field_tag');
  }

  public function access(): AccessResultInterface {
    $field_definition = $this->itemList->getFieldDefinition();
    if (!$field_definition instanceof FieldConfig) {
      return AccessResult::forbidden();
    }
    $settings = $field_definition->getThirdPartySettings('field_tag');
    if (empty($settings['enabled'])) {
      return AccessResult::forbidden();
    }

    return AccessResult::allowedIfHasPermission($this->account, 'access field tag inputs');
  }

}
