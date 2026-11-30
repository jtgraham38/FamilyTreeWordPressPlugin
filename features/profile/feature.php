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
        // Author-page biographical text: dates to archives, spouse names to their profiles.
        add_filter('get_the_author_description', array($this, 'link_author_bio'), 10, 2);
    }

    /**
     * Register the profile shortcode and the admin edit-user button.
     */
    public function add_actions() {
        add_shortcode($this->prefixed('profile'), array($this, 'render_shortcode'));
        add_action('loop_start', array($this, 'render_admin_edit_button'));
    }

    /**
     * Print an edit-user link for admins viewing an author profile.
     *
     * @param WP_Query $query Current query.
     */
    public function render_admin_edit_button($query) {
        if (is_admin() || !is_author() || !$query instanceof WP_Query || !$query->is_main_query()) {
            return;
        }

        if (!current_user_can('edit_users')) {
            return;
        }

        $edit_url = get_edit_user_link((int) get_queried_object_id());
        if ($edit_url === '') {
            return;
        }

        echo '<p><a class="gra-tree-admin-edit" href="' . esc_url($edit_url) . '">'
            . esc_html__('Edit user profile', 'graham-family-tree')
            . '</a></p>';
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
                esc_html__('Birthdate: %s', 'graham-family-tree'),
                $this->format_profile_date($birth_date)
            );
        }

        // Birth place stored on the family-tree profile.
        $birth_place = $person->get_birth_place();
        if ($birth_place !== '') {
            $parts[] = sprintf(
                /* translators: %s: birth place */
                esc_html__('Birthplace: %s', 'graham-family-tree'),
                esc_html($birth_place)
            );
        }

        // Death date stored on the family-tree profile.
        $death_date = $person->get_death_date();
        if ($death_date !== '') {
            $parts[] = sprintf(
                /* translators: %s: formatted death date */
                esc_html__('Death date: %s', 'graham-family-tree'),
                $this->format_profile_date($death_date)
            );
        }

        // Sex used for tree card colors.
        $sex = $person->get_sex();
        if ($sex === 'M' || $sex === 'F') {
            $parts[] = sprintf(
                /* translators: %s: sex label */
                esc_html__('Sex: %s', 'graham-family-tree'),
                esc_html($sex === 'M' ? __('Male', 'graham-family-tree') : __('Female', 'graham-family-tree'))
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
                esc_html__('Parents: %s', 'graham-family-tree'),
                esc_html(implode(', ', $parent_names))
            );
        }

        // Current spouse only: the latest marriage, labeled husband or wife.
        $spouse = $this->current_spouse($person);
        if ($spouse instanceof Graham_FamilyTreeUser) {
            if ($spouse->get_sex() === 'F') {
                $role = __('Wife', 'graham-family-tree');
            } elseif ($spouse->get_sex() === 'M') {
                $role = __('Husband', 'graham-family-tree');
            } else {
                $role = __('Spouse', 'graham-family-tree');
            }
            $married_on = $person->get_spouse_date($spouse->get_id());
            if ($married_on !== '') {
                $parts[] = sprintf(
                    /* translators: 1: Husband or Wife, 2: spouse name, 3: marriage date */
                    esc_html__('%1$s: %2$s (since %3$s)', 'graham-family-tree'),
                    esc_html($role),
                    $this->linked_person_name($spouse),
                    $this->format_profile_date($married_on)
                );
            } else {
                $parts[] = sprintf(
                    /* translators: 1: Husband or Wife, 2: spouse name */
                    esc_html__('%1$s: %2$s', 'graham-family-tree'),
                    esc_html($role),
                    $this->linked_person_name($spouse)
                );
            }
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
                esc_html__('Children: %s', 'graham-family-tree'),
                esc_html(implode(', ', $child_names))
            );
        }

        // Profile owners get a link to edit their WordPress / family-tree profile.
        $edit_url = '';
        if ($user_feature && $user_feature->current_user_can_edit($person->get_id())
            && (int) get_current_user_id() === (int) $person->get_id()
        ) {
            $edit_url = (string) get_edit_user_link($person->get_id());
            if ($edit_url === '') {
                $edit_url = (string) get_edit_profile_url($person->get_id());
            }
        }

        if (empty($parts) && $edit_url === '') {
            return '';
        }

        ob_start();
        require $this->get_base_dir() . 'features/profile/elements/profile.php';
        return (string) ob_get_clean();
    }

    /**
     * Link dates in an author bio, then link that person's spouse names to their profiles.
     *
     * @param string $description Biographical text.
     * @param int    $user_id     Author user ID.
     * @return string
     */
    public function link_author_bio($description, $user_id) {
        if (is_admin() || !is_string($description) || $description === '') {
            return $description;
        }

        // Dates first, so a month name that is also a spouse stays part of the date.
        $writing = $this->get_feature('writing');
        if ($writing && method_exists($writing, 'link_dates_in_html')) {
            $description = $writing->link_dates_in_html($description);
        }

        return $this->link_spouse_names($description, (int) $user_id);
    }

    /**
     * Format a stored Y-m-d value and link it to that day's archive.
     *
     * @param string $date Y-m-d date.
     * @return string Safe HTML.
     */
    private function format_profile_date($date) {
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) {
            return esc_html($date);
        }

        $label = esc_html(wp_date(get_option('date_format'), $dt->getTimestamp()));
        $url = get_day_link((int) $dt->format('Y'), (int) $dt->format('n'), (int) $dt->format('j'));
        return '<a href="' . esc_url($url) . '">' . $label . '</a>';
    }

    /**
     * The spouse from the latest marriage. With no dates stored, the last linked spouse.
     *
     * @param Graham_FamilyTreeUser $person Person whose bio is being shown.
     * @return Graham_FamilyTreeUser|null
     */
    private function current_spouse(Graham_FamilyTreeUser $person) {
        $visible = array();
        foreach ($person->get_spouses() as $spouse) {
            if ($spouse->can_current_user_view()) {
                $visible[] = $spouse;
            }
        }
        if (empty($visible)) {
            return null;
        }

        // Latest partnership start date is the current marriage.
        $current = null;
        $latest = '';
        foreach ($visible as $spouse) {
            $married_on = $person->get_spouse_date($spouse->get_id());
            if ($married_on === '' || ($latest !== '' && strcmp($married_on, $latest) <= 0)) {
                continue;
            }
            $latest = $married_on;
            $current = $spouse;
        }
        if ($current instanceof Graham_FamilyTreeUser) {
            return $current;
        }

        return $visible[count($visible) - 1];
    }

    /**
     * Display name linked to that person's author archive.
     *
     * @param Graham_FamilyTreeUser $person Family member.
     * @return string Safe HTML.
     */
    private function linked_person_name(Graham_FamilyTreeUser $person) {
        $name = esc_html($person->get_display_name());
        $url = get_author_posts_url($person->get_id());
        if ($url === '') {
            return $name;
        }
        return '<a href="' . esc_url($url) . '">' . $name . '</a>';
    }

    /**
     * Wrap visible spouse names in the bio with links to their author archives.
     *
     * @param string $text    Bio text, possibly already containing date links.
     * @param int    $user_id Author whose spouses should be linked.
     * @return string
     */
    private function link_spouse_names($text, $user_id) {
        $user_feature = $this->get_feature('user');
        $person = $user_feature ? $user_feature->get_family_user($user_id) : null;
        if (!$person instanceof Graham_FamilyTreeUser) {
            return $text;
        }

        // Only the current spouse is linked. Earlier marriages stay plain text.
        $spouse = $this->current_spouse($person);
        $name = $spouse instanceof Graham_FamilyTreeUser ? $spouse->get_display_name() : '';
        if ($name === '') {
            return $text;
        }
        $spouses = array($name => $this->linked_person_name($spouse));

        $parts = preg_split('/(<[^>]+>)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) {
            return $text;
        }

        // Skip text that is already inside a link.
        $skip = 0;
        $out = '';
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            if ($part[0] === '<') {
                if (preg_match('/^<\s*\/\s*a\b/i', $part) && $skip > 0) {
                    $skip--;
                } elseif (preg_match('/^<\s*a\b/i', $part) && substr(rtrim($part), -2) !== '/>') {
                    $skip++;
                }
                $out .= $part;
                continue;
            }
            if ($skip > 0) {
                $out .= $part;
                continue;
            }

            // Tokens keep a later, shorter name from matching inside a link already inserted.
            $tokens = array();
            $index = 0;
            foreach ($spouses as $name => $link) {
                $token = "\x00spouse" . $index . "\x00";
                $index++;
                $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($name, '/') . '(?![\p{L}\p{N}])/u';
                $replaced = preg_replace($pattern, $token, $part);
                if (is_string($replaced)) {
                    $part = $replaced;
                    $tokens[$token] = $link;
                }
            }
            if (!empty($tokens)) {
                $part = strtr($part, $tokens);
            }
            $out .= $part;
        }

        return $out;
    }
}
