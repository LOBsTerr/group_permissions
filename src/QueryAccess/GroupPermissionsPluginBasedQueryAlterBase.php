<?php

namespace Drupal\group_permissions\QueryAccess;

use Drupal\Core\Database\Query\ConditionInterface;
use Drupal\group\Entity\Storage\GroupRelationshipTypeStorageInterface;
use Drupal\group\PermissionScopeInterface;

/**
 * Base class for query alter classes that rely on plugin based access.
 *
 * @internal
 */
abstract class GroupPermissionsPluginBasedQueryAlterBase extends GroupPermissionsQueryAlterBase {

  /**
   * Retrieves the relationship table that want to filter by plugin on.
   *
   * @return string
   *   The table name.
   */
  abstract protected function getPluginDataTable();

  /**
   * {@inheritdoc}
   */
  protected function addSynchronizedConditions(array $allowed_ids, ConditionInterface $scope_conditions, $scope, array $not_allowed_ids = []) {
    $data_table = $this->getPluginDataTable();
    $membership_alias = $this->ensureMembershipJoin();

    // A list of plugin IDs and group types can be optimized into a list of
    // group relationship type IDs. This to avoid having to add an IN query per
    // plugin ID as seen in ::addIndividualConditions().
    $storage = $this->entityTypeManager->getStorage('group_content_type');
    assert($storage instanceof GroupRelationshipTypeStorageInterface);

    $group_relationship_type_ids = [];
    foreach ($allowed_ids as $plugin_id => $group_type_ids) {
      foreach (array_unique($group_type_ids) as $group_type_id) {
        $group_relationship_type_ids[] = $storage->getRelationshipTypeId($group_type_id, $plugin_id);
      }
    }

    $scope_conditions->condition($sub_condition = $this->query->andConditionGroup());
    $sub_condition->condition("$data_table.type", $group_relationship_type_ids, 'IN');
    if ($scope === PermissionScopeInterface::OUTSIDER_ID) {
      $sub_condition->isNull("$membership_alias.entity_id");
    }
    else {
      $sub_condition->isNotNull("$membership_alias.entity_id");
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function addIndividualConditions(array $allowed_ids, ConditionInterface $scope_conditions, array $not_allowed_ids = []) {
    $data_table = $this->getPluginDataTable();

    foreach ($allowed_ids as $plugin_id => $identifiers) {
      $sub_condition = $this->query->andConditionGroup();
      $sub_condition->condition("$data_table.gid", array_unique($identifiers), 'IN');
      $sub_condition->condition("$data_table.plugin_id", $plugin_id);
      $scope_conditions->condition($sub_condition);
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function processIds(array $ids): array {
    $massaged_allowed_ids = [];
    foreach ($ids as $plugin_id => $identifiers) {
      foreach ($identifiers as $identifier) {
        if (str_starts_with($identifier, 'group_permission')) {
          // Extracts group type in case of synchronized scope and group id in
          // case of individual scope.
          [, $identifier] = explode(':', $identifier);
        }
        $massaged_allowed_ids[$plugin_id][] = $identifier;
      }
    }

    return $massaged_allowed_ids;
  }

}
