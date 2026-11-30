<?php
/**
 * Plugin Name:	Graham Family Trees Plugin
 * Plugin URI:	https://jacob-t-graham.com
 * Description:	Family tree builder, associated with user profiles.
 * Version:	1.0.0
 * Requires at least: 5.2
 * Requires PHP:      7.2
 * Author:	JG Web Development
 * Author URI:	https://jacob-t-graham.com
 * License:	GPLv3 or later
 * License URI:	https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:	graham-family-tree
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

// Composer autoload (kit and dependencies).
require_once plugin_dir_path(__FILE__) . '/vendor/autoload.php';

use jtgraham38\jgwordpresskit\Plugin;

// Load feature classes.
require_once plugin_dir_path(__FILE__) . 'features/settings/feature.php';
require_once plugin_dir_path(__FILE__) . 'features/user/feature.php';
require_once plugin_dir_path(__FILE__) . 'features/authors_cpt/feature.php';
require_once plugin_dir_path(__FILE__) . 'features/profile/feature.php';
require_once plugin_dir_path(__FILE__) . 'features/timeline/feature.php';
require_once plugin_dir_path(__FILE__) . 'features/tree/feature.php';
require_once plugin_dir_path(__FILE__) . 'features/notifications/feature.php';
require_once plugin_dir_path(__FILE__) . 'features/writing/feature.php';

// Shared plugin config (read via $this->config() in features).
$gra_tree_config = array(
    'version'                 => '1.0.1',
    'timeline_posts_per_page' => 50,
    'max_parents'             => 2,
    'family_chart_height'     => 700,
);

// Plugin manager with prefix gra_tree_.
$plugin = new Plugin(
    'gra_tree_',
    plugin_dir_path(__FILE__),
    plugin_dir_url(__FILE__),
    $gra_tree_config
);

// Register features.
$plugin->register_feature('settings', new FamilyTree_SettingsFeature());
$plugin->register_feature('user', new FamilyTree_UserFeature());
$plugin->register_feature('authors_cpt', new FamilyTree_AuthorsCptFeature());
$plugin->register_feature('profile', new FamilyTree_ProfileFeature());
$plugin->register_feature('timeline', new FamilyTree_TimelineFeature());
$plugin->register_feature('tree', new FamilyTree_TreeFeature());
$plugin->register_feature('notifications', new FamilyTree_NotificationsFeature());
$plugin->register_feature('writing', new FamilyTree_WritingFeature());

// Wire hooks for all features.
$plugin->init();
