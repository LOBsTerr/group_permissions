<?php

namespace Drupal\Tests\group\Functional;

use Drupal\Core\Session\AnonymousUserSession;
use Drupal\group\PermissionScopeInterface;
use Drupal\group_permissions\Entity\GroupPermission;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\group\Traits\GroupTestTrait;
use Drupal\user\RoleInterface;

/**
 * Tests that Group properly checks access for grouped entities.
 *
 * @group group
 */
class GroupPermissionsEntityAccessTest extends BrowserTestBase {

  use GroupTestTrait;

  const GROUP_VIEW_PERMISSION = 'view group';
  const GROUP_VIEW_ANY_UNPUBLISHED_PERMISSION = 'view any unpublished group';
  const GROUP_VIEW_OWN_UNPUBLISHED_PERMISSION = 'view own unpublished group';
  const GROUP_NODE_VIEW_PERMISSION = 'view group_node:page entity';
  const GROUP_NODE_VIEW_ANY_UNPUBLISHED_PERMISSION = 'view unpublished group_node:page entity';
  const GROUP_NODE_VIEW_OWN_UNPUBLISHED_PERMISSION = 'view own unpublished group_node:page entity';
  const GROUP_RELATIONSHIP_VIEW_PERMISSION = 'view group_node:page relationship';
  const GROUP_RELATIONSHIP_VIEW_ANY_UNPUBLISHED_PERMISSION = 'view group_node:page entity';
  const ANONYMOUS = 'anonymous';
  const OUTSIDER = 'outsider';
  const MEMBER = 'member';

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Group permissions manager.
   *
   * @var \Drupal\group_permissions\GroupPermissionsManager
   */
  protected $groupPermissionsManager;

  /**
   * The database service.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected $database;

  /**
   * Group with group permissions.
   *
   * @var \Drupal\group\Entity\GroupTypeInterface
   */
  protected $groupWithGroupPermissions;

  /**
   * A normal group.
   *
   * @var \Drupal\group\Entity\GroupInterface
   */
  protected $group;

  /**
   * Node with group permissions.
   *
   * @var \Drupal\node\Entity\Node
   */
  protected $nodeWithGroupPermissions;

  /**
   * A normal node.
   *
   * @var \Drupal\node\Entity\Node
   */
  protected $node;

  /**
   * Group relationship with group permissions.
   *
   * @var \Drupal\group\Entity\GroupRelationshipInterface
   */
  protected $groupRelationshipWithGroupPermissions;

  /**
   * A normal group relationship.
   *
   * @var \Drupal\group\Entity\GroupRelationshipInterface
   */
  protected $groupRelationship;

  /**
   * A group relationship type.
   *
   * @var \Drupal\group\Entity\GroupRelationshipTypeInterface
   */
  protected $groupRelationshipType;

  /**
   * Group roles.
   *
   * @var \Drupal\group\Entity\GroupRoleInterface[]
   */
  protected $groupRoles;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'group_permissions_test_views',
    'group_test_config',
    'node',
    'gnode',
    'group_permissions',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $group_type_id = 'default';

    $this->groupRoles[self::OUTSIDER] = $this->createGroupRole([
      'id' => self::OUTSIDER,
      'group_type' => $group_type_id,
      'scope' => PermissionScopeInterface::OUTSIDER_ID,
      'global_role' => RoleInterface::AUTHENTICATED_ID,
      'permissions' => [
        'view group',
      ],
    ]);

    $this->groupRoles[self::MEMBER] = $this->createGroupRole([
      'id' => self::MEMBER,
      'group_type' => $group_type_id,
      'scope' => PermissionScopeInterface::INSIDER_ID,
      'global_role' => RoleInterface::AUTHENTICATED_ID,
      'permissions' => [
        'view group',
      ],
    ]);

    $this->groupRoles[self::ANONYMOUS] = $this->createGroupRole([
      'id' => self::ANONYMOUS,
      'group_type' => $group_type_id,
      'scope' => PermissionScopeInterface::OUTSIDER_ID,
      'global_role' => RoleInterface::ANONYMOUS_ID,
      'permissions' => [
        'view group',
      ],
    ]);

    $this->group = $this->createGroup([
      'type' => $group_type_id,
    ]);

    $this->groupWithGroupPermissions = $this->createGroup([
      'type' => $group_type_id,
    ]);

