<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Domain wrapper around a WordPress user for family-tree data.
 */
class Graham_FamilyTreeUser {

    /** Prefixed user-meta key, set by the user feature via configure(). */
    private static $meta_key = '';

    /** @var WP_User Underlying WordPress user. */
    private $user;

    /** @var array Merged family-tree profile data. */
    private $profile;

    /**
     * Configure the user-meta key (must be the kit-prefixed profile key).
     *
     * @param string $meta_key Prefixed meta key from the user feature.
     */
    public static function configure($meta_key) {
        self::$meta_key = (string) $meta_key;
    }

    /**
     * Prefixed meta key for the profile array.
     *
     * @return string
     */
    public static function get_meta_key() {
        return self::$meta_key;
    }

    /**
     * Build from an existing WP_User and optional profile override.
     *
     * @param WP_User    $user    WordPress user.
     * @param array|null $profile Profile array or null to load from meta.
     */
    public function __construct(WP_User $user, $profile = null) {
        $this->user = $user;
        $this->profile = is_array($profile)
            ? self::merge_defaults($profile)
            : self::load_profile_for_user((int) $user->ID);
    }

    /**
     * Default empty profile shape.
     *
     * @return array
     */
    public static function defaults() {
        return array(
            'personal' => array(
                'birth_date'  => '',
                'death_date'  => '',
                'birth_place' => '',
                'sex'         => '', // M, F, or empty (unset)
                'photo_id'    => 0,  // Media library attachment for tree avatar
            ),
            'relationships' => array(
                'parent_ids'   => array(),
                'spouse_ids'   => array(),
                'spouse_dates' => array(), // spouse_id => Y-m-d when the partnership began
                'child_ids'    => array(),
            ),
            'permissions' => array(
                'visibility'       => 'members',
                'show_on_tree'     => true,
                'show_on_timeline' => true,
            ),
            // all: every person. immediate: parents, siblings, children. none: own birthday and anniversary only.
            'notifications' => array(
                'birthdays'     => 'immediate',
                'anniversaries' => 'immediate',
                'remembrances'  => 'immediate',
            ),
        );
    }

    /**
     * Merge stored data onto defaults.
     *
     * @param array $stored Raw stored profile.
     * @return array
     */
    public static function merge_defaults(array $stored) {
        $defaults = self::defaults();

        // Drop unknown email preference values back to the default.
        $stored_notes = isset($stored['notifications']) && is_array($stored['notifications']) ? $stored['notifications'] : array();
        $notifications = array();
        foreach ($defaults['notifications'] as $kind => $default) {
            $value = isset($stored_notes[$kind]) ? (string) $stored_notes[$kind] : (string) $default;
            if (!in_array($value, array('all', 'immediate', 'none'), true)) {
                $value = (string) $default;
            }
            $notifications[$kind] = $value;
        }

        return array(
            'personal' => array_merge(
                $defaults['personal'],
                isset($stored['personal']) && is_array($stored['personal']) ? $stored['personal'] : array()
            ),
            'relationships' => array(
                'parent_ids' => self::normalize_id_list(
                    isset($stored['relationships']['parent_ids']) ? $stored['relationships']['parent_ids'] : array()
                ),
                'spouse_ids' => self::normalize_id_list(
                    isset($stored['relationships']['spouse_ids']) ? $stored['relationships']['spouse_ids'] : array()
                ),
                'spouse_dates' => self::normalize_spouse_dates(
                    isset($stored['relationships']['spouse_dates']) ? $stored['relationships']['spouse_dates'] : array(),
                    self::normalize_id_list(
                        isset($stored['relationships']['spouse_ids']) ? $stored['relationships']['spouse_ids'] : array()
                    )
                ),
                'child_ids' => self::normalize_id_list(
                    isset($stored['relationships']['child_ids']) ? $stored['relationships']['child_ids'] : array()
                ),
            ),
            'permissions' => array_merge(
                $defaults['permissions'],
                isset($stored['permissions']) && is_array($stored['permissions']) ? $stored['permissions'] : array()
            ),
            'notifications' => $notifications,
        );
    }

    /**
     * Load and merge profile meta for a user ID.
     *
     * @param int $user_id User ID.
     * @return array
     */
    public static function load_profile_for_user($user_id) {
        $meta_key = self::get_meta_key();
        $stored = $meta_key !== ''
            ? get_user_meta((int) $user_id, $meta_key, true)
            : array();
        if (!is_array($stored)) {
            $stored = array();
        }
        return self::merge_defaults($stored);
    }

