<!--
id: issues
tags: ''
-->

# Known Issues

## Empty Items Can't Be Tagged

If you type a tag on an empty item, such as an empty text field, and save, the tag is not saved. Drupal drops empty items when it saves, so there is no item to hold the tag.

![An empty text item with the tag "lorem" typed in](../../images/issue1.png)

Likewise, if you empty a tagged item on the edit form and save, the item is dropped and its tag goes with it.