    $group_permissions = GroupPermission::create([
      'gid' => $this->groupWithGroupPermissions->id(),
      'status' => 1,
    ]);
    $group_permissions->setPermissions([
      self::ANONYMOUS => [],
      self::OUTSIDER => [],
      self::MEMBER => [],
    ]);
    $violations = $group_permissions->validate();

    if ($violations->count() == 0) {
      $group_permissions->save();
    }

    $this->groupPermissionsManager = $this->container->get('group_permissions.group_permissions_manager');
    $this->database = $this->container->get('database');

    $this->entityTypeManager->getStorage('node_type')->create([
      'type' => 'page',
      'name' => 'page',
    ])->save();

    $this->node = $this->entityTypeManager->getStorage('node')->create([
      'title' => 'page',
      'type' => 'page',
    ]);
    $this->node->save();

    $this->nodeWithGroupPermissions = $this->entityTypeManager->getStorage('node')->create([
      'title' => 'page',
      'type' => 'page',
    ]);
    $this->nodeWithGroupPermissions->save();

    $node_plugin_id = 'group_node:page';
    // Enable group membership request group relationship plugin.
    $this->groupRelationshipType = $this->entityTypeManager->getStorage('group_content_type')->createFromPlugin($this->group->getGroupType(), $node_plugin_id);
    $this->groupRelationshipType->save();