    /**
     * Factory from a user ID.
     *
     * @param int $user_id User ID.
     * @return self|null
     */
    public static function from_user_id($user_id) {
        $user = get_userdata((int) $user_id);
        if (!$user instanceof WP_User) {
            return null;
        }
        return new self($user);
    }

    /**
     * Normalize a list of user IDs to unique positive integers.
     *
     * @param mixed $ids Raw ID list.
     * @return int[]
     */
    public static function normalize_id_list($ids) {
        if (!is_array($ids)) {
            return array();
        }
        $clean = array();
        foreach ($ids as $id) {
            $id = absint($id);
            if ($id > 0) {
                $clean[] = $id;
            }
        }
        return array_values(array_unique($clean));
    }

    /**
     * Normalize spouse_id => Y-m-d map; drop unknown spouses and invalid dates.
     *
     * @param mixed $dates      Raw map.
     * @param int[] $spouse_ids Allowed spouse IDs (empty = keep any valid pair).
     * @return array<int,string>
     */
    public static function normalize_spouse_dates($dates, array $spouse_ids = array()) {
        if (!is_array($dates)) {
            return array();
        }

        $allowed = array();
        foreach ($spouse_ids as $id) {
            $allowed[(int) $id] = true;
        }

        $clean = array();
        foreach ($dates as $spouse_id => $date) {
            $spouse_id = absint($spouse_id);
            if ($spouse_id < 1) {
                continue;
            }
            if (!empty($allowed) && !isset($allowed[$spouse_id])) {
                continue;
            }

            $date = is_string($date) ? trim($date) : '';
            if ($date === '') {
                continue;
            }
            $dt = DateTime::createFromFormat('Y-m-d', $date);
            if (!$dt || $dt->format('Y-m-d') !== $date) {
                continue;
            }
            $clean[$spouse_id] = $date;
        }

        return $clean;
    }

    /**
     * Underlying WordPress user.
     *
     * @return WP_User
     */
    public function get_wp_user() {
        return $this->user;
    }

    /**
     * WordPress user ID.
     *
     * @return int
     */
    public function get_id() {
        return (int) $this->user->ID;
    }

    /**
     * Display name from WordPress.
     *
     * @return string
     */
    public function get_display_name() {
        return $this->user->display_name;
    }

    /**
     * Full merged profile array.
     *
     * @return array
     */
    public function get_profile() {
        return $this->profile;
    }

    /**
     * Birth date string (Y-m-d or empty).
     *
     * @return string
     */
    public function get_birth_date() {
        return (string) $this->profile['personal']['birth_date'];
    }

    /**
     * Death date string (Y-m-d or empty).
     *
     * @return string
     */
    public function get_death_date() {
        return (string) $this->profile['personal']['death_date'];
    }

    /**
     * Birth place string.
     *
     * @return string
     */
    public function get_birth_place() {
        return (string) $this->profile['personal']['birth_place'];
    }

    /**
     * Sex for chart layout/colors: M, F, or empty.
     *
     * @return string
     */
    public function get_sex() {
        $sex = (string) $this->profile['personal']['sex'];
        if ($sex === 'M' || $sex === 'F') {
            return $sex;
        }
        // Legacy key from earlier builds.
        $legacy = isset($this->profile['personal']['gender'])
            ? (string) $this->profile['personal']['gender']
            : '';
        if ($legacy === 'M' || $legacy === 'F') {
            return $legacy;
        }
        return '';
    }

    /**
     * Local profile photo attachment ID (0 if none).
     *
     * @return int
     */
    public function get_photo_id() {
        return absint($this->profile['personal']['photo_id']);
    }

    /**
     * Best available avatar URL: local photo, then Gravatar/WP avatar.
     *
     * @param int $size Pixel size hint.
     * @return string
     */
    public function get_photo_url($size = 128) {
        $photo_id = $this->get_photo_id();
        if ($photo_id > 0) {
            $url = wp_get_attachment_image_url($photo_id, array($size, $size));
            if (is_string($url) && $url !== '') {
                return $url;
            }
        }

        $avatar = get_avatar_url($this->get_id(), array('size' => $size));
        return is_string($avatar) ? $avatar : '';
    }

    /**
     * Visibility setting.
     *
     * @return string
     */
    public function get_visibility() {
        return (string) $this->profile['permissions']['visibility'];
    }

