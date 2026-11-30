<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/Graham_FamilyTreeUser.php';

use jtgraham38\jgwordpresskit\PluginFeature;

/**
 * Stores and manages family-tree profile data on WordPress users.
 */
class FamilyTree_UserFeature extends PluginFeature {

    /**
     * Register filters for this feature.
     */
    public function add_filters() {
        // No filters yet.
    }

    /**
     * Hook profile UI and save handlers; configure domain meta key from kit prefix.
     */
    public function add_actions() {
        // Profile meta key must match $this->prefixed('profile').
        Graham_FamilyTreeUser::configure($this->prefixed('profile'));

        add_action('show_user_profile', array($this, 'render_profile_section'));
        add_action('edit_user_profile', array($this, 'render_profile_section'));
        add_action('personal_options_update', array($this, 'save_profile_section'));
        add_action('edit_user_profile_update', array($this, 'save_profile_section'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_profile_assets'));
    }

    /**
     * Load media modal scripts on user profile screens.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_profile_assets($hook) {
        if ($hook !== 'profile.php' && $hook !== 'user-edit.php') {
            return;
        }

        wp_enqueue_media();

        $version = $this->config('version');
        if (!$version) {
            $version = '1.0.0';
        }

        wp_enqueue_script(
            $this->prefixed('profile-photo'),
            $this->get_base_url() . 'features/user/assets/js/profile-photo.js',
            array('jquery'),
            $version,
            true
        );
    }

    /**
     * Meta key for the profile array (kit-prefixed).
     *
     * @return string
     */
    public function get_meta_key() {
        return $this->prefixed('profile');
    }

    /**
     * Get a merged profile for a user.
     *
     * @param int $user_id User ID.
     * @return array
     */
    public function get_profile($user_id) {
        $profile = Graham_FamilyTreeUser::load_profile_for_user((int) $user_id);

        // Apply settings default visibility when the stored profile is still the empty default.
        $settings = $this->get_feature('settings');
        if ($settings && method_exists($settings, 'get_default_visibility')) {
            $stored = get_user_meta((int) $user_id, $this->get_meta_key(), true);
            if (!is_array($stored) || empty($stored)) {
                $profile['permissions']['visibility'] = $settings->get_default_visibility();
            }
        }

        return $profile;
    }

    /**
     * Factory for the domain wrapper.
     *
     * @param int $user_id User ID.
     * @return Graham_FamilyTreeUser|null
     */
    public function get_family_user($user_id) {
        return Graham_FamilyTreeUser::from_user_id((int) $user_id);
    }

    /**
     * Whether the current user may edit this user's family-tree profile.
     *
     * @param int $user_id Target user ID.
     * @return bool
     */
    public function current_user_can_edit($user_id) {
        $user_id = (int) $user_id;
        if ($user_id < 1 || !is_user_logged_in()) {
            return false;
        }

        // Every logged-in user may edit their own family-tree profile.
        if ((int) get_current_user_id() === $user_id) {
            return true;
        }

        return current_user_can('edit_user', $user_id);
    }

    /**
     * Whether the current user may edit relationship fields for this user.
     *
     * @param int $user_id Target user ID.
     * @return bool
     */
    public function current_user_can_edit_relationships($user_id) {
        if (!$this->current_user_can_edit($user_id)) {
            return false;
        }

        if (current_user_can('edit_users')) {
            return true;
        }

        $settings = $this->get_feature('settings');
        if ($settings && method_exists($settings, 'allow_self_edit_relationships')) {
            return $settings->allow_self_edit_relationships();
        }

        return true;
    }

    /**
     * Sanitize and save a profile, keeping parent/child and spouse links in sync.
     *
     * @param int   $user_id Target user ID.
     * @param array $data    Incoming profile-shaped data (partial OK).
     * @return true|WP_Error
     */
    public function update_profile($user_id, array $data) {
        $user_id = (int) $user_id;

        if (!$this->current_user_can_edit($user_id)) {
            return new WP_Error(
                $this->prefixed('forbidden'),
                __('You are not allowed to edit this family tree profile.', 'graham-family-tree')
            );
        }

        $user = get_userdata($user_id);
        if (!$user instanceof WP_User) {
            return new WP_Error(
                $this->prefixed('invalid_user'),
                __('User not found.', 'graham-family-tree')
            );
        }

        $old = $this->get_profile($user_id);
        $new = $this->sanitize_profile_data($data, $old, $user_id);

        // Preserve relationships if the editor cannot change them.
        if (!$this->current_user_can_edit_relationships($user_id)) {
            $new['relationships'] = $old['relationships'];
        }

        // Cap parents using plugin config.
        $max_parents = (int) $this->config('max_parents');
        if ($max_parents < 1) {
            $max_parents = 2;
        }
        $new['relationships']['parent_ids'] = array_slice(
            $new['relationships']['parent_ids'],
            0,
            $max_parents
        );

        $this->write_profile_raw($user_id, $new);
        $this->sync_relationship_inverses($user_id, $old['relationships'], $new['relationships']);

        return true;
    }

    /**
     * Sanitize incoming profile fields against the known schema.
     *
     * @param array $data    Incoming data.
     * @param array $old     Existing merged profile.
     * @param int   $user_id Target user ID (to block self-links).
     * @return array
     */
    private function sanitize_profile_data(array $data, array $old, $user_id) {
        $personal_in = isset($data['personal']) && is_array($data['personal']) ? $data['personal'] : array();
        $rels_in = isset($data['relationships']) && is_array($data['relationships']) ? $data['relationships'] : array();
        $perms_in = isset($data['permissions']) && is_array($data['permissions']) ? $data['permissions'] : array();
        $notes_in = isset($data['notifications']) && is_array($data['notifications']) ? $data['notifications'] : array();

        $personal = array(
            'birth_date'  => $this->sanitize_date_field(
                isset($personal_in['birth_date']) ? $personal_in['birth_date'] : $old['personal']['birth_date']
            ),
            'death_date'  => $this->sanitize_date_field(
                isset($personal_in['death_date']) ? $personal_in['death_date'] : $old['personal']['death_date']
            ),
            'birth_place' => sanitize_text_field(
                isset($personal_in['birth_place']) ? $personal_in['birth_place'] : $old['personal']['birth_place']
            ),
            'sex' => $this->sanitize_sex_field(
                isset($personal_in['sex'])
                    ? $personal_in['sex']
                    : (isset($old['personal']['sex']) ? $old['personal']['sex'] : (isset($old['personal']['gender']) ? $old['personal']['gender'] : ''))
            ),
            'photo_id' => $this->sanitize_photo_id_field(
                isset($personal_in['photo_id'])
                    ? $personal_in['photo_id']
                    : (isset($old['personal']['photo_id']) ? $old['personal']['photo_id'] : 0)
            ),
        );

        $parent_ids = isset($rels_in['parent_ids'])
            ? $this->sanitize_related_ids($rels_in['parent_ids'], $user_id)
            : $old['relationships']['parent_ids'];
        $spouse_ids = isset($rels_in['spouse_ids'])
            ? $this->sanitize_related_ids($rels_in['spouse_ids'], $user_id)
            : $old['relationships']['spouse_ids'];
        $child_ids = isset($rels_in['child_ids'])
            ? $this->sanitize_related_ids($rels_in['child_ids'], $user_id)
            : $old['relationships']['child_ids'];

        // Partnership start dates for selected spouses only (Y-m-d).
        $spouse_dates_in = isset($rels_in['spouse_dates']) && is_array($rels_in['spouse_dates'])
            ? $rels_in['spouse_dates']
            : array();
        $old_spouse_dates = isset($old['relationships']['spouse_dates']) && is_array($old['relationships']['spouse_dates'])
            ? $old['relationships']['spouse_dates']
            : array();
        $spouse_dates = array();
        foreach ($spouse_ids as $spouse_id) {
            $spouse_id = (int) $spouse_id;
            if (array_key_exists($spouse_id, $spouse_dates_in) || array_key_exists((string) $spouse_id, $spouse_dates_in)) {
                $raw_date = array_key_exists($spouse_id, $spouse_dates_in)
                    ? $spouse_dates_in[$spouse_id]
                    : $spouse_dates_in[(string) $spouse_id];
                $date = $this->sanitize_date_field($raw_date);
            } elseif (isset($old_spouse_dates[$spouse_id])) {
                $date = $this->sanitize_date_field($old_spouse_dates[$spouse_id]);
            } else {
                $date = '';
            }
            if ($date !== '') {
                $spouse_dates[$spouse_id] = $date;
            }
        }

        $visibility = isset($perms_in['visibility'])
            ? sanitize_text_field($perms_in['visibility'])
            : $old['permissions']['visibility'];
        if (!in_array($visibility, array('public', 'members', 'private'), true)) {
            $visibility = 'members';
        }

        $show_on_tree = array_key_exists('show_on_tree', $perms_in)
            ? !empty($perms_in['show_on_tree'])
            : !empty($old['permissions']['show_on_tree']);
        $show_on_timeline = array_key_exists('show_on_timeline', $perms_in)
            ? !empty($perms_in['show_on_timeline'])
            : !empty($old['permissions']['show_on_timeline']);

        // Email reach for other people's birthdays, anniversaries, and remembrances.
        $old_notes = isset($old['notifications']) && is_array($old['notifications']) ? $old['notifications'] : array();
        $notifications = array();
        foreach (array('birthdays', 'anniversaries', 'remembrances') as $kind) {
            $value = isset($notes_in[$kind])
                ? sanitize_text_field($notes_in[$kind])
                : (isset($old_notes[$kind]) ? (string) $old_notes[$kind] : 'immediate');
            if (!in_array($value, array('all', 'immediate', 'none'), true)) {
                $value = 'immediate';
            }
            $notifications[$kind] = $value;
        }

        return array(
            'personal' => $personal,
            'relationships' => array(
                'parent_ids'   => $parent_ids,
                'spouse_ids'   => $spouse_ids,
                'spouse_dates' => $spouse_dates,
                'child_ids'    => $child_ids,
            ),
            'permissions' => array(
                'visibility'       => $visibility,
                'show_on_tree'     => $show_on_tree,
                'show_on_timeline' => $show_on_timeline,
            ),
            'notifications' => $notifications,
        );
    }

    /**
     * Sanitize a Y-m-d date or empty string.
     *
     * @param mixed $value Raw date.
     * @return string
     */
    private function sanitize_date_field($value) {
        $value = sanitize_text_field((string) $value);
        if ($value === '') {
            return '';
        }
        $dt = DateTime::createFromFormat('Y-m-d', $value);
        if (!$dt || $dt->format('Y-m-d') !== $value) {
            return '';
        }
        return $value;
    }

    /**
     * Sanitize sex to M, F, or empty.
     *
     * @param mixed $value Raw sex value.
     * @return string
     */
    private function sanitize_sex_field($value) {
        $value = strtoupper(sanitize_text_field((string) $value));
        if ($value === 'M' || $value === 'F') {
            return $value;
        }
        return '';
    }

    /**
     * Sanitize photo to a valid image attachment ID, or 0.
     *
     * @param mixed $value Raw attachment ID.
     * @return int
     */
    private function sanitize_photo_id_field($value) {
        $id = absint($value);
        if ($id < 1) {
            return 0;
        }
        if (wp_attachment_is_image($id)) {
            return $id;
        }
        return 0;
    }

    /**
     * Sanitize related user IDs: existing users only, no self.
     *
     * @param mixed $ids     Raw IDs.
     * @param int   $user_id Self user ID to exclude.
     * @return int[]
     */
    private function sanitize_related_ids($ids, $user_id) {
        $ids = Graham_FamilyTreeUser::normalize_id_list($ids);
        $clean = array();
        foreach ($ids as $id) {
            if ((int) $id === (int) $user_id) {
                continue;
            }
            if (!get_userdata($id)) {
                continue;
            }
            $clean[] = (int) $id;
        }
        return array_values(array_unique($clean));
    }

    /**
     * Write profile meta without inverse sync.
     *
     * @param int   $user_id User ID.
     * @param array $profile Profile array.
     */
    private function write_profile_raw($user_id, array $profile) {
        update_user_meta((int) $user_id, $this->get_meta_key(), $profile);
    }

    /**
     * Keep parent/child and spouse links consistent across related users.
     *
     * @param int   $user_id Target user ID.
     * @param array $old_rel Old relationships.
     * @param array $new_rel New relationships.
     */
    private function sync_relationship_inverses($user_id, array $old_rel, array $new_rel) {
        $user_id = (int) $user_id;

        $old_parents = $old_rel['parent_ids'];
        $new_parents = $new_rel['parent_ids'];
        $old_children = $old_rel['child_ids'];
        $new_children = $new_rel['child_ids'];
        $old_spouses = $old_rel['spouse_ids'];
        $new_spouses = $new_rel['spouse_ids'];

        // Parents added/removed: update those parents' child_ids.
        foreach (array_diff($new_parents, $old_parents) as $parent_id) {
            $this->add_id_to_relationship_list($parent_id, 'child_ids', $user_id);
        }
        foreach (array_diff($old_parents, $new_parents) as $parent_id) {
            $this->remove_id_from_relationship_list($parent_id, 'child_ids', $user_id);
        }

        // Children added/removed: update those children's parent_ids.
        $max_parents = (int) $this->config('max_parents');
        if ($max_parents < 1) {
            $max_parents = 2;
        }
        foreach (array_diff($new_children, $old_children) as $child_id) {
            $this->add_id_to_relationship_list($child_id, 'parent_ids', $user_id, $max_parents);
        }
        foreach (array_diff($old_children, $new_children) as $child_id) {
            $this->remove_id_from_relationship_list($child_id, 'parent_ids', $user_id);
        }

        // Spouses added/removed: mirror on the other user's spouse_ids.
        foreach (array_diff($new_spouses, $old_spouses) as $spouse_id) {
            $this->add_id_to_relationship_list($spouse_id, 'spouse_ids', $user_id);
        }
        foreach (array_diff($old_spouses, $new_spouses) as $spouse_id) {
            $this->remove_id_from_relationship_list($spouse_id, 'spouse_ids', $user_id);
            $this->set_mirrored_spouse_date((int) $spouse_id, $user_id, '');
        }

        // Keep marriage / partnership dates mirrored on both profiles.
        $new_dates = isset($new_rel['spouse_dates']) && is_array($new_rel['spouse_dates'])
            ? $new_rel['spouse_dates']
            : array();
        foreach ($new_spouses as $spouse_id) {
            $spouse_id = (int) $spouse_id;
            $date = isset($new_dates[$spouse_id]) ? (string) $new_dates[$spouse_id] : '';
            $this->set_mirrored_spouse_date($spouse_id, $user_id, $date);
        }
    }

    /**
     * Write or clear this user's ID under another user's spouse_dates map.
     *
     * @param int    $user_id   Profile to patch.
     * @param int    $related   Spouse ID key to set/clear.
     * @param string $date      Y-m-d or empty to clear.
     */
    private function set_mirrored_spouse_date($user_id, $related, $date) {
        if (!get_userdata((int) $user_id)) {
            return;
        }

        $profile = Graham_FamilyTreeUser::load_profile_for_user((int) $user_id);
        $dates = isset($profile['relationships']['spouse_dates']) && is_array($profile['relationships']['spouse_dates'])
            ? $profile['relationships']['spouse_dates']
            : array();
        $related = (int) $related;
        $date = (string) $date;

        if ($date === '') {
            unset($dates[$related]);
        } else {
            $dates[$related] = $date;
        }

        // Only keep dates for spouses that are still linked.
        $profile['relationships']['spouse_dates'] = Graham_FamilyTreeUser::normalize_spouse_dates(
            $dates,
            $profile['relationships']['spouse_ids']
        );
        $this->write_profile_raw($user_id, $profile);
    }

    /**
     * Add a related ID to another user's relationship list and save.
     *
     * @param int      $user_id   User to patch.
     * @param string   $list_key  parent_ids|child_ids|spouse_ids.
     * @param int      $related   ID to add.
     * @param int|null $max_count Optional max list length.
     */
    private function add_id_to_relationship_list($user_id, $list_key, $related, $max_count = null) {
        if (!get_userdata((int) $user_id)) {
            return;
        }
        $profile = Graham_FamilyTreeUser::load_profile_for_user((int) $user_id);
        $list = $profile['relationships'][$list_key];
        if (!in_array((int) $related, $list, true)) {
            $list[] = (int) $related;
        }
        $list = array_values(array_unique($list));
        if ($max_count !== null && count($list) > (int) $max_count) {
            // Keep the newly related ID when trimming over the max.
            $list = array_values(array_diff($list, array((int) $related)));
            $list[] = (int) $related;
            $list = array_slice($list, -(int) $max_count);
        }
        $profile['relationships'][$list_key] = $list;
        $this->write_profile_raw($user_id, $profile);
    }

    /**
     * Remove a related ID from another user's relationship list and save.
     *
     * @param int    $user_id  User to patch.
     * @param string $list_key parent_ids|child_ids|spouse_ids.
     * @param int    $related  ID to remove.
     */
    private function remove_id_from_relationship_list($user_id, $list_key, $related) {
        if (!get_userdata((int) $user_id)) {
            return;
        }
        $profile = Graham_FamilyTreeUser::load_profile_for_user((int) $user_id);
        $profile['relationships'][$list_key] = array_values(
            array_filter(
                $profile['relationships'][$list_key],
                function ($id) use ($related) {
                    return (int) $id !== (int) $related;
                }
            )
        );
        $this->write_profile_raw($user_id, $profile);
    }

    /**
     * Render the Family Tree section on user profile screens.
     *
     * @param WP_User $user User being edited.
     */
    public function render_profile_section($user) {
        if (!$user instanceof WP_User || !$this->current_user_can_edit($user->ID)) {
            return;
        }

        $profile = $this->get_profile($user->ID);
        $can_edit_relationships = $this->current_user_can_edit_relationships($user->ID);
        $all_users = get_users(array(
            'orderby' => 'display_name',
            'order'   => 'ASC',
            'fields'  => array('ID', 'display_name'),
        ));

        // Kit-prefixed form field and nonce names for the profile section.
        $field_prefix = $this->prefixed('profile');
        $nonce_action = $this->prefixed('save_profile_') . (int) $user->ID;
        $nonce_name = $this->prefixed('profile_nonce');

        require $this->get_base_dir() . 'features/user/elements/profile_section.php';
    }

    /**
     * Persist family-tree fields from the profile form.
     *
     * @param int $user_id User being saved.
     */
    public function save_profile_section($user_id) {
        $user_id = (int) $user_id;

        if (!$this->current_user_can_edit($user_id)) {
            return;
        }

        // Verify nonce from the profile section.
        $nonce_name = $this->prefixed('profile_nonce');
        $nonce_action = $this->prefixed('save_profile_') . $user_id;
        $nonce = isset($_POST[$nonce_name])
            ? sanitize_text_field(wp_unslash($_POST[$nonce_name]))
            : '';
        if (!wp_verify_nonce($nonce, $nonce_action)) {
            return;
        }

        $field_prefix = $this->prefixed('profile');
        $raw = isset($_POST[$field_prefix]) && is_array($_POST[$field_prefix])
            ? wp_unslash($_POST[$field_prefix])
            : array();

        // Empty multi-selects omit keys; treat missing relationship lists as cleared.
        if ($this->current_user_can_edit_relationships($user_id)) {
            if (!isset($raw['relationships']) || !is_array($raw['relationships'])) {
                $raw['relationships'] = array();
            }
            foreach (array('parent_ids', 'spouse_ids', 'child_ids') as $rel_key) {
                if (!isset($raw['relationships'][$rel_key])) {
                    $raw['relationships'][$rel_key] = array();
                }
            }
        }

        // Normalize checkbox permissions that are absent when unchecked.
        if (!isset($raw['permissions']) || !is_array($raw['permissions'])) {
            $raw['permissions'] = array();
        }
        $raw['permissions']['show_on_tree'] = !empty($raw['permissions']['show_on_tree']);
        $raw['permissions']['show_on_timeline'] = !empty($raw['permissions']['show_on_timeline']);

        $this->update_profile($user_id, $raw);
    }

    /**
     * Delete all family-tree profile meta on uninstall.
     */
    public function uninstall() {
        // Ensure meta key matches the kit prefix during uninstall bootstrap.
        Graham_FamilyTreeUser::configure($this->prefixed('profile'));

        $user_ids = get_users(array(
            'fields' => 'ID',
            'number' => -1,
        ));
        foreach ($user_ids as $user_id) {
            delete_user_meta((int) $user_id, $this->get_meta_key());
        }
    }
}
