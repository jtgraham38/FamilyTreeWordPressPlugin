<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

use jtgraham38\jgwordpresskit\PluginFeature;

/**
 * Global plugin settings for Graham Family Trees.
 */
class FamilyTree_SettingsFeature extends PluginFeature {

    /**
     * Register filters for this feature.
     */
    public function add_filters() {
        // No filters yet.
    }

    /**
     * Register admin menu and Settings API hooks.
     */
    public function add_actions() {
        add_action('admin_menu', array($this, 'register_menu'));
        add_action('admin_init', array($this, 'register_settings'));
    }

    /**
     * Add a top-level Family Tree settings page.
     */
    public function register_menu() {
        add_menu_page(
            __('Family Tree', 'graham-family-tree'),
            __('Family Tree', 'graham-family-tree'),
            'manage_options',
            $this->prefixed('settings'),
            array($this, 'render_settings_page'),
            'dashicons-groups',
            58
        );
    }

    /**
     * Register Settings API sections and fields.
     */
    public function register_settings() {
        $page = $this->prefixed('settings');
        $group = $this->prefixed('settings_group');
        $section = $this->prefixed('general_section');

        // General settings section.
        add_settings_section(
            $section,
            __('General', 'graham-family-tree'),
            function () {
                echo '<p>' . esc_html__('Configure defaults for family tree profiles.', 'graham-family-tree') . '</p>';
            },
            $page
        );

        // Default visibility for new profiles.
        add_settings_field(
            $this->prefixed('default_visibility'),
            __('Default profile visibility', 'graham-family-tree'),
            function () {
                require $this->get_base_dir() . 'features/settings/elements/settings/default_visibility_input.php';
            },
            $page,
            $section
        );

        // Who may edit relationship links on their own profile.
        add_settings_field(
            $this->prefixed('allow_self_edit_relationships'),
            __('Allow users to edit their own relationships', 'graham-family-tree'),
            function () {
                require $this->get_base_dir() . 'features/settings/elements/settings/allow_self_edit_relationships_input.php';
            },
            $page,
            $section
        );

        register_setting(
            $group,
            $this->prefixed('default_visibility'),
            array(
                'type' => 'string',
                'description' => 'Default visibility for new family tree profiles.',
                'sanitize_callback' => array($this, 'sanitize_visibility'),
                'default' => 'members',
                'show_in_rest' => false,
            )
        );

        register_setting(
            $group,
            $this->prefixed('allow_self_edit_relationships'),
            array(
                'type' => 'boolean',
                'description' => 'Whether non-admin users may edit parent/spouse/child links on their own profile.',
                'sanitize_callback' => function ($input) {
                    return !empty($input) ? 1 : 0;
                },
                'default' => 1,
                'show_in_rest' => false,
            )
        );
    }

    /**
     * Sanitize a visibility option value.
     *
     * @param mixed $input Raw input.
     * @return string
     */
    public function sanitize_visibility($input) {
        $allowed = array('public', 'members', 'private');
        $value = sanitize_text_field((string) $input);
        return in_array($value, $allowed, true) ? $value : 'members';
    }

    /**
     * Render the settings page markup.
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        require $this->get_base_dir() . 'features/settings/elements/_inputs.php';
    }

    /**
     * Default visibility for new profiles.
     *
     * @return string
     */
    public function get_default_visibility() {
        $value = get_option($this->prefixed('default_visibility'), 'members');
        return $this->sanitize_visibility($value);
    }

    /**
     * Whether non-admins may edit their own relationship fields.
     *
     * @return bool
     */
    public function allow_self_edit_relationships() {
        return (bool) get_option($this->prefixed('allow_self_edit_relationships'), 1);
    }

    /**
     * Remove settings options on uninstall.
     */
    public function uninstall() {
        delete_option($this->prefixed('default_visibility'));
        delete_option($this->prefixed('allow_self_edit_relationships'));
    }
}
