<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

use jtgraham38\jgwordpresskit\PluginFeature;

/**
 * Shortcode that renders a chronological timeline for a family member.
 */
class FamilyTree_TimelineFeature extends PluginFeature {

    /**
     * Register filters for this feature.
     */
    public function add_filters() {
        // No filters yet.
    }

    /**
     * Register the timeline shortcode.
     */
    public function add_actions() {
        add_shortcode($this->prefixed('timeline'), array($this, 'render_shortcode'));
        add_action('wp_enqueue_scripts', array($this, 'register_assets'));
    }

    /**
     * Register frontend styles for the timeline.
     */
    public function register_assets() {
        $version = $this->config('version');
        if (!$version) {
            $version = '1.0.0';
        }

        wp_register_style(
            $this->prefixed('timeline'),
            $this->get_base_url() . 'features/timeline/assets/css/timeline.css',
            array(),
            $version
        );
    }

    /**
     * Shortcode callback: prefixed timeline tag with optional user_id.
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
            $this->prefixed('timeline')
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
            return '<p class="gra-tree-timeline-error">'
                . esc_html__('Person not found.', 'graham-family-tree')
                . '</p>';
        }

        if (!$person->can_current_user_view() || !$person->show_on_timeline()) {
            return '<p class="gra-tree-timeline-error">'
                . esc_html__('This timeline is not available.', 'graham-family-tree')
                . '</p>';
        }

        $events = $this->build_events($person);
        wp_enqueue_style($this->prefixed('timeline'));

        ob_start();
        require $this->get_base_dir() . 'features/timeline/elements/timeline.php';
        return (string) ob_get_clean();
    }

    /**
     * Build sorted timeline events from profile dates and author posts.
     *
     * @param Graham_FamilyTreeUser $person Family member.
     * @return array[]
     */
    private function build_events(Graham_FamilyTreeUser $person) {
        $events = array();

        $birth = $person->get_birth_date();
        if ($birth !== '') {
            $events[] = array(
                'date'  => $birth,
                'title' => __('Born', 'graham-family-tree'),
                'body'  => $person->get_birth_place(),
                'type'  => 'birth',
            );
        }

        $death = $person->get_death_date();
        if ($death !== '') {
            $events[] = array(
                'date'  => $death,
                'title' => __('Died', 'graham-family-tree'),
                'body'  => '',
                'type'  => 'death',
            );
        }

        // Children's birth and death dates as life events.
        foreach ($person->get_children() as $child) {
            $child_birth = $child->get_birth_date();
            $child_death = $child->get_death_date();

            if ($child_birth !== '') {
                $events[] = array(
                    'date'  => $child_birth,
                    'title' => sprintf(
                        /* translators: %s: child display name */
                        __('Birth of %s', 'graham-family-tree'),
                        $child->get_display_name()
                    ),
                    'body'  => $child->get_birth_place(),
                    'type'  => 'birth',
                );
            }
            if ($child_death !== '') {
                $events[] = array(
                    'date'  => $child_death,
                    'title' => sprintf(
                        /* translators: %s: child display name */
                        __('Death of %s', 'graham-family-tree'),
                        $child->get_display_name()
                    ),
                    'body'  => '',
                    'type'  => 'death',
                );
            }
        }

        // Author posts as life events / milestones (count from config).
        $posts_per_page = (int) $this->config('timeline_posts_per_page');
        if ($posts_per_page < 1) {
            $posts_per_page = 50;
        }

        $posts = get_posts(array(
            'author'         => $person->get_id(),
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => $posts_per_page,
            'orderby'        => 'date',
            'order'          => 'ASC',
        ));

        foreach ($posts as $post) {
            $events[] = array(
                'date'  => get_the_date('Y-m-d', $post),
                'title' => get_the_title($post),
                'body'  => wp_trim_words(wp_strip_all_tags($post->post_content), 30),
                'type'  => 'post',
                'url'   => get_permalink($post),
            );
        }

        usort($events, function ($a, $b) {
            return strcmp($a['date'], $b['date']);
        });

        return $events;
    }
}
