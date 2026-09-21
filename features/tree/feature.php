<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

use jtgraham38\jgwordpresskit\PluginFeature;

/**
 * Shortcode that renders an interactive family tree via family-chart.
 *
 * @see https://github.com/donatso/family-chart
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
     * Register D3, family-chart, and shortcode assets.
     */
    public function register_assets() {
        $version = $this->config('version');
        if (!$version) {
            $version = '1.0.0';
        }

        $base = $this->get_base_url() . 'features/tree/assets/';

        // D3 (peer dependency of family-chart).
        wp_register_script(
            $this->prefixed('d3'),
            $base . 'js/d3.min.js',
            array(),
            '7.9.0',
            true
        );

        // family-chart UMD build (exposes global f3).
        wp_register_script(
            $this->prefixed('family-chart'),
            $base . 'js/family-chart.min.js',
            array($this->prefixed('d3')),
            '0.9.0',
            true
        );

        wp_register_style(
            $this->prefixed('family-chart'),
            $base . 'css/family-chart.css',
            array(),
            '0.9.0'
        );

        wp_register_script(
            $this->prefixed('tree'),
            $base . 'js/tree.js',
            array($this->prefixed('family-chart')),
            $version,
            true
        );

        wp_register_style(
            $this->prefixed('tree'),
            $base . 'css/tree.css',
            array($this->prefixed('family-chart')),
            $version
        );
    }

    /**
     * Shortcode callback: optional root_user_id, or all=1 for every visible member.
     *
     * @param array|string $atts Shortcode attributes.
     * @return string
     */
    public function render_shortcode($atts) {
        $atts = shortcode_atts(
            array(
                'root_user_id'  => 0,
                'all'           => '0',
                'start_user_id' => 0,
            ),
            $atts,
            $this->prefixed('tree')
        );

        $show_all = in_array(strtolower((string) $atts['all']), array('1', 'true', 'yes'), true);
        $user_feature = $this->get_feature('user');
        if (!$user_feature) {
            return '<p class="gra-tree-tree-error">'
                . esc_html__('Family tree is not available.', 'graham-family-tree')
                . '</p>';
        }

        $root = null;
        $chart_data = array();
        $main_id = '';

        if ($show_all) {
            // Full site tree: every member the viewer may see.
            $chart_data = $this->build_all_family_chart_data();
            if (!empty($chart_data)) {
                $main_id = $this->pick_main_id_from_chart_data(
                    $chart_data,
                    absint($atts['start_user_id'])
                );
            }
        } else {
            $root_id = absint($atts['root_user_id']);
            if ($root_id < 1) {
                $root_id = (int) get_the_author_meta('ID');
                if ($root_id < 1) {
                    $root_id = get_current_user_id();
                }
            }

            $root = $user_feature->get_family_user($root_id);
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

            $chart_data = $this->build_family_chart_data($root);
            $main_id = (string) $root->get_id();
        }

        if (empty($chart_data)) {
            return '<p class="gra-tree-tree-error">'
                . esc_html__('No visible family members to display.', 'graham-family-tree')
                . '</p>';
        }

        wp_enqueue_style($this->prefixed('tree'));
        wp_enqueue_script($this->prefixed('tree'));

        $chart_id = $this->prefixed('chart_') . wp_unique_id();
        $height = (int) $this->config('family_chart_height');
        if ($height < 200) {
            $height = 700;
        }

        ob_start();
        require $this->get_base_dir() . 'features/tree/elements/tree.php';
        return (string) ob_get_clean();
    }

    /**
     * Walk relationships from the root into family-chart data format.
     *
     * @param Graham_FamilyTreeUser $root Focus person.
     * @return array[]
     */
    private function build_family_chart_data(Graham_FamilyTreeUser $root) {
        $people = array();
        $queue = array($root);

        while (!empty($queue)) {
            /** @var Graham_FamilyTreeUser $person */
            $person = array_shift($queue);
            $id = $person->get_id();

            if (isset($people[$id])) {
                continue;
            }
            if (!$person->can_current_user_view() || !$person->show_on_tree()) {
                continue;
            }

            $people[$id] = $person;

            foreach (array_merge($person->get_parents(), $person->get_spouses(), $person->get_children()) as $related) {
                if (!isset($people[$related->get_id()])) {
                    $queue[] = $related;
                }
            }
        }

        return $this->people_to_chart_data($people);
    }

    /**
     * Include every visible, tree-enabled member (not limited to one root's network).
     *
     * @return array[]
     */
    private function build_all_family_chart_data() {
        $user_ids = get_users(array(
            'fields' => 'ID',
            'number' => -1,
        ));

        $people = array();
        foreach ($user_ids as $user_id) {
            $person = Graham_FamilyTreeUser::from_user_id((int) $user_id);
            if (!$person instanceof Graham_FamilyTreeUser) {
                continue;
            }
            if (!$person->can_current_user_view() || !$person->show_on_tree()) {
                continue;
            }
            $people[$person->get_id()] = $person;
        }

        return $this->people_to_chart_data($people);
    }

    /**
     * Convert a person map into family-chart datums with filtered rels.
     *
     * @param array<int,Graham_FamilyTreeUser> $people Visible people keyed by ID.
     * @return array[]
     */
    private function people_to_chart_data(array $people) {
        $visible_ids = array_map('strval', array_keys($people));
        $data = array();
        foreach ($people as $person) {
            $data[] = $this->person_to_family_chart_datum($person, $visible_ids, $people);
        }
        return $data;
    }

    /**
     * Choose an initial focus for the all-users tree.
     *
     * Optional start_user_id wins when that person is on the chart.
     * Otherwise the person born least recently (earliest birth date).
     *
     * @param array[] $chart_data    family-chart data.
     * @param int     $start_user_id Optional focus user ID.
     * @return string
     */
    private function pick_main_id_from_chart_data(array $chart_data, $start_user_id = 0) {
        $start_user_id = (int) $start_user_id;

        // Use the requested start person when they are visible on this chart.
        if ($start_user_id > 0) {
            foreach ($chart_data as $datum) {
                if ((int) $datum['id'] === $start_user_id) {
                    return (string) $datum['id'];
                }
            }
        }

        // Default: earliest birth date among members who have one.
        $oldest_id = '';
        $oldest_date = '';
        foreach ($chart_data as $datum) {
            $birthday = isset($datum['data']['birthday']) ? (string) $datum['data']['birthday'] : '';
            if ($birthday === '') {
                continue;
            }
            if ($oldest_date === '' || strcmp($birthday, $oldest_date) < 0) {
                $oldest_date = $birthday;
                $oldest_id = (string) $datum['id'];
            }
        }
        if ($oldest_id !== '') {
            return $oldest_id;
        }

        return isset($chart_data[0]['id']) ? (string) $chart_data[0]['id'] : '';
    }

    /**
     * Map one family user to a family-chart datum object.
     *
     * @param Graham_FamilyTreeUser                 $person      Person to map.
     * @param string[]                              $visible_ids IDs included in this chart.
     * @param array<int,Graham_FamilyTreeUser>      $people      Visible people keyed by ID.
     * @return array
     */
    private function person_to_family_chart_datum(Graham_FamilyTreeUser $person, array $visible_ids, array $people) {
        $wp_user = $person->get_wp_user();
        // family-chart: M/F color cards; any other value uses genderless styling.
        $gender = $person->get_sex();
        if ($gender !== 'M' && $gender !== 'F') {
            $gender = '';
        }

        $filter_ids = function ($ids) use ($visible_ids) {
            $out = array();
            foreach ($ids as $id) {
                $id = (string) (int) $id;
                if (in_array($id, $visible_ids, true)) {
                    $out[] = $id;
                }
            }
            return $out;
        };

        // Children left-to-right: oldest birth date first, unknown dates last.
        $child_ids = $filter_ids($person->get_child_ids());
        usort($child_ids, function ($a, $b) use ($people) {
            $a_date = isset($people[(int) $a]) ? $people[(int) $a]->get_birth_date() : '';
            $b_date = isset($people[(int) $b]) ? $people[(int) $b]->get_birth_date() : '';
            if ($a_date === '' && $b_date === '') {
                return 0;
            }
            if ($a_date === '') {
                return 1;
            }
            if ($b_date === '') {
                return -1;
            }
            return strcmp($a_date, $b_date);
        });

        $avatar = $person->get_photo_url(128);

        return array(
            'id'   => (string) $person->get_id(),
            'data' => array(
                'gender'      => $gender,
                'first name'  => $wp_user->first_name !== '' ? $wp_user->first_name : $person->get_display_name(),
                'last name'   => $wp_user->last_name,
                'birthday'    => $person->get_birth_date(),
                'avatar'      => $avatar,
                'author_url'  => get_author_posts_url($person->get_id()),
            ),
            'rels' => array(
                'parents'  => $filter_ids($person->get_parent_ids()),
                'spouses'  => $filter_ids($person->get_spouse_ids()),
                'children' => $child_ids,
            ),
        );
    }
}
