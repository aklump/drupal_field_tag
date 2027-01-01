<?php

declare(strict_types=1);

namespace Drupal\Tests\field_tag\Kernel;

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\node\NodeInterface;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;

/**
 * Opens and submits the node edit form the way a browser does, in two steps.
 */
trait FormTestTrait {

  /**
   * Show field_related and field_lines on the article edit form.
   */
  protected function setUpForm(): void {
    // The form shows when the node was last saved.
    $this->installConfig(['system']);
    // Everything the field's settings form stores when tagging is turned on.
    foreach (['field_related', 'field_lines'] as $field_name) {
      $field = FieldConfig::loadByName('node', 'article', $field_name);
      foreach (['title' => 'Tags', 'description' => '', 'placeholder' => '', 'weight' => 10, 'required' => FALSE] as $key => $value) {
        $field->setThirdPartySetting('field_tag', $key, $value);
      }
      $field->save();
    }
    EntityFormDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'article',
      'mode' => 'default',
      'status' => TRUE,
    ])
      ->setComponent('field_related', ['type' => 'entity_reference_autocomplete'])
      ->setComponent('field_lines', ['type' => 'string_textfield'])
      ->save();
  }

  /**
   * Log in as a new user.
   *
   * @param string[] $permissions
   *   The permissions of the user's only role.
   */
  protected function logInWith(array $permissions): void {
    static $count = 0;
    $count++;
    $role = Role::create(['id' => "role_$count", 'label' => "Role $count"]);
    foreach ($permissions as $permission) {
      $role->grantPermission($permission);
    }
    $role->save();
    // User 1 has every permission; make sure this isn't it.
    $user = User::create(['uid' => 100 + $count, 'name' => "user_$count", 'status' => 1, 'roles' => [$role->id()]]);
    $user->save();
    $this->container->get('current_user')->setAccount($user);
  }

  /**
   * Open the edit form.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node as this editor loaded it; the form gets its own copy.
   *
   * @return array
   *   What the browser would send back: keys are field names, then deltas.
   */
  protected function openForm(NodeInterface $node): array {
    $form = $this->container->get('entity.form_builder')->getForm(clone $node);
    $input = ['title' => [['value' => $form['title']['widget'][0]['value']['#value']]]];
    foreach (['field_related' => 'target_id', 'field_lines' => 'value'] as $field_name => $property) {
      foreach ($form[$field_name]['widget'] as $delta => $element) {
        if (!is_int($delta)) {
          continue;
        }
        // The autocomplete shows "Label (ID)"; programmed input takes the same.
        $input[$field_name][$delta][$property] = $element[$property]['#value'];
        if (isset($element['field_tag'])) {
          $input[$field_name][$delta]['field_tag'] = $element['field_tag']['#value'];
        }
      }
    }

    return $input;
  }

  /**
   * Submit the edit form.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node as this editor loaded it.
   * @param array $input
   *   The return value of ::openForm(), with any edits made to it.
   *
   * @return \Drupal\Core\Form\FormStateInterface
   *   The submitted form's state; check its errors.
   */
  protected function submitForm(NodeInterface $node, array $input): FormStateInterface {
    $form_object = $this->container->get('entity_type.manager')
      ->getFormObject('node', 'default')
      ->setEntity(clone $node);
    $form_state = new FormState();
    $form_state->setValues($input + ['op' => 'Save']);
    $this->container->get('form_builder')->submitForm($form_object, $form_state);

    return $form_state;
  }

  /**
   * Submit the edit form as a browser's POST, not as programmed input.
   *
   * Only here does Form API treat an input the browser didn't send as missing.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node as this editor loaded it.
   * @param array $input
   *   The return value of ::openForm(), with any edits made to it.
   * @param callable $before_save
   *   Called once the form is built and validated, before it is saved.
   *
   * @return \Drupal\Core\Form\FormStateInterface
   *   The submitted form's state.
   */
  protected function submitAsBrowser(NodeInterface $node, array $input, callable $before_save): FormStateInterface {
    $form_object = $this->container->get('entity_type.manager')
      ->getFormObject('node', 'default')
      ->setEntity(clone $node);
    $form_state = (new FormState())->setFormObject($form_object)->disableRedirect();
    $form_id = $form_object->getFormId();
    $form_state->setMethod('POST')->setRequestMethod('POST');
    $form_state->setUserInput($input + ['form_id' => $form_id, 'op' => 'Save']);
    $form_state->set('field_tag_test_before_save', $before_save);
    $form_builder = $this->container->get('form_builder');
    $form = $form_builder->retrieveForm($form_id, $form_state);
    // The CSRF token isn't under test.
    $form['#token'] = FALSE;
    array_unshift($form['actions']['submit']['#submit'], [static::class, 'runBeforeSave']);
    $form_builder->prepareForm($form_id, $form, $form_state);
    $form_builder->processForm($form_id, $form, $form_state);

    return $form_state;
  }

  /**
   * Submit handler: run the callback given to ::submitAsBrowser().
   *
   * @param array $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form's state.
   */
  public static function runBeforeSave(array $form, FormStateInterface $form_state): void {
    ($form_state->get('field_tag_test_before_save'))();
  }

}
