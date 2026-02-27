<?php

namespace Drupal\group_permissions\QueryAccess;

use Drupal\Core\Database\Query\ConditionInterface;
use Drupal\group\PermissionScopeInterface;

/**
 * Defines a class for altering group queries.
 *
 * @internal
 */
class GroupPermissionsGroupQueryAlter extends GroupPermissionsQueryAlterBase {

  /**
   * Whether we're dealing with the revision table.
   *
   * @var bool
   */
  protected $isRevisionTable = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function doAlter($operation) {
    $view_any_unpublished = $this->getPermission('view', 'any', TRUE);
    $view_own_unpublished = $this->getPermission('view', 'own', TRUE);

    // Do not restrict access on operations we do not support (yet). Same reason
    // as in GroupAccessControlHandler:checkAccess().
    if (!$permission = $this->getPermission($operation)) {
      // For 'view' we also need to see if unpublished is supported.
      if ($operation !== 'view' || !$view_any_unpublished && !$view_own_unpublished) {
        return;
      }
    }

    // If any new group is added, it might change access.
    $this->cacheableMetadata->addCacheTags(['group_list']);

    // Retrieve the full list of group permissions for the user.
    $this->cacheableMetadata->addCacheContexts(['user.group_permissions']);
    $calculated_permissions = $this->permissionCalculator->calculateFullPermissions($this->currentUser);

    foreach ($calculated_permissions->getItems() as $item) {
      $scope = $item->getScope();
      $identifier = $item->getIdentifier();
      $is_group_permissions = str_starts_with($identifier, 'group_permission');
      $has_permission = $item->hasPermission($permission);

      if ($item->isAdmin()) {
        $this->allowedAnyIds[$scope][] = $identifier;
      }
      elseif ($operation !== 'view') {

        if ($is_group_permissions) {
          if ($has_permission) {
            $this->groupPermissionsAllowedAnyIds[$scope][] = $identifier;
          }
          else {
            $this->groupPermissionsNotAllowedAnyIds[$scope][] = $identifier;
          }
        }
        elseif ($has_permission) {
          $this->allowedAnyIds[$scope][] = $identifier;
        }

      }
      else {

        if ($is_group_permissions) {
          if ($has_permission) {
            $this->groupPermissionsAllowedAnyByStatusIds[1][$scope][] = $identifier;
          }
          else {
            $this->groupPermissionsNotAllowedAnyByStatusIds[1][$scope][] = $identifier;
          }
        }
        else {
          if ($has_permission) {
            $this->allowedAnyByStatusIds[1][$scope][] = $identifier;
          }
        }

        if ($view_any_unpublished) {
          $has_permission_view_any_unpublished = $item->hasPermission($view_any_unpublished);
          if ($is_group_permissions) {
            if ($has_permission_view_any_unpublished) {
              $this->groupPermissionsAllowedAnyByStatusIds[0][$scope][] = $identifier;
            }
            else {
              $this->groupPermissionsNotAllowedAnyByStatusIds[0][$scope][] = $identifier;
            }
          }
          else {
            if ($has_permission_view_any_unpublished) {
              $this->allowedAnyByStatusIds[0][$scope][] = $identifier;
            }
          }
        }

        if ($view_own_unpublished) {
          $has_permission_view_own_unpublished = $item->hasPermission($view_own_unpublished);
          if ($is_group_permissions) {
            if ($has_permission_view_own_unpublished) {
              $this->groupPermissionsAllowedOwnByStatusIds[0][$scope][] = $identifier;
            }
            else {
              $this->groupPermissionsNotAllowedOwnByStatusIds[0][$scope][] = $identifier;
            }
          }
          elseif ($has_permission_view_own_unpublished) {
            $this->allowedOwnByStatusIds[0][$scope][] = $identifier;
          }
        }
      }
    }

    $has_regular_ids = !empty($this->allowedAnyIds) || !empty($this->groupPermissionsAllowedAnyIds);
    $has_status_ids = FALSE;

    $statuses_to_check = [];
    foreach ([0, 1] as $status) {
      if (
        !empty($this->allowedAnyByStatusIds[$status]) ||
        !empty($this->allowedOwnByStatusIds[$status]) ||
        !empty($this->groupPermissionsAllowedAnyByStatusIds[$status]) ||
        !empty($this->groupPermissionsAllowedOwnByStatusIds[$status])
      ) {
        $has_status_ids = TRUE;
        $statuses_to_check[] = $status;
      }
    }

    // If no group type or group gave access, we deny access altogether.
    if (!$has_regular_ids && !$has_status_ids) {
      $this->query->alwaysFalse();
      return;
    }

    // If we only have regular IDs or status IDs, we can simply add those
    // conditions in their dedicated section below. However, if we have both, we
    // need to add both sections to an OR group to avoid two contradicting
    // membership checks to cancel each other out, leading to no results.
    $condition_attacher = $this->query;
    if ($has_regular_ids && $has_status_ids) {
      $condition_attacher = $this->ensureOrConjunction($this->query);

      // We're going to need a data table anyhow, might as well initialize it
      // here so all group type checks are added to the same table.
      $this->ensureDataTable();
    }

    if ($has_regular_ids) {
      $this->addScopedConditions($this->allowedAnyIds, $condition_attacher, $this->groupPermissionsAllowedAnyIds, $this->groupPermissionsNotAllowedAnyIds);
    }

    if ($has_status_ids) {
      $data_table = $this->ensureDataTable();

      // Make sure multiple status checks don't cancel each other out.
      if (count($statuses_to_check) > 1) {
        $condition_attacher = $this->ensureOrConjunction($condition_attacher);
      }

      foreach ($statuses_to_check as $status) {
        $condition_attacher->condition($status_conditions = $this->query->andConditionGroup());
        $status_conditions->condition("$data_table.status", $status);
        $status_conditions->condition($status_sub_conditions = $this->query->orConditionGroup());

        if (!empty($this->allowedAnyByStatusIds[$status]) || !empty($this->groupPermissionsAllowedAnyByStatusIds[$status])) {
          $this->addScopedConditions($this->allowedAnyByStatusIds[$status] ?? [], $status_sub_conditions, $this->groupPermissionsAllowedAnyByStatusIds[$status] ?? [], $this->groupPermissionsNotAllowedAnyByStatusIds[$status] ?? []);
        }

        if (!empty($this->allowedOwnByStatusIds[$status]) || !empty($this->groupPermissionsAllowedOwnByStatusIds[$status])) {
          $this->cacheableMetadata->addCacheContexts(['user']);
          $status_sub_conditions->condition($status_owner_conditions = $this->query->andConditionGroup());
          $status_owner_conditions->condition("$data_table.uid", $this->currentUser->id());
          $this->addScopedConditions($this->allowedOwnByStatusIds[$status] ?? [], $status_owner_conditions, $this->groupPermissionsAllowedOwnByStatusIds[$status] ?? [], $this->groupPermissionsNotAllowedOwnByStatusIds[$status] ?? []);
        }
      }
    }
  }

