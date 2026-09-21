<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

use jtgraham38\jgwordpresskit\PluginFeature;

/**
 * Shortcode that prints stored family-tree details as simple labeled text.
 */
class FamilyTree_ProfileFeature extends PluginFeature {

    /**
     * Register filters for this feature.
     */
    public function add_filters() {
        // No filters yet.
    }

    /**
     * Register the profile shortcode.
     */
    public function add_actions() {
        add_shortcode($this->prefixed('profile'), array($this, 'render_shortcode'));
    }

    /**
     * Shortcode callback: prefixed profile tag with optional user_id.
     *
     * @param array|string $atts Shortcode attributes.
     * @return string
     */
    public function render_shortcode($atts) {
        $atts = shortcode_atts(
            array(
                'user_id' => 0,
            ),
            $atts,
            $this->prefixed('profile')
        );

        $user_id = absint($atts['user_id']);
        if ($user_id < 1) {
            // Fall back to current post author, then current user.
            $user_id = (int) get_the_author_meta('ID');
            if ($user_id < 1) {
                $user_id = get_current_user_id();
            }
        }

        // Resolve the person through the user feature.
        $user_feature = $this->get_feature('user');
        $person = $user_feature ? $user_feature->get_family_user($user_id) : null;
        if (!$person instanceof Graham_FamilyTreeUser) {
            return '<p class="gra-tree-profile-error">'
                . esc_html__('Person not found.', 'graham-family-tree')
                . '</p>';
        }

        if (!$person->can_current_user_view()) {
            return '<p class="gra-tree-profile-error">'
                . esc_html__('This profile is not available.', 'graham-family-tree')
                . '</p>';
        }

        $parts = array();

        // Birth date stored on the family-tree profile.
        $birth_date = $person->get_birth_date();
        if ($birth_date !== '') {
            $parts[] = sprintf(
                /* translators: %s: formatted birth date */
                __('Birthdate: %s', 'graham-family-tree'),
                $this->format_profile_date($birth_date)
            );
        }

        // Birth place stored on the family-tree profile.
        $birth_place = $person->get_birth_place();
        if ($birth_place !== '') {
            $parts[] = sprintf(
                /* translators: %s: birth place */
                __('Birthplace: %s', 'graham-family-tree'),
                $birth_place
            );
        }

        // Death date stored on the family-tree profile.
        $death_date = $person->get_death_date();
        if ($death_date !== '') {
            $parts[] = sprintf(
                /* translators: %s: formatted death date */
                __('Death date: %s', 'graham-family-tree'),
                $this->format_profile_date($death_date)
            );
        }

        // Sex used for tree card colors.
        $sex = $person->get_sex();
        if ($sex === 'M' || $sex === 'F') {
            $parts[] = sprintf(
                /* translators: %s: sex label */
                __('Sex: %s', 'graham-family-tree'),
                $sex === 'M' ? __('Male', 'graham-family-tree') : __('Female', 'graham-family-tree')
            );
        }

        // Visible parent names.
        $parent_names = array();
        foreach ($person->get_parents() as $parent) {
            if ($parent->can_current_user_view()) {
                $parent_names[] = $parent->get_display_name();
            }
        }
        if (!empty($parent_names)) {
            $parts[] = sprintf(
                /* translators: %s: comma-separated parent names */
                __('Parents: %s', 'graham-family-tree'),
                implode(', ', $parent_names)
            );
        }

        // Visible spouses with optional partnership start date.
        $spouse_bits = array();
        foreach ($person->get_spouses() as $spouse) {
            if (!$spouse->can_current_user_view()) {
                continue;
            }
            $married_on = $person->get_spouse_date($spouse->get_id());
            if ($married_on !== '') {
                $spouse_bits[] = sprintf(
                    /* translators: 1: spouse name, 2: partnership start date */
                    __('%1$s (since %2$s)', 'graham-family-tree'),
                    $spouse->get_display_name(),
                    $this->format_profile_date($married_on)
                );
            } else {
                $spouse_bits[] = $spouse->get_display_name();
            }
        }
        if (!empty($spouse_bits)) {
            $parts[] = sprintf(
                /* translators: %s: comma-separated spouse names */
                __('Spouses: %s', 'graham-family-tree'),
                implode(', ', $spouse_bits)
            );
        }

        // Visible child names.
        $child_names = array();
        foreach ($person->get_children() as $child) {
            if ($child->can_current_user_view()) {
                $child_names[] = $child->get_display_name();
            }
        }
        if (!empty($child_names)) {
            $parts[] = sprintf(
                /* translators: %s: comma-separated child names */
                __('Children: %s', 'graham-family-tree'),
                implode(', ', $child_names)
            );
        }

        if (empty($parts)) {
            return '';
        }

        ob_start();
        require $this->get_base_dir() . 'features/profile/elements/profile.php';
        return (string) ob_get_clean();
    }

    /**
     * Format a stored Y-m-d value with the site date format.
     *
     * @param string $date Y-m-d date.
     * @return string
     */
    private function format_profile_date($date) {
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) {
            return $date;
        }
        return wp_date(get_option('date_format'), $dt->getTimestamp());
    }
}
