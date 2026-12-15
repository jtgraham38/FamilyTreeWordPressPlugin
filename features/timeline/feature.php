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
     * Register frontend styles and scripts for the interactive timeline.
     */
    public function register_assets() {
        $version = $this->config('version');
        if (!$version) {
            $version = '1.0.0';
        }

        $base = $this->get_base_url() . 'features/timeline/assets/';

        // d3-milestones library (https://github.com/walterra/d3-milestones).
        wp_register_style(
            $this->prefixed('d3-milestones'),
            $base . 'css/d3-milestones.css',
            array(),
            $version
        );
        wp_register_script(
            $this->prefixed('d3-milestones'),
            $base . 'js/d3-milestones.min.js',
            array(),
            $version,
            true
        );

        // Plugin timeline chrome + initializer (depends on d3-milestones).
        wp_register_style(
            $this->prefixed('timeline'),
            $base . 'css/timeline.css',
            array($this->prefixed('d3-milestones')),
            $version
        );
        wp_register_script(
            $this->prefixed('timeline'),
            $base . 'js/timeline.js',
            array($this->prefixed('d3-milestones')),
            $version,
            true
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
        $chart_events = $this->events_for_chart($events, $person);
        $timeline_id = wp_unique_id('gra-tree-timeline-');

        wp_enqueue_style($this->prefixed('timeline'));
        wp_enqueue_script($this->prefixed('timeline'));

        ob_start();
        require $this->get_base_dir() . 'features/timeline/elements/timeline.php';
        return (string) ob_get_clean();
    }

    /**
     * Build timeline events from profile dates and author posts.
     * The person's birth is the earliest event and their death is the latest.
     *
     * @param Graham_FamilyTreeUser $person Family member.
     * @return array[]
     */
    private function build_events(Graham_FamilyTreeUser $person) {
        $events = array();

        // Person's own birth/death → link to their author archive.
        $person_url = get_author_posts_url($person->get_id());

        // Own birth sorts ahead of anything else on the same day.
        $birth = $person->get_birth_date();
        if ($birth !== '') {
            $events[] = array(
                'date'  => $birth,
                'title' => __('Born', 'graham-family-tree'),
                'body'  => $person->get_birth_place(),
                'type'  => 'birth',
                'url'   => $person_url,
                'sort'  => -1,
            );
        }

        // Own death sorts after anything else on the same day.
        $death = $person->get_death_date();
        if ($death !== '') {
            $events[] = array(
                'date'  => $death,
                'title' => __('Died', 'graham-family-tree'),
                'body'  => '',
                'type'  => 'death',
                'url'   => $person_url,
                'sort'  => 1,
            );
        }

        // Children's birth and death dates as life events (link to that child).
        foreach ($person->get_children() as $child) {
            $child_url = get_author_posts_url($child->get_id());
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
                    'url'   => $child_url,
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
                    'url'   => $child_url,
                );
            }
        }

        // Parents' deaths only. A parent's birth is before this person's life.
        foreach ($person->get_parents() as $parent) {
            $parent_url = get_author_posts_url($parent->get_id());
            $parent_death = $parent->get_death_date();

            if ($parent_death !== '') {
                $events[] = array(
                    'date'  => $parent_death,
                    'title' => sprintf(
                        /* translators: %s: parent display name */
                        __('Death of parent %s', 'graham-family-tree'),
                        $parent->get_display_name()
                    ),
                    'body'  => '',
                    'type'  => 'death',
                    'url'   => $parent_url,
                );
            }
        }

        // Marriage / partnership start dates → link to the spouse.
        foreach ($person->get_spouses() as $spouse) {
            $married_on = $person->get_spouse_date($spouse->get_id());
            if ($married_on === '') {
                continue;
            }
            $events[] = array(
                'date'  => $married_on,
                'title' => sprintf(
                    /* translators: %s: spouse display name */
                    __('Married %s', 'graham-family-tree'),
                    $spouse->get_display_name()
                ),
                'body'  => '',
                'type'  => 'marriage',
                'url'   => get_author_posts_url($spouse->get_id()),
            );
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

        // Nothing before this person's birth, and nothing after their death.
        $bounded = array();
        foreach ($events as $event) {
            $date = isset($event['date']) ? (string) $event['date'] : '';
            if ($birth !== '' && $date !== '' && strcmp($date, $birth) < 0) {
                continue;
            }
            if ($death !== '' && $date !== '' && strcmp($date, $death) > 0) {
                continue;
            }
            $bounded[] = $event;
        }
        $events = $bounded;

        // Birth first, then chronological order, then death.
        usort($events, function ($a, $b) {
            $by_date = strcmp($a['date'], $b['date']);
            if ($by_date !== 0) {
                return $by_date;
            }
            $a_sort = isset($a['sort']) ? (int) $a['sort'] : 0;
            $b_sort = isset($b['sort']) ? (int) $b['sort'] : 0;
            return $a_sort <=> $b_sort;
        });

        return $events;
    }

    /**
     * Map internal events to a compact d3-milestones payload.
     *
     * Titles only (no excerpts). Per calendar year: always keep birth/death/marriage,
     * then fill remaining slots up to 5, then a "+ N more" overflow label.
     * That overflow label links to the person's author archive for the same year.
     *
     * @param array[]               $events Events from build_events().
     * @param Graham_FamilyTreeUser $person Timeline subject, used for the year archive link.
     * @return array[]
     */
    private function events_for_chart(array $events, Graham_FamilyTreeUser $person) {
        $max_per_year = 5;

        // Bucket events by calendar year for label capping.
        $by_year = array();
        foreach ($events as $event) {
            $date = isset($event['date']) ? (string) $event['date'] : '';
            if ($date === '' || strlen($date) < 4) {
                continue;
            }
            $year = substr($date, 0, 4);
            $by_year[$year][] = $event;
        }

        ksort($by_year);

        $chart_events = array();
        foreach ($by_year as $year => $year_events) {
            $life = array();
            $other = array();

            // Births, deaths, and marriages always take priority over posts/stories.
            foreach ($year_events as $event) {
                $type = isset($event['type']) ? (string) $event['type'] : '';
                if ($type === 'birth' || $type === 'death' || $type === 'marriage') {
                    $life[] = $event;
                } else {
                    $other[] = $event;
                }
            }

            // Keep every life event; fill leftover slots from other events.
            $other_slots = max(0, $max_per_year - count($life));
            $shown_other = array_slice($other, 0, $other_slots);
            $hidden_count = count($other) - count($shown_other);

            $selected = array_merge($life, $shown_other);
            // Same-day order: own birth first, own death last.
            usort($selected, function ($a, $b) {
                $by_date = strcmp($a['date'], $b['date']);
                if ($by_date !== 0) {
                    return $by_date;
                }
                $a_sort = isset($a['sort']) ? (int) $a['sort'] : 0;
                $b_sort = isset($b['sort']) ? (int) $b['sort'] : 0;
                return $a_sort <=> $b_sort;
            });

            // Overflow label for this year. On a death year it shares the death date so it stays before "Died".
            $overflow_row = null;
            if ($hidden_count > 0) {
                $overflow_timestamp = $year . '-12-31';
                foreach ($selected as $event) {
                    if (isset($event['sort']) && (int) $event['sort'] === 1) {
                        $overflow_timestamp = (string) $event['date'];
                        break;
                    }
                }
                $overflow_row = array(
                    'timestamp' => $overflow_timestamp,
                    'text'      => sprintf(
                        /* translators: %d: number of hidden events */
                        __('+ %d more', 'graham-family-tree'),
                        $hidden_count
                    ),
                    'url'       => add_query_arg(
                        'year',
                        (int) $year,
                        get_author_posts_url($person->get_id())
                    ),
                );
            }

            foreach ($selected as $event) {
                $is_own_death = isset($event['sort']) && (int) $event['sort'] === 1;

                // Place the overflow label immediately before this person's death.
                if ($overflow_row && $is_own_death && $overflow_row['timestamp'] === (string) $event['date']) {
                    $chart_events[] = $overflow_row;
                    $overflow_row = null;
                }

                $row = array(
                    'timestamp' => (string) $event['date'],
                    'text'      => isset($event['title']) ? (string) $event['title'] : '',
                );
                if (!empty($event['url'])) {
                    $row['url'] = (string) $event['url'];
                }
                $chart_events[] = $row;
            }

            // Years without this person's death keep the overflow at the end of the year.
            if ($overflow_row) {
                $chart_events[] = $overflow_row;
            }
        }

        return $chart_events;
    }
}
