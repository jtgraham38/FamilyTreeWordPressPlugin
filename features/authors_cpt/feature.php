<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

require_once dirname(__DIR__) . '/user/Graham_FamilyTreeUser.php';

use jtgraham38\jgwordpresskit\PluginFeature;

/**
 * One post per WordPress user so family members can be shown in a Query Loop.
 *
 * The loop block queries posts, not users. Each mirror post uses the person's
 * name, photo, and visibility, and its permalink is their author archive.
 */
class FamilyTree_AuthorsCptFeature extends PluginFeature {

    /**
     * Register filters for this feature.
     */
    public function add_filters() {
        // Query Loop title links should open the person's author archive.
        add_filter('post_type_link', array($this, 'link_to_author_archive'), 10, 2);
    }

    /**
     * Register the post type and keep mirror posts in step with users.
     */
    public function add_actions() {
        add_action('init', array($this, 'register_post_type'));
        add_action('init', array($this, 'sync_missing_authors'), 20);
        add_action('user_register', array($this, 'sync_author_post'));
        add_action('profile_update', array($this, 'sync_author_post'));
        add_action('deleted_user', array($this, 'delete_author_post'));
        add_action('updated_user_meta', array($this, 'sync_author_on_profile_meta'), 10, 4);
        add_action('pre_get_posts', array($this, 'hide_hidden_authors'));
        add_action('template_redirect', array($this, 'redirect_single_to_author_archive'));
    }

    /**
     * Register the author post type for the Query Loop and REST API.
     */
    public function register_post_type() {
        register_post_type(
            $this->prefixed('author'),
            array(
                'labels' => array(
                    'name'          => __('Authors', 'graham-family-tree'),
                    'singular_name' => __('Author', 'graham-family-tree'),
                    'not_found'     => __('No authors found.', 'graham-family-tree'),
                ),
                // Viewable and available in the block editor, without its own admin screens.
                'public'              => true,
                'publicly_queryable'  => true,
                'show_ui'             => false,
                'show_in_nav_menus'   => false,
                'show_in_rest'        => true,
                'exclude_from_search' => true,
                'has_archive'         => false,
                'rewrite'             => array(
                    'slug' => 'family-author',
                ),
                'supports'            => array('title', 'thumbnail', 'excerpt'),
                'capability_type'     => 'post',
                'map_meta_cap'        => true,
            )
        );
    }

    /**
     * Create mirror posts for users that do not have one yet.
     *
     * Runs once, then user create/update/delete hooks keep the posts current.
     */
    public function sync_missing_authors() {
        if (get_option($this->prefixed('authors_synced'))) {
            return;
        }

        $user_ids = get_users(array(
            'fields' => 'ID',
            'number' => -1,
        ));
        foreach ($user_ids as $user_id) {
            $this->sync_author_post((int) $user_id);
        }

        update_option($this->prefixed('authors_synced'), 1, false);
        flush_rewrite_rules(false);
    }

    /**
     * Create or update the mirror post for one user.
     *
     * @param int $user_id User ID.
     */
    public function sync_author_post($user_id) {
        $user_id = (int) $user_id;
        $user = get_userdata($user_id);
        if (!$user instanceof WP_User) {
            return;
        }

        $person = Graham_FamilyTreeUser::from_user_id($user_id);
        $visibility = $person instanceof Graham_FamilyTreeUser ? $person->get_visibility() : 'members';
        if (!in_array($visibility, array('public', 'members', 'private'), true)) {
            $visibility = 'members';
        }

        // Name, slug, and a short excerpt the Query Loop excerpt block can show.
        $postarr = array(
            'post_type'    => $this->prefixed('author'),
            'post_status'  => 'publish',
            'post_title'   => $user->display_name !== '' ? $user->display_name : $user->user_login,
            'post_name'    => $user->user_nicename,
            'post_author'  => $user_id,
            'post_excerpt' => $person instanceof Graham_FamilyTreeUser ? $person->get_birth_place() : '',
        );

        $post_id = $this->find_author_post_id($user_id);
        if ($post_id > 0) {
            $postarr['ID'] = $post_id;
            $updated = wp_update_post($postarr, true);
            if (is_wp_error($updated)) {
                return;
            }
        } else {
            $post_id = wp_insert_post($postarr, true);
            if (is_wp_error($post_id) || (int) $post_id < 1) {
                return;
            }
            $post_id = (int) $post_id;
        }

        // Link the post back to the user and store visibility for query filtering.
        update_post_meta($post_id, '_' . $this->prefixed('author_user_id'), $user_id);
        update_post_meta($post_id, '_' . $this->prefixed('author_visibility'), $visibility);

        // Featured image follows the family-tree profile photo.
        $photo_id = $person instanceof Graham_FamilyTreeUser ? (int) $person->get_photo_id() : 0;
        if ($photo_id > 0) {
            set_post_thumbnail($post_id, $photo_id);
        } else {
            delete_post_thumbnail($post_id);
        }
    }

