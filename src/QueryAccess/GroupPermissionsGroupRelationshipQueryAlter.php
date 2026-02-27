<?php

namespace Drupal\group_permissions\QueryAccess;

use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Defines a class for altering group queries.
 *
 * @todo Revisit cacheability and see if we can optimize some more.
 *
 * @internal
 */
class GroupPermissionsGroupRelationshipQueryAlter extends GroupPermissionsPluginBasedQueryAlterBase {

  /**
   * The group relation type manager.
   *
   * @var \Drupal\group\Plugin\Group\Relation\GroupRelationTypeManagerInterface
   */
  protected $pluginManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    $instance = parent::create($container);
    $instance->pluginManager = $container->get('group_relation_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function doAlter($operation) {
    $installed_ids = $this->pluginManager->getAllInstalledIds();

    // Check if any of the plugins actually support the operation. If not, we
    // can simply bail out here to play nice with other modules that do support
    // the provided operation.
    $operation_is_supported = FALSE;
    foreach ($installed_ids as $plugin_id) {
      if ($this->pluginManager->getAccessControlHandler($plugin_id)->supportsOperation($operation, 'relationship')) {
        $operation_is_supported = TRUE;
        break;
      }
    }

    if (!$operation_is_supported) {
      return;
    }

    // If any new relationship is added, it might change access.
    $this->cacheableMetadata->addCacheTags(['group_content_list']);

    // Retrieve the full list of group permissions for the user.
    $this->cacheableMetadata->addCacheContexts(['user.group_permissions']);
    $calculated_permissions = $this->permissionCalculator->calculateFullPermissions($this->currentUser);

    foreach ($installed_ids as $plugin_id) {
      $handler = $this->pluginManager->getPermissionProvider($plugin_id);
      $admin_permission = $handler->getAdminPermission();
      $any_permission = $handler->getPermission($operation, 'relationship', 'any');
      $own_permission = $handler->getPermission($operation, 'relationship', 'own');

      foreach ($calculated_permissions->getItems() as $item) {
        $scope = $item->getScope();
        $identifier = $item->getIdentifier();
        $is_group_permissions = str_starts_with($identifier, 'group_permission');

        if ($admin_permission !== FALSE) {
          $has_permission = $item->hasPermission($admin_permission);
          if ($is_group_permissions) {
            if ($has_permission) {
              $this->groupPermissionsAllowedAnyIds[$scope][] = $identifier;
            }
            else {
              $this->groupPermissionsNotAllowedAnyIds[$scope][] = $identifier;
            }
          }
          elseif ($has_permission) {
            $this->allowedAnyIds[$scope][$plugin_id][] = $identifier;
          }
        }
        elseif ($any_permission !== FALSE) {
          $has_permission = $item->hasPermission($any_permission);
          if ($is_group_permissions) {
            if ($has_permission) {
              $this->groupPermissionsAllowedAnyIds[$scope][] = $identifier;
            }
            else {
              $this->groupPermissionsNotAllowedAnyIds[$scope][] = $identifier;
            }
          }
          elseif ($has_permission) {
            $this->allowedAnyIds[$scope][$plugin_id][] = $identifier;
          }
        }
        elseif ($own_permission !== FALSE && $item->hasPermission($own_permission)) {
          $has_permission = $item->hasPermission($own_permission);
          if ($is_group_permissions) {
            if ($has_permission) {
              $this->groupPermissionsAllowedOwnIds[$scope][] = $identifier;
            }
            else {
              $this->groupPermissionsNotAllowedOwnIds[$scope][] = $identifier;
            }
          }
          elseif ($has_permission) {
            $this->allowedOwnIds[$scope][$plugin_id][] = $identifier;
          }
        }
      }
    }

    // If no group type or group gave access, we deny access altogether.
    if (empty($this->allowedAnyIds) &&
      empty($this->allowedOwnIds) &&
      empty($this->groupPermissionsAllowedAnyIds) &&
      empty($this->groupPermissionsAllowedOwnIds)
    ) {
      $this->query->alwaysFalse();
      return;
    }

    // If we only have any IDs or own IDs, we can simply add those conditions
    // in their dedicated section below. However, if we have both, we need to
    // add both sections to an OR group to avoid two contradicting access checks
    // to cancel each other out, leading to no results.
    $condition_attacher = $this->ensureOrConjunction($this->query);

    if (!empty($this->allowedAnyIds) || !empty($this->groupPermissionsAllowedAnyIds)) {
      $this->addScopedConditions($this->allowedAnyIds, $condition_attacher, $this->groupPermissionsAllowedAnyIds, $this->groupPermissionsNotAllowedAnyIds);
    }

    if (!empty($this->allowedOwnIds) || !empty($this->groupPermissionsAllowedOwnIds)) {
      $this->cacheableMetadata->addCacheContexts(['user']);
      $data_table = $this->ensureDataTable();

      $condition_attacher->condition($owner_conditions = $this->query->andConditionGroup());
      $owner_conditions->condition("$data_table.uid", $this->currentUser->id());
      $this->addScopedConditions($this->allowedOwnIds, $owner_conditions, $this->groupPermissionsAllowedOwnIds, $this->groupPermissionsNotAllowedOwnIds);
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function getPluginDataTable() {
    return $this->ensureDataTable();
  }

  /**
   * {@inheritdoc}
   */
  protected function getMembershipJoinTable() {
    return $this->ensureDataTable();
  }

  /**
   * {@inheritdoc}
   */
  protected function getMembershipJoinLeftField() {
    return 'gid';
  }

}