    $this->groupRelationship = $this->group->addRelationship($this->node, $node_plugin_id);
    $this->groupRelationshipWithGroupPermissions = $this->groupWithGroupPermissions->addRelationship($this->nodeWithGroupPermissions, $node_plugin_id);
  }

  /**
   * Test node queries.
   *
   * @dataProvider groupPermissionsNodeAccessDataProvider
   */
  public function testGroupPermissionsNodeViews($role_id, $permission, $has_group_permission, $has_group_type_permission) {

    if (empty($this->groupRoles[$role_id])) {
      return;
    }

    if ($permission == self::GROUP_NODE_VIEW_ANY_UNPUBLISHED_PERMISSION || $permission == self::GROUP_NODE_VIEW_OWN_UNPUBLISHED_PERMISSION) {
      $this->node->setUnpublished()->save();
      $this->nodeWithGroupPermissions->setUnpublished()->save();
    }
    else {
      $this->node->setPublished()->save();
      $this->nodeWithGroupPermissions->setPublished()->save();
    }

    if ($has_group_permission) {
      $this->groupPermissionsManager->grantPermission($this->groupWithGroupPermissions, $role_id, $permission);
    }
    else {
      $this->groupPermissionsManager->revokePermission($this->groupWithGroupPermissions, $role_id, $permission);
    }

    $role = $this->groupRoles[$role_id];

    if ($has_group_type_permission) {
      $role->grantPermission($permission);
    }
    else {
      $role->revokePermission($permission);
    }
    $role->save();

    $user = $this->setCurrentUserWithRole($role);
    if ($permission == self::GROUP_NODE_VIEW_OWN_UNPUBLISHED_PERMISSION) {
      $this->node->setOwner($user)->save();
      $this->nodeWithGroupPermissions->setOwner($user)->save();
    }

    $this->drupalGet("/node/{$this->nodeWithGroupPermissions->id()}");
    if ($has_group_permission) {
      $this->assertSession()->statusCodeEquals(200);
    }
    else {
      $this->assertSession()->statusCodeEquals(403);
    }

    $this->drupalGet("/node/{$this->node->id()}");
    if ($has_group_type_permission) {
      $this->assertSession()->statusCodeEquals(200);
    }
    else {
      $this->assertSession()->statusCodeEquals(403);
    }

  }

  /**
   * Test group relationship queries.
   *
   * @dataProvider groupPermissionsRelationshipAccessDataProvider
   */
  public function testGroupRelationshipPermissionsGroupViews($role_id, $permission, $has_group_permission, $has_group_type_permission) {

    if (empty($this->groupRoles[$role_id])) {
      return;
    }

    $role = $this->groupRoles[$role_id];

    if ($has_group_permission) {
      $this->groupPermissionsManager->grantPermission($this->groupWithGroupPermissions, $role_id, $permission);
    }
    else {
      $this->groupPermissionsManager->revokePermission($this->groupWithGroupPermissions, $role_id, $permission);
    }

    if ($has_group_type_permission) {
      $role->grantPermission($permission);
    }
    else {
      $role->revokePermission($permission);
    }
    $role->save();

    $this->setCurrentUserWithRole($role);

    $this->drupalGet("/group/{$this->groupWithGroupPermissions->id()}/content/{$this->groupRelationshipWithGroupPermissions->id()}");
    if ($has_group_permission) {
      $this->assertSession()->statusCodeEquals(200);
    }
    else {
      $this->assertSession()->statusCodeEquals(403);
    }

    $this->drupalGet("/group/{$this->group->id()}/content/{$this->groupRelationship->id()}");
    if ($has_group_type_permission) {
      $this->assertSession()->statusCodeEquals(200);
    }
    else {
      $this->assertSession()->statusCodeEquals(403);
    }
  }

  /**
   * Test access to queries with views.
   *
   * @dataProvider groupPermissionsGroupAccessDataProvider
   */
  public function testGroupPermissionsGroupViews($role_id, $permission, $has_group_permission, $has_group_type_permission) {

    if (empty($this->groupRoles[$role_id])) {
      return;
    }
    if ($permission == self::GROUP_VIEW_ANY_UNPUBLISHED_PERMISSION || $permission == self::GROUP_VIEW_OWN_UNPUBLISHED_PERMISSION) {
      $this->group->setUnpublished()->save();
      $this->groupWithGroupPermissions->setUnpublished()->save();
    }
    else {
      $this->group->setPublished()->save();
      $this->groupWithGroupPermissions->setPublished()->save();
    }

    $role = $this->groupRoles[$role_id];

    if ($has_group_permission) {
      $this->groupPermissionsManager->grantPermission($this->groupWithGroupPermissions, $role_id, $permission);
    }
    else {
      $this->groupPermissionsManager->revokePermission($this->groupWithGroupPermissions, $role_id, $permission);
    }

    if ($has_group_type_permission) {
      $role->grantPermission($permission);
    }
    else {
      $role->revokePermission($permission);
    }
    $role->save();

    $user = $this->setCurrentUserWithRole($role);
    if ($permission == self::GROUP_VIEW_OWN_UNPUBLISHED_PERMISSION) {
      $this->group->setOwner($user)->save();
      $this->groupWithGroupPermissions->setOwner($user)->save();
    }

    $this->drupalGet("/group/{$this->groupWithGroupPermissions->id()}");
    if ($has_group_permission) {
      $this->assertSession()->statusCodeEquals(200);
    }
    else {
      $this->assertSession()->statusCodeEquals(403);
    }

    $this->drupalGet("/group/{$this->group->id()}");
    if ($has_group_type_permission) {
      $this->assertSession()->statusCodeEquals(200);
    }
    else {
      $this->assertSession()->statusCodeEquals(403);
    }
  }

  /**
   * Data provider for testGroupPermissionsGroupViews().
   *
   * @return array
   *   Provides different titles, body content, and expected titles.
   */
  public function groupPermissionsGroupAccessDataProvider() {
    return [
      [self::ANONYMOUS, self::GROUP_VIEW_PERMISSION, TRUE, TRUE],
      [self::ANONYMOUS, self::GROUP_VIEW_PERMISSION, FALSE, FALSE],
      [self::ANONYMOUS, self::GROUP_VIEW_PERMISSION, FALSE, TRUE],
      [self::ANONYMOUS, self::GROUP_VIEW_PERMISSION, TRUE, FALSE],
      [self::MEMBER, self::GROUP_VIEW_PERMISSION, TRUE, TRUE],
      [self::MEMBER, self::GROUP_VIEW_PERMISSION, FALSE, FALSE],
      [self::MEMBER, self::GROUP_VIEW_PERMISSION, FALSE, TRUE],
      [self::MEMBER, self::GROUP_VIEW_PERMISSION, TRUE, FALSE],
      [self::OUTSIDER, self::GROUP_VIEW_PERMISSION, TRUE, TRUE],
      [self::OUTSIDER, self::GROUP_VIEW_PERMISSION, FALSE, FALSE],
      [self::OUTSIDER, self::GROUP_VIEW_PERMISSION, FALSE, TRUE],
      [self::OUTSIDER, self::GROUP_VIEW_PERMISSION, TRUE, FALSE],
      [self::ANONYMOUS, self::GROUP_VIEW_ANY_UNPUBLISHED_PERMISSION, TRUE, TRUE],
      [self::ANONYMOUS, self::GROUP_VIEW_ANY_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::ANONYMOUS, self::GROUP_VIEW_ANY_UNPUBLISHED_PERMISSION, FALSE, TRUE],
      [self::ANONYMOUS, self::GROUP_VIEW_ANY_UNPUBLISHED_PERMISSION, TRUE, FALSE],
      [self::MEMBER, self::GROUP_VIEW_ANY_UNPUBLISHED_PERMISSION, TRUE, TRUE],
      [self::MEMBER, self::GROUP_VIEW_ANY_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::MEMBER, self::GROUP_VIEW_ANY_UNPUBLISHED_PERMISSION, FALSE, TRUE],
      [self::MEMBER, self::GROUP_VIEW_ANY_UNPUBLISHED_PERMISSION, TRUE, FALSE],
      [self::OUTSIDER, self::GROUP_VIEW_ANY_UNPUBLISHED_PERMISSION, TRUE, TRUE],
      [self::OUTSIDER, self::GROUP_VIEW_ANY_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::OUTSIDER, self::GROUP_VIEW_ANY_UNPUBLISHED_PERMISSION, FALSE, TRUE],
      [self::OUTSIDER, self::GROUP_VIEW_ANY_UNPUBLISHED_PERMISSION, TRUE, FALSE],
      [self::MEMBER, self::GROUP_VIEW_OWN_UNPUBLISHED_PERMISSION, TRUE, TRUE],
      [self::MEMBER, self::GROUP_VIEW_OWN_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::MEMBER, self::GROUP_VIEW_OWN_UNPUBLISHED_PERMISSION, FALSE, TRUE],
      [self::MEMBER, self::GROUP_VIEW_OWN_UNPUBLISHED_PERMISSION, TRUE, FALSE],
      [self::OUTSIDER, self::GROUP_VIEW_OWN_UNPUBLISHED_PERMISSION, TRUE, TRUE],
      [self::OUTSIDER, self::GROUP_VIEW_OWN_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::OUTSIDER, self::GROUP_VIEW_OWN_UNPUBLISHED_PERMISSION, FALSE, TRUE],
      [self::OUTSIDER, self::GROUP_VIEW_OWN_UNPUBLISHED_PERMISSION, TRUE, FALSE],
    ];
  }

  /**
   * Data provider for testGroupPermissionsGroupViews().
   *
   * @return array
   *   Provides different titles, body content, and expected titles.
   */
  public function groupPermissionsNodeAccessDataProvider() {
    return [
      [self::ANONYMOUS, self::GROUP_NODE_VIEW_PERMISSION, TRUE, TRUE],
      [self::ANONYMOUS, self::GROUP_NODE_VIEW_PERMISSION, FALSE, FALSE],
      [self::ANONYMOUS, self::GROUP_NODE_VIEW_PERMISSION, FALSE, FALSE],
      [self::ANONYMOUS, self::GROUP_NODE_VIEW_PERMISSION, TRUE, TRUE],
      [self::MEMBER, self::GROUP_NODE_VIEW_PERMISSION, TRUE, TRUE],
      [self::MEMBER, self::GROUP_NODE_VIEW_PERMISSION, FALSE, FALSE],
      [self::MEMBER, self::GROUP_NODE_VIEW_PERMISSION, FALSE, FALSE],
      [self::MEMBER, self::GROUP_NODE_VIEW_PERMISSION, TRUE, TRUE],
      [self::OUTSIDER, self::GROUP_NODE_VIEW_PERMISSION, TRUE, TRUE],
      [self::OUTSIDER, self::GROUP_NODE_VIEW_PERMISSION, FALSE, FALSE],
      [self::OUTSIDER, self::GROUP_NODE_VIEW_PERMISSION, FALSE, FALSE],
      [self::OUTSIDER, self::GROUP_NODE_VIEW_PERMISSION, TRUE, TRUE],
      [self::ANONYMOUS, self::GROUP_NODE_VIEW_ANY_UNPUBLISHED_PERMISSION, TRUE, TRUE],
      [self::ANONYMOUS, self::GROUP_NODE_VIEW_ANY_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::ANONYMOUS, self::GROUP_NODE_VIEW_ANY_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::ANONYMOUS, self::GROUP_NODE_VIEW_ANY_UNPUBLISHED_PERMISSION, TRUE, TRUE],
      [self::MEMBER, self::GROUP_NODE_VIEW_ANY_UNPUBLISHED_PERMISSION, TRUE, TRUE],
      [self::MEMBER, self::GROUP_NODE_VIEW_ANY_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::MEMBER, self::GROUP_NODE_VIEW_ANY_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::MEMBER, self::GROUP_NODE_VIEW_ANY_UNPUBLISHED_PERMISSION, TRUE, TRUE],
      [self::OUTSIDER, self::GROUP_NODE_VIEW_ANY_UNPUBLISHED_PERMISSION, TRUE, TRUE],
      [self::OUTSIDER, self::GROUP_NODE_VIEW_ANY_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::OUTSIDER, self::GROUP_NODE_VIEW_ANY_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::OUTSIDER, self::GROUP_NODE_VIEW_ANY_UNPUBLISHED_PERMISSION, TRUE, TRUE],
      [self::MEMBER, self::GROUP_NODE_VIEW_OWN_UNPUBLISHED_PERMISSION, TRUE, TRUE],
      [self::MEMBER, self::GROUP_NODE_VIEW_OWN_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::MEMBER, self::GROUP_NODE_VIEW_OWN_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::MEMBER, self::GROUP_NODE_VIEW_OWN_UNPUBLISHED_PERMISSION, TRUE, TRUE],
      [self::OUTSIDER, self::GROUP_NODE_VIEW_OWN_UNPUBLISHED_PERMISSION, TRUE, TRUE],
      [self::OUTSIDER, self::GROUP_NODE_VIEW_OWN_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::OUTSIDER, self::GROUP_NODE_VIEW_OWN_UNPUBLISHED_PERMISSION, FALSE, FALSE],
      [self::OUTSIDER, self::GROUP_NODE_VIEW_OWN_UNPUBLISHED_PERMISSION, TRUE, TRUE],
    ];
  }

  /**
   * Data provider for testGroupRelationshipPermissionsGroupViews().
   *
   * @return array
   *   Provides different titles, body content, and expected titles.
   */
  public function groupPermissionsRelationshipAccessDataProvider() {
    return [
      [self::ANONYMOUS, self::GROUP_RELATIONSHIP_VIEW_PERMISSION, TRUE, TRUE],
      [self::ANONYMOUS, self::GROUP_RELATIONSHIP_VIEW_PERMISSION, FALSE, FALSE],
      [self::ANONYMOUS, self::GROUP_RELATIONSHIP_VIEW_PERMISSION, FALSE, FALSE],
      [self::ANONYMOUS, self::GROUP_RELATIONSHIP_VIEW_PERMISSION, TRUE, TRUE],
      [self::MEMBER, self::GROUP_RELATIONSHIP_VIEW_PERMISSION, TRUE, TRUE],
      [self::MEMBER, self::GROUP_RELATIONSHIP_VIEW_PERMISSION, FALSE, FALSE],
      [self::MEMBER, self::GROUP_RELATIONSHIP_VIEW_PERMISSION, FALSE, FALSE],
      [self::MEMBER, self::GROUP_RELATIONSHIP_VIEW_PERMISSION, TRUE, TRUE],
      [self::OUTSIDER, self::GROUP_RELATIONSHIP_VIEW_PERMISSION, TRUE, TRUE],
      [self::OUTSIDER, self::GROUP_RELATIONSHIP_VIEW_PERMISSION, FALSE, FALSE],
      [self::OUTSIDER, self::GROUP_RELATIONSHIP_VIEW_PERMISSION, FALSE, FALSE],
      [self::OUTSIDER, self::GROUP_RELATIONSHIP_VIEW_PERMISSION, TRUE, TRUE],
    ];
  }

  /**
   * Set a role for the current user.
   *
   * @param string $role
   *   Role.
   *
   * @return \Drupal\user\Entity\User
   *   User.
   */
  private function setCurrentUserWithRole($role) {
    $user = NULL;
    if ($role->getScope() == PermissionScopeInterface::OUTSIDER_ID && $role->getGlobalRoleId() == RoleInterface::ANONYMOUS_ID) {
      $user = new AnonymousUserSession();
    }
    elseif ($role->getScope() == PermissionScopeInterface::OUTSIDER_ID && $role->getGlobalRoleId() == RoleInterface::AUTHENTICATED_ID) {
      $user = $this->createUser();
      $this->drupalLogin($user);
    }
    elseif ($role->getScope() == PermissionScopeInterface::INSIDER_ID) {
      $user = $this->createUser();
      $this->groupWithGroupPermissions->addMember($user);
      $this->group->addMember($user);
      $this->drupalLogin($user);
    }

    $this->setCurrentUser($user);

    return $user;
  }

}
