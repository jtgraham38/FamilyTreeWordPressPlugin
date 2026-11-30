<?php
/**
 * Uninstall cleanup for Graham Family Trees.
 */

// Exit if not uninstalling.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/features/settings/feature.php';
require_once __DIR__ . '/features/user/feature.php';
require_once __DIR__ . '/features/authors_cpt/feature.php';
require_once __DIR__ . '/features/profile/feature.php';
require_once __DIR__ . '/features/timeline/feature.php';
require_once __DIR__ . '/features/tree/feature.php';
require_once __DIR__ . '/features/notifications/feature.php';

use jtgraham38\jgwordpresskit\Plugin;

// Same config shape as tree.php so features can read via config() during cleanup.
$gra_tree_config = array(
    'version'                 => '1.0.0',
    'timeline_posts_per_page' => 50,
    'max_parents'             => 2,
    'family_chart_height'     => 700,
);

// Rebuild the plugin so feature uninstall methods can run.
$plugin = new Plugin(
    'gra_tree_',
    plugin_dir_path(__FILE__),
    plugin_dir_url(__FILE__),
    $gra_tree_config
);
$plugin->register_feature('settings', new FamilyTree_SettingsFeature());
$plugin->register_feature('user', new FamilyTree_UserFeature());
$plugin->register_feature('authors_cpt', new FamilyTree_AuthorsCptFeature());
$plugin->register_feature('profile', new FamilyTree_ProfileFeature());
$plugin->register_feature('timeline', new FamilyTree_TimelineFeature());
$plugin->register_feature('tree', new FamilyTree_TreeFeature());
$plugin->register_feature('notifications', new FamilyTree_NotificationsFeature());
$plugin->uninstall();
