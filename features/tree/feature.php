<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

use jtgraham38\jgwordpresskit\PluginFeature;

/**
 * Shortcode that renders a family tree from stored relationships.
 */
class FamilyTree_TreeFeature extends PluginFeature {

    /**
     * Register filters for this feature.
     */
    public function add_filters() {
        // No filters yet.
    }

    /**
     * Register the tree shortcode.
     */
    public function add_actions() {
        add_shortcode($this->prefixed('tree'), array($this, 'render_shortcode'));
        add_action('wp_enqueue_scripts', array($this, 'register_assets'));
    }

    /**
     * Register frontend styles for the tree.
     */
    public function register_assets() {
        $version = $this->config('version');
        if (!$version) {
            $version = '1.0.0';
        }

        wp_register_style(
            $this->prefixed('tree'),
            $this->get_base_url() . 'features/tree/assets/css/tree.css',
            array(),
            $version
        );
    }

    /**
     * Shortcode callback: prefixed tree tag with optional root_user_id.
     *
     * @param array|string $atts Shortcode attributes.
     * @return string
     */
    public function render_shortcode($atts) {
        $atts = shortcode_atts(
            array(
                'root_user_id' => 0,
            ),
            $atts,
            $this->prefixed('tree')
        );

        $root_id = absint($atts['root_user_id']);
        if ($root_id < 1) {
            $root_id = (int) get_the_author_meta('ID');
            if ($root_id < 1) {
                $root_id = get_current_user_id();
            }
        }

        // Resolve the root person through the user feature.
        $user_feature = $this->get_feature('user');
        $root = $user_feature ? $user_feature->get_family_user($root_id) : null;
        if (!$root instanceof Graham_FamilyTreeUser) {
            return '<p class="gra-tree-tree-error">'
                . esc_html__('Person not found.', 'graham-family-tree')
                . '</p>';
        }

        if (!$root->can_current_user_view() || !$root->show_on_tree()) {
            return '<p class="gra-tree-tree-error">'
                . esc_html__('This family tree is not available.', 'graham-family-tree')
                . '</p>';
        }

        wp_enqueue_style($this->prefixed('tree'));

        ob_start();
        echo '<div class="gra-tree-tree">';
        echo '<h3 class="gra-tree-tree__heading">' . esc_html__('Family Tree', 'graham-family-tree') . '</h3>';
        $this->render_person_branch($root, array());
        echo '</div>';
        return (string) ob_get_clean();
    }

    /**
     * Recursively render a person and their spouses/children as nested lists.
     *
     * @param Graham_FamilyTreeUser $person   Current person.
     * @param int[]                 $visited  IDs already rendered (cycle guard).
     */
    private function render_person_branch(Graham_FamilyTreeUser $person, array $visited) {
        $id = $person->get_id();
        if (in_array($id, $visited, true)) {
            return;
        }
        $visited[] = $id;

        if (!$person->can_current_user_view() || !$person->show_on_tree()) {
            return;
        }

        echo '<ul class="gra-tree-tree__list">';
        echo '<li class="gra-tree-tree__person">';
        echo '<span class="gra-tree-tree__name">' . esc_html($person->get_display_name()) . '</span>';

        // Spouses listed inline.
        $spouses = $person->get_spouses();
        $visible_spouses = array();
        foreach ($spouses as $spouse) {
            if ($spouse->can_current_user_view() && $spouse->show_on_tree()) {
                $visible_spouses[] = $spouse;
            }
        }
        if (!empty($visible_spouses)) {
            $names = array();
            foreach ($visible_spouses as $spouse) {
                $names[] = $spouse->get_display_name();
            }
            echo ' <span class="gra-tree-tree__spouses">('
                . esc_html__('with', 'graham-family-tree') . ' '
                . esc_html(implode(', ', $names))
                . ')</span>';
        }

        // Children as nested branch.
        $children = $person->get_children();
        $visible_children = array();
        foreach ($children as $child) {
            if ($child->can_current_user_view() && $child->show_on_tree()) {
                $visible_children[] = $child;
            }
        }
        foreach ($visible_children as $child) {
            $this->render_person_branch($child, $visited);
        }

        echo '</li>';
        echo '</ul>';
    }
}
