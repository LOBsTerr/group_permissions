<?php

/**
 * @file
 * Post update functions for group permissions.
 */

use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Enable revisions.
 */
function group_permissions_post_update_convert_to_revisionable(&$sandbox = NULL) {
  $entity_definition_update_manager = \Drupal::entityDefinitionUpdateManager();
  $last_installed_schema_repository = \Drupal::service('entity.last_installed_schema.repository');

  $entity_type_id = 'group_permission';

  // Update entity type to add revisions settings.
  $group_permission_type = $entity_definition_update_manager->getEntityType($entity_type_id);
  $field_definitions = $last_installed_schema_repository->getLastInstalledFieldStorageDefinitions($entity_type_id);

  $group_permission_type->set('revision_table', 'group_permission_revision');

  $field_definitions['permissions']->setRevisionable(TRUE);
  $field_definitions['gid']->setRevisionable(FALSE);

  $field_definitions['revision_id'] = BaseFieldDefinition::create('integer')
    ->setName('revision_id')
    ->setTargetEntityTypeId($entity_type_id)
    ->setTargetBundle(NULL)
    ->setLabel(new TranslatableMarkup('Revision ID'))
    ->setReadOnly(TRUE)
    ->setSetting('unsigned', TRUE);

  $field_definitions['revision_default'] = BaseFieldDefinition::create('boolean')
    ->setName('revision_default')
    ->setTargetEntityTypeId($entity_type_id)
    ->setTargetBundle(NULL)
    ->setLabel(new TranslatableMarkup('Default revision'))
    ->setDescription(new TranslatableMarkup('A flag indicating whether this was a default revision when it was saved.'))
    ->setStorageRequired(TRUE)
    ->setInternal(TRUE)
    ->setTranslatable(FALSE)
    ->setRevisionable(TRUE);

  $field_definitions['revision_created'] = BaseFieldDefinition::create('created')
    ->setName('revision_created')
    ->setTargetEntityTypeId($entity_type_id)
    ->setTargetBundle(NULL)
    ->setLabel(new TranslatableMarkup('Revision create time'))
    ->setDescription(new TranslatableMarkup('The time that the current revision was created.'))
    ->setRevisionable(TRUE);
  $field_definitions['revision_user'] = BaseFieldDefinition::create('entity_reference')
    ->setName('revision_user')
    ->setTargetEntityTypeId($entity_type_id)
    ->setTargetBundle(NULL)
    ->setLabel(new TranslatableMarkup('Revision user'))
    ->setDescription(new TranslatableMarkup('The user ID of the author of the current revision.'))
    ->setSetting('target_type', 'user')
    ->setRevisionable(TRUE);
  $field_definitions['revision_log_message'] = BaseFieldDefinition::create('string_long')
    ->setName('revision_log_message')
    ->setTargetEntityTypeId($entity_type_id)
    ->setTargetBundle(NULL)
    ->setLabel(new TranslatableMarkup('Revision log message'))
    ->setDescription(new TranslatableMarkup('Briefly describe the changes you have made.'))
    ->setRevisionable(TRUE)
    ->setDefaultValue('');

  $keys = $group_permission_type->getKeys();
  $keys['revision'] = 'revision_id';
  $group_permission_type->set('entity_keys', $keys);

  $revisions_metadata_keys = [
    'revision_user' => 'revision_user',
    'revision_created' => 'revision_created',
    'revision_log_message' => 'revision_log_message',
    'revision_default' => 'revision_default',
  ];
  $group_permission_type->set('revision_metadata_keys', $revisions_metadata_keys);

  $entity_definition_update_manager->updateFieldableEntityType($group_permission_type, $field_definitions, $sandbox);
}

/**
 * Add the status field.
 */
function group_permissions_post_update_add_status_field(&$sandbox = NULL) {
  $entity_definition_update_manager = \Drupal::entityDefinitionUpdateManager();

  $entity_type_id = 'group_permission';

  $group_permission_type = $entity_definition_update_manager->getEntityType($entity_type_id);

  // Add the 'published' entity key to the taxonomy_term entity type.
  $keys = $group_permission_type->getKeys();
  $keys['published'] = 'status';
  $group_permission_type->set('entity_keys', $keys);

  $entity_definition_update_manager->updateEntityType($group_permission_type);

  // Add the status field.
  $status = BaseFieldDefinition::create('boolean')
    ->setLabel(t('Publishing status'))
    ->setDescription(t('A boolean indicating the published state.'))
    ->setRevisionable(TRUE)
    ->setTranslatable(TRUE)
    ->setDefaultValue(TRUE)
    ->setInitialValue(TRUE);

  $entity_definition_update_manager->installFieldStorageDefinition($group_permission_type->getKey('published'), $entity_type_id, $entity_type_id, $status);
}

/**
 * Add created, changed, owner fields.
 */
function group_permissions_post_update_add_content_fields(&$sandbox = NULL) {
  $entity_definition_update_manager = \Drupal::entityDefinitionUpdateManager();

  $entity_type_id = 'group_permission';

  $group_permission_type = $entity_definition_update_manager->getEntityType($entity_type_id);

  // Add the 'published' entity key to the taxonomy_term entity type.
  $keys = $group_permission_type->getKeys();
  $keys['owner'] = 'uid';
  $group_permission_type->set('entity_keys', $keys);

  $entity_definition_update_manager->updateEntityType($group_permission_type);

  $created = BaseFieldDefinition::create('created')
    ->setLabel(new TranslatableMarkup('Created on'))
    ->setDescription(new TranslatableMarkup('The time that the group permissions were created.'))
    ->setTranslatable(FALSE)
    ->setRevisionable(FALSE);

  $entity_definition_update_manager->installFieldStorageDefinition('created', $entity_type_id, $entity_type_id, $created);

  $changed = BaseFieldDefinition::create('changed')
    ->setLabel(new TranslatableMarkup('Changed on'))
    ->setDescription(new TranslatableMarkup('The time that the group permissions were last edited.'))
    ->setTranslatable(FALSE)
    ->setRevisionable(FALSE);

  $entity_definition_update_manager->installFieldStorageDefinition('changed', $entity_type_id, $entity_type_id, $changed);

  $owner = BaseFieldDefinition::create('entity_reference')
    ->setLabel(new TranslatableMarkup('Creator'))
    ->setSetting('target_type', 'user')
    ->setSetting('handler', 'default')
    ->setTranslatable(FALSE)
    ->setDefaultValueCallback('Drupal\group_permissions\Entity\GroupPermission\GroupPermission::getDefaultEntityOwner')
    ->setDescription(new TranslatableMarkup('The username of the group permissions creator.'));

  $entity_definition_update_manager->installFieldStorageDefinition($group_permission_type->getKey('owner'), $entity_type_id, $entity_type_id, $owner);

}