    /**
     * Refresh a mirror post when that user's family-tree profile meta changes.
     *
     * @param int    $meta_id    Meta row ID.
     * @param int    $user_id    User ID.
     * @param string $meta_key   Meta key.
     * @param mixed  $meta_value New value.
     */
    public function sync_author_on_profile_meta($meta_id, $user_id, $meta_key, $meta_value) {
        unset($meta_id, $meta_value);
        if ($meta_key !== $this->prefixed('profile')) {
            return;
        }
        $this->sync_author_post((int) $user_id);
    }

    /**
     * Remove the mirror post when its user is deleted.
     *
     * @param int $user_id Deleted user ID.
     */
    public function delete_author_post($user_id) {
        $post_id = $this->find_author_post_id((int) $user_id);
        if ($post_id > 0) {
            wp_delete_post($post_id, true);
        }
    }

    /**
     * Point author-post permalinks at the WordPress author archive.
     *
     * @param string  $post_link Generated permalink.
     * @param WP_Post $post      Post object.
     * @return string
     */
    public function link_to_author_archive($post_link, $post) {
        if (!$post instanceof WP_Post || $post->post_type !== $this->prefixed('author')) {
            return $post_link;
        }

        $user_id = (int) get_post_meta($post->ID, '_' . $this->prefixed('author_user_id'), true);
        if ($user_id < 1) {
            return $post_link;
        }

        $author_url = get_author_posts_url($user_id);
        return $author_url !== '' ? $author_url : $post_link;
    }

    /**
     * Hide author posts the current visitor is not allowed to see.
     *
     * Public profiles are visible to everyone. Members-only profiles are visible
     * to logged-in users. Private profiles are visible to that person and to
     * users who can edit users.
     *
     * @param WP_Query $query Query being prepared.
     */
    public function hide_hidden_authors($query) {
        if (!$query instanceof WP_Query || $query->get($this->prefixed('include_hidden'))) {
            return;
        }

        // The admin list is unused (show_ui is off). REST powers the Query Loop editor.
        if (is_admin() && !(defined('REST_REQUEST') && REST_REQUEST)) {
            return;
        }

        $author_type = $this->prefixed('author');
        $post_type = $query->get('post_type');
        if (is_array($post_type)) {
            if (count($post_type) !== 1 || reset($post_type) !== $author_type) {
                return;
            }
        } elseif ($post_type !== $author_type) {
            return;
        }

        if (current_user_can('edit_users')) {
            return;
        }

        $visibility_key = '_' . $this->prefixed('author_visibility');
        $user_key = '_' . $this->prefixed('author_user_id');

        // Guests only see public profiles. Logged-in members also see members-only ones.
        $allowed = array(
            'relation' => 'OR',
            array(
                'key'   => $visibility_key,
                'value' => 'public',
            ),
        );
        if (is_user_logged_in()) {
            $allowed[] = array(
                'key'   => $visibility_key,
                'value' => 'members',
            );
            $allowed[] = array(
                'key'   => $user_key,
                'value' => (string) get_current_user_id(),
            );
        }

        $meta_query = $query->get('meta_query');
        if (!is_array($meta_query)) {
            $meta_query = array();
        }
        $meta_query[] = $allowed;
        $query->set('meta_query', $meta_query);
    }

    /**
     * Send a direct visit to an author post over to that person's author archive.
     */
    public function redirect_single_to_author_archive() {
        if (!is_singular($this->prefixed('author'))) {
            return;
        }

        $user_id = (int) get_post_meta(get_queried_object_id(), '_' . $this->prefixed('author_user_id'), true);
        if ($user_id < 1) {
            return;
        }

        wp_safe_redirect(get_author_posts_url($user_id));
        exit;
    }

    /**
     * Delete mirror posts and the one-time sync flag.
     */
    public function uninstall() {
        $post_ids = get_posts(array(
            'post_type'      => $this->prefixed('author'),
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ));
        foreach ($post_ids as $post_id) {
            wp_delete_post((int) $post_id, true);
        }
        delete_option($this->prefixed('authors_synced'));
    }

    /**
     * Find the mirror post for a user, ignoring visibility limits.
     *
     * @param int $user_id User ID.
     * @return int Post ID, or 0 when none exists.
     */
    private function find_author_post_id($user_id) {
        $user_id = (int) $user_id;
        if ($user_id < 1) {
            return 0;
        }

        // Include hidden mirrors so an update does not create a second post.
        $ids = get_posts(array(
            'post_type'                          => $this->prefixed('author'),
            'post_status'                        => 'any',
            'posts_per_page'                     => 1,
            'fields'                             => 'ids',
            'no_found_rows'                      => true,
            'meta_key'                           => '_' . $this->prefixed('author_user_id'),
            'meta_value'                         => (string) $user_id,
            $this->prefixed('include_hidden')    => 1,
        ));

        return isset($ids[0]) ? (int) $ids[0] : 0;
    }
}