  /**
   * Gets the permission name for the given operation and scope.
   *
   * @param string $operation
   *   The operation.
   * @param string $scope
   *   The operation scope ('any' or 'own'). Defaults to 'any'.
   * @param bool $unpublished
   *   Whether to check for the unpublished permission. Defaults to FALSE.
   *
   * @return string
   *   The permission name.
   */
  protected function getPermission($operation, $scope = 'any', $unpublished = FALSE) {
    // @todo We're using this to define operation support, as do we use the same
    //   logic in GroupAccessControlHandler. Ideally, centralize this somewhere.
    switch ($operation) {
      case 'view':
        if ($unpublished) {
          return "$operation $scope unpublished group";
        }
        return 'view group';

      case 'update':
        return 'edit group';

      case 'delete':
        return 'delete group';

      default:
        return FALSE;
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function addSynchronizedConditions(array $allowed_ids, ConditionInterface $scope_conditions, $scope, array $group_permissions_allowed_ids = [], array $group_permissions_not_allowed_ids = []) {
    $sub_condition = $this->query->andConditionGroup();

    if (!empty($allowed_ids) || !empty($group_permissions_allowed_ids)) {
      $allowed_condition = $this->query->orConditionGroup();
      if (!empty($allowed_ids)) {
        $table_with_type = $this->getTableWithType();
        $allowed_condition->condition("$table_with_type.type", array_unique($allowed_ids), 'IN');
      }

      if (!empty($group_permissions_allowed_ids)) {
        $base_table = $this->ensureBaseTable();
        $allowed_condition->condition("$base_table.id", array_unique($group_permissions_allowed_ids), 'IN');
      }

      $sub_condition->condition($allowed_condition);

      if (!empty($group_permissions_not_allowed_ids)) {
        $base_table = $this->ensureBaseTable();
        $sub_condition->condition("$base_table.id", array_unique($group_permissions_not_allowed_ids), 'NOT IN');
      }
    }

    $membership_alias = $this->ensureMembershipJoin();
    if ($scope === PermissionScopeInterface::OUTSIDER_ID) {
      $sub_condition->isNull("$membership_alias.entity_id");
    }
    else {
      $sub_condition->isNotNull("$membership_alias.entity_id");
    }

    $scope_conditions->condition($sub_condition);
  }

  /**
   * {@inheritdoc}
   */
  protected function addIndividualConditions(array $allowed_ids, ConditionInterface $scope_conditions, array $group_permissions_allowed_ids = [], array $group_permissions_not_allowed_ids = []) {
    $base_table = $this->ensureBaseTable();
    $sub_condition = $this->query->andConditionGroup();
    $sub_condition->condition("$base_table.id", array_unique($allowed_ids), 'IN');

    if (!empty($group_permissions_allowed_ids)) {
      $sub_condition->condition("$base_table.id", array_unique($group_permissions_allowed_ids), 'NOT IN');
    }

    if (!empty($group_permissions_not_allowed_ids)) {
      $sub_condition->condition("$base_table.id", array_unique($group_permissions_not_allowed_ids), 'NOT IN');
    }

    $scope_conditions->condition($sub_condition);
  }

  /**
   * Retrieves the best match for a table that has a group type column.
   *
   * @return string
   *   The table alias.
   */
  protected function getTableWithType() {
    // If the data table was joined, use that one. Alternatively, if we are
    // dealing with the revision table, we do not have a type column, so we need
    // to join the data table to have such a column available to us.
    if ($this->dataTableAlias || $this->isRevisionTable) {
      return $this->ensureDataTable();
    }
    return $this->ensureBaseTable();
  }

  /**
   * {@inheritdoc}
   */
  protected function ensureBaseTable() {
    if ($this->baseTableAlias === FALSE) {
      foreach ($this->query->getTables() as $alias => $table) {
        if ($table['join type'] === NULL) {
          $this->baseTableAlias = $alias;

          // Revision tables don't have the type column, so track this.
          if ($table['table'] === 'groups_revision') {
            $this->isRevisionTable = TRUE;
          }
          break;
        }
      }
    }

    return $this->baseTableAlias;
  }

  /**
   * {@inheritdoc}
   */
  protected function getMembershipJoinTable() {
    return $this->ensureBaseTable();
  }

  /**
   * {@inheritdoc}
   */
  protected function getMembershipJoinLeftField() {
    return 'id';
  }

}
