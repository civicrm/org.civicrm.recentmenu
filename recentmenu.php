<?php

require_once 'recentmenu.civix.php';
use CRM_Recentmenu_ExtensionUtil as E;

/**
 * Implements hook_civicrm_config().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_config
 */
function recentmenu_civicrm_config(&$config) {
  _recentmenu_civix_civicrm_config($config);
}

/**
 * Implements hook_civicrm_install().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_install
 */
function recentmenu_civicrm_install() {
  _recentmenu_civix_civicrm_install();
}

/**
 * Implements hook_civicrm_enable().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_enable
 */
function recentmenu_civicrm_enable() {
  _recentmenu_civix_civicrm_enable();
}

/**
 * Implements hook_civicrm_pageRun().
 */
function recentmenu_civicrm_pageRun(&$page) {
  if (!empty($_REQUEST['snippet']) && in_array($_REQUEST['snippet'], ['json', 6])) {
    $page->ajaxResponse['recentmenu_items'] = _get_recentmenu_items();
  }
}

/**
 * Implements hook_civicrm_preProcess().
 */
function recentmenu_civicrm_preProcess($formName, &$form) {
  if (!empty($_REQUEST['snippet']) && in_array($_REQUEST['snippet'], ['json', 6])) {
    $form->ajaxResponse['recentmenu_items'] = _get_recentmenu_items();
  }
}

/**
 * Implements hook_civicrm_postProcess().
 */
function recentmenu_civicrm_postProcess($formName, &$form) {
  if (!empty($_REQUEST['snippet']) && in_array($_REQUEST['snippet'], ['json', 6])) {
    $form->ajaxResponse['recentmenu_items'] = _get_recentmenu_items();
  }
}

/**
 * Implements hook_civicrm_coreResourceList().
 */
function recentmenu_civicrm_coreResourceList(&$list, $region) {
  if ($region == 'html-header') {
    $recentMenuItems = _get_recentmenu_items();
    if ($recentMenuItems) {
      Civi::resources()
        ->addScriptFile('org.civicrm.recentmenu', 'js/recentmenu.js', 0, 'html-header')
        ->addVars('recentmenu', $recentMenuItems);
    }
  }
}

/**
 * @return array|NULL
 */
function _get_recentmenu_items() {
  if (!CRM_Core_Permission::check('access CiviCRM')) {
    return NULL;
  }
  // Lookup existing menu item to get the possibly user-defined label and icon
  $navigation = \Civi\Api4\Navigation::get(FALSE)
    ->addWhere('name', '=', 'recent_items')
    ->addSelect('label', 'icon')
    ->addWhere('domain_id', '=', 'current_domain')
    ->execute()->first();
  if (!$navigation) {
    // Maybe the managed navigation entity hasn't been reconciled yet, e.g. mid-upgrade
    return NULL;
  }
  try {
    $recent = \Civi\Api4\RecentItem::get()->execute();
  }
  catch (Exception $e) {
    // No logged-in user?
    return NULL;
  }
  $items = _recentmenu_without_related_memberships(iterator_to_array($recent));
  $menu = [
    'label' => $navigation['label'] . ' (' . count($items) . ')',
    'name' => 'recent_items',
    'icon' => $navigation['icon'],
    'child' => [],
  ];
  $entityTitles = \Civi\Api4\Entity::get(FALSE)
    ->addSelect('name', 'title')
    ->execute()
    ->indexBy('name')->column('title');
  foreach ($items as $i => $item) {
    $entityTitle = $entityTitles[$item['entity_type']] ?? '';
    $node = [
      'label' => $item['title'],
      'url' => $item['view_url'],
      'name' => 'recent_items_' . $i,
      'attr' => ['title' => E::ts('View %1', [1 => $entityTitle])],
      'icon' => 'crm-i fa-fw ' . ($item['icon'] ?? 'fa-gear'),
      'child' => [
        [
          'label' => E::ts('View %1', [1 => $entityTitle]),
          'url' => $item['view_url'],
          'name' => 'recent_items_' . $i . '_view',
        ],
      ],
    ];
    if (!empty($item['edit_url'])) {
      $node['child'][] = [
        'label' => E::ts('Edit %1', [1 => $entityTitle]),
        'url' => $item['edit_url'],
        'name' => 'recent_items_' . $i . '_edit',
      ];
    }
    $menu['child'][] = $node;
  }
  return $menu;
}

/**
 * Remove related memberships from the recent items.
 *
 * Saving a primary membership also updates all of its related
 * memberships (e.g. the employees covered by a company's membership),
 * and each of those updates adds a recent item, flooding the menu.
 * Only the primary membership should be listed.
 *
 * @param array $items
 *   Recent items as returned by the RecentItem API.
 * @param array|NULL $relatedMembershipIds
 *   Ids of memberships known to be related (owner_membership_id set).
 *   Looked up via the API when NULL; injectable for testing.
 *
 * @return array
 *   Re-indexed recent items without related memberships.
 */
function _recentmenu_without_related_memberships(array $items, $relatedMembershipIds = NULL) {
  $membershipIds = [];
  foreach ($items as $item) {
    if (($item['entity_type'] ?? NULL) === 'Membership' && !empty($item['entity_id'])) {
      $membershipIds[] = (int) $item['entity_id'];
    }
  }
  if (!$membershipIds) {
    return array_values($items);
  }
  if ($relatedMembershipIds === NULL) {
    try {
      $relatedMembershipIds = \Civi\Api4\Membership::get(FALSE)
        ->addSelect('id')
        ->addWhere('id', 'IN', $membershipIds)
        ->addWhere('owner_membership_id', 'IS NOT NULL')
        ->execute()
        ->column('id');
    }
    catch (Exception $e) {
      // Never break the menu over this lookup.
      return array_values($items);
    }
  }
  $relatedMembershipIds = array_map('intval', $relatedMembershipIds);
  return array_values(array_filter($items, function ($item) use ($relatedMembershipIds) {
    return ($item['entity_type'] ?? NULL) !== 'Membership'
      || !in_array((int) ($item['entity_id'] ?? 0), $relatedMembershipIds, TRUE);
  }));
}
