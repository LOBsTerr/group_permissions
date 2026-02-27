<?php

namespace Drupal\group_permissions\Access;

use Drupal\Core\Session\AccountInterface;
use Drupal\group\Access\GroupPermissionCalculatorInterface;
use Drupal\group\Entity\GroupInterface;
use Drupal\group\GroupMembershipLoaderInterface;
use Drupal\group\PermissionScopeInterface;
use Drupal\group\Access\GroupPermissionChecker as GroupPermissionCheckerBase;
use Drupal\group_permissions\GroupPermissionsManager;

/**
 * Calculates group permissions for an account.
 */
class GroupPermissionChecker extends GroupPermissionCheckerBase {

  /**
   * Group permissions manager.
   *
   * @var \Drupal\group_permissions\GroupPermissionsManager
   */
  protected $groupPermissionsManager;

  /**
   * Constructs a GroupPermissionChecker object.
   *
   * @param \Drupal\group\Access\GroupPermissionCalculatorInterface $permission_calculator
   *   The group permission calculator.
   * @param \Drupal\group\GroupMembershipLoaderInterface $group_membership_loader
   *   The group membership loader.
   * @param \Drupal\group_permissions\GroupPermissionsManager $group_permissions_manager
   *   Group permissions manager.
   */
  public function __construct(
    GroupPermissionCalculatorInterface $permission_calculator,
    GroupMembershipLoaderInterface $group_membership_loader,
    GroupPermissionsManager $group_permissions_manager,
  ) {
    parent::__construct($permission_calculator, $group_membership_loader);
    $this->groupPermissionsManager = $group_permissions_manager;
  }

  /**
   * {@inheritdoc}
   */
  public function hasPermissionInGroup($permission, AccountInterface $account, GroupInterface $group) {
    $calculated_permissions = $this->groupPermissionCalculator->calculateFullPermissions($account);
    $group_permissions = $this->groupPermissionsManager->loadByGroup($group);
    if ($group_permissions) {
      $identifier = "group_permission:{$group->bundle()}:{$group->id()}";
      // First check if anything gave the user individual access to the group.
      $item = $calculated_permissions->getItem(PermissionScopeInterface::INDIVIDUAL_ID, $identifier);
      if ($item && $item->hasPermission($permission)) {
        return TRUE;
      }

      // Then check their synchronized access depending on if they are a member.
      if ($this->groupMembershipLoader->load($group, $account)) {
        $item = $calculated_permissions->getItem(PermissionScopeInterface::INSIDER_ID, $identifier);
      }
      else {
        $item = $calculated_permissions->getItem(PermissionScopeInterface::OUTSIDER_ID, $identifier);
      }

      return $item && $item->hasPermission($permission);
    }
    else {
      // First check if anything gave the user individual access to the group.
      $item = $calculated_permissions->getItem(PermissionScopeInterface::INDIVIDUAL_ID, $group->id());
      if ($item && $item->hasPermission($permission)) {
        return TRUE;
      }

      // Then check their synchronized access depending on if they are a member.
      if ($this->groupMembershipLoader->load($group, $account)) {
        $item = $calculated_permissions->getItem(PermissionScopeInterface::INSIDER_ID, $group->bundle());
      }
      else {
        $item = $calculated_permissions->getItem(PermissionScopeInterface::OUTSIDER_ID, $group->bundle());
      }

      return $item && $item->hasPermission($permission);
    }
  }

}