    /**
     * Email preference for birthdays, anniversaries, or remembrances.
     *
     * @param string $kind birthdays|anniversaries|remembrances.
     * @return string all|immediate|none
     */
    public function get_email_preference($kind) {
        $prefs = isset($this->profile['notifications']) && is_array($this->profile['notifications'])
            ? $this->profile['notifications']
            : array();
        $value = isset($prefs[$kind]) ? (string) $prefs[$kind] : 'immediate';
        if (!in_array($value, array('all', 'immediate', 'none'), true)) {
            return 'immediate';
        }
        return $value;
    }

    /**
     * Whether another person is a parent, sibling, or child of this person.
     *
     * Siblings are anyone who shares a parent. Spouses are not immediate family.
     *
     * @param Graham_FamilyTreeUser $other Other person.
     * @return bool
     */
    public function is_immediate_family(Graham_FamilyTreeUser $other) {
        $other_id = $other->get_id();
        $my_id = $this->get_id();
        if ($other_id < 1 || $other_id === $my_id) {
            return false;
        }

        // Parent or child, checked in both directions in case only one profile was saved.
        if (in_array($other_id, $this->get_parent_ids(), true) || in_array($other_id, $this->get_child_ids(), true)) {
            return true;
        }
        if (in_array($my_id, $other->get_parent_ids(), true) || in_array($my_id, $other->get_child_ids(), true)) {
            return true;
        }

        // A shared parent makes the other person a sibling.
        foreach ($other->get_parent_ids() as $parent_id) {
            if (in_array($parent_id, $this->get_parent_ids(), true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether this person should appear on the family tree.
     *
     * @return bool
     */
    public function show_on_tree() {
        return !empty($this->profile['permissions']['show_on_tree']);
    }

    /**
     * Whether this person should appear on timelines.
     *
     * @return bool
     */
    public function show_on_timeline() {
        return !empty($this->profile['permissions']['show_on_timeline']);
    }

    /**
     * Whether the current viewer may see this profile.
     *
     * @return bool
     */
    public function can_current_user_view() {
        $visibility = $this->get_visibility();

        if ($visibility === 'public') {
            return true;
        }

        if (!is_user_logged_in()) {
            return false;
        }

        $current_id = get_current_user_id();
        if ($current_id === $this->get_id() || current_user_can('edit_users')) {
            return true;
        }

        return $visibility === 'members';
    }

    /**
     * Stored parent user IDs.
     *
     * @return int[]
     */
    public function get_parent_ids() {
        return $this->profile['relationships']['parent_ids'];
    }

    /**
     * Stored child user IDs.
     *
     * @return int[]
     */
    public function get_child_ids() {
        return $this->profile['relationships']['child_ids'];
    }

    /**
     * Stored spouse user IDs.
     *
     * @return int[]
     */
    public function get_spouse_ids() {
        return $this->profile['relationships']['spouse_ids'];
    }

    /**
     * Marriage / partnership start dates keyed by spouse user ID.
     *
     * @return array<int,string>
     */
    public function get_spouse_dates() {
        return isset($this->profile['relationships']['spouse_dates'])
            && is_array($this->profile['relationships']['spouse_dates'])
            ? $this->profile['relationships']['spouse_dates']
            : array();
    }

    /**
     * Date this person became spouse with a given user (Y-m-d or empty).
     *
     * @param int $spouse_id Related user ID.
     * @return string
     */
    public function get_spouse_date($spouse_id) {
        $spouse_id = (int) $spouse_id;
        $dates = $this->get_spouse_dates();
        return isset($dates[$spouse_id]) ? (string) $dates[$spouse_id] : '';
    }

    /**
     * Parent family-tree users.
     *
     * @return Graham_FamilyTreeUser[]
     */
    public function get_parents() {
        return $this->users_from_ids($this->get_parent_ids());
    }

    /**
     * Child family-tree users.
     *
     * @return Graham_FamilyTreeUser[]
     */
    public function get_children() {
        return $this->users_from_ids($this->get_child_ids());
    }

    /**
     * Spouse family-tree users.
     *
     * @return Graham_FamilyTreeUser[]
     */
    public function get_spouses() {
        return $this->users_from_ids($this->get_spouse_ids());
    }

    /**
     * Resolve ID lists into wrapper instances, skipping missing users.
     *
     * @param int[] $ids User IDs.
     * @return Graham_FamilyTreeUser[]
     */
    private function users_from_ids(array $ids) {
        $users = array();
        foreach ($ids as $id) {
            $person = self::from_user_id($id);
            if ($person instanceof self) {
                $users[] = $person;
            }
        }
        return $users;
    }
}
