<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

use jtgraham38\jgwordpresskit\PluginFeature;

/**
 * Writing rules that apply to every post.
 *
 * The first rule: one image for every 200 words, plus one. Once that
 * limit is reached, another image cannot be added.
 */
class FamilyTree_WritingFeature extends PluginFeature {

    /**
     * Register filters for this feature.
     */
    public function add_filters() {
        // Block editor saves, and every other post insert.
        add_filter('rest_pre_insert_post', array($this, 'reject_excess_images'), 10, 2);
        add_filter('wp_insert_post_data', array($this, 'limit_post_images'), 10, 2);
    }

    /**
     * Register editor warnings and the classic-editor notice.
     */
    public function add_actions() {
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_editor_assets'));
        add_action('admin_notices', array($this, 'render_limit_notice'));
    }

    /**
     * Load the block-editor guard on post editing screens.
     */
    public function enqueue_editor_assets() {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->post_type !== 'post') {
            return;
        }

        $version = $this->config('version');
        if (!$version) {
            $version = '1.0.0';
        }

        wp_enqueue_script(
            $this->prefixed('image_limit'),
            $this->get_base_url() . 'features/writing/assets/js/image-limit.js',
            array('wp-data', 'wp-notices'),
            $version,
            true
        );

        // Same allowance the server uses: floor(words / 200) + 1.
        wp_localize_script(
            $this->prefixed('image_limit'),
            'graTreeImageLimit',
            array(
                'wordsPerImage' => 200,
                'extraImages'   => 1,
                'message'       => __('This post can have %1$d images for %2$d words. Add more words before adding another image.', 'graham-family-tree'),
            )
        );
    }

    /**
     * Reject a block-editor save that adds images past the word-count limit.
     *
     * Posts already over the limit can still be edited, as long as the image count does not grow.
     *
     * @param stdClass        $prepared_post Post being saved.
     * @param WP_REST_Request $request       REST request.
     * @return stdClass|WP_Error
     */
    public function reject_excess_images($prepared_post, $request) {
        unset($request);
        if (!isset($prepared_post->post_content) || !is_string($prepared_post->post_content)) {
            return $prepared_post;
        }

        $old_content = '';
        if (!empty($prepared_post->ID)) {
            $existing = get_post((int) $prepared_post->ID);
            if ($existing instanceof WP_Post) {
                $old_content = $existing->post_content;
            }
        }

        if (!$this->adds_images_over_limit($prepared_post->post_content, $old_content)) {
            return $prepared_post;
        }

        return new WP_Error(
            $this->prefixed('image_limit'),
            $this->limit_message($prepared_post->post_content),
            array('status' => 400)
        );
    }

    /**
     * Keep classic-editor and other direct saves from storing extra images.
     *
     * @param array $data    Sanitized post data.
     * @param array $postarr Raw post data.
     * @return array
     */
    public function limit_post_images($data, $postarr) {
        if (!isset($data['post_type']) || $data['post_type'] !== 'post') {
            return $data;
        }
        // Revisions copy the parent content. The block editor is rejected in the REST filter.
        if ((isset($data['post_status']) && $data['post_status'] === 'inherit') || (defined('REST_REQUEST') && REST_REQUEST)) {
            return $data;
        }

        $old_content = '';
        if (!empty($postarr['ID'])) {
            $existing = get_post((int) $postarr['ID']);
            if ($existing instanceof WP_Post) {
                $old_content = $existing->post_content;
            }
        }

        if (!$this->adds_images_over_limit($data['post_content'], $old_content)) {
            return $data;
        }

        set_transient(
            $this->prefixed('image_limit_notice_') . get_current_user_id(),
            $this->limit_message($data['post_content']),
            MINUTE_IN_SECONDS
        );

        // Drop only the newest images. A post already over the limit keeps the images it had.
        $target = max($this->max_images($data['post_content']), $this->count_images($old_content));
        $guard = 0;
        while ($this->count_images($data['post_content']) > $target && $guard < 50) {
            $stripped = $this->remove_last_image($data['post_content']);
            if ($stripped === $data['post_content']) {
                break;
            }
            $data['post_content'] = $stripped;
            $guard++;
        }

        return $data;
    }

    /**
     * Show the classic-editor notice after extra images were removed.
     */
    public function render_limit_notice() {
        $message = get_transient($this->prefixed('image_limit_notice_') . get_current_user_id());
        if (!is_string($message) || $message === '') {
            return;
        }
        delete_transient($this->prefixed('image_limit_notice_') . get_current_user_id());
        echo '<div class="notice notice-error"><p>' . esc_html($message) . '</p></div>';
    }

    /**
     * Whether the new content adds images beyond one per 200 words, plus one.
     *
     * @param string $new_content Content being saved.
     * @param string $old_content Content already stored.
     * @return bool
     */
    private function adds_images_over_limit($new_content, $old_content) {
        $new_images = $this->count_images($new_content);
        $max = $this->max_images($new_content);
        if ($new_images <= $max) {
            return false;
        }
        return $new_images > $this->count_images($old_content);
    }

    /**
     * Image allowance for a piece of content.
     *
     * @param string $content Post content.
     * @return int
     */
    private function max_images($content) {
        return intdiv($this->count_words($content), 200) + 1;
    }

    /**
     * Count words in post text, ignoring block comments and markup.
     *
     * @param string $content Post content.
     * @return int
     */
    private function count_words($content) {
        $text = preg_replace('/<!--.*?-->/s', ' ', (string) $content);
        $text = wp_strip_all_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            return 0;
        }
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        return is_array($words) ? count($words) : 0;
    }

    /**
     * Count content images, including cover backgrounds that have no img tag.
     *
     * @param string $content Post content.
     * @return int
     */
    private function count_images($content) {
        $content = (string) $content;
        $images = preg_match_all('/<img\b/i', $content);
        if (!is_int($images)) {
            $images = 0;
        }

        // Cover blocks store the picture in the block comment, not an img tag.
        $covers = 0;
        if (preg_match_all('/<!--\s+wp:cover\b(.*?)-->/s', $content, $matches)) {
            foreach ($matches[1] as $attrs) {
                if (preg_match('/"url"\s*:/', $attrs) || preg_match('/"id"\s*:/', $attrs)) {
                    $covers++;
                }
            }
        }

        return $images + $covers;
    }

    /**
     * Human-readable statement of the current image allowance.
     *
     * @param string $content Post content being saved.
     * @return string
     */
    private function limit_message($content) {
        return sprintf(
            /* translators: 1: maximum images, 2: word count */
            __('This post can have %1$d images for %2$d words. Add more words before adding another image.', 'graham-family-tree'),
            $this->max_images($content),
            $this->count_words($content)
        );
    }

    /**
     * Remove the last content image so a save can fall back inside the limit.
     *
     * @param string $content Post content.
     * @return string
     */
    private function remove_last_image($content) {
        $content = (string) $content;
        $img_at = strripos($content, '<img');
        $cover_at = false;
        if (preg_match_all('/<!--\s+wp:cover\b.*?-->/s', $content, $covers, PREG_OFFSET_CAPTURE) && !empty($covers[0])) {
            $last = $covers[0][count($covers[0]) - 1];
            $cover_at = $last[1];
        }

        // Remove whichever image markup appears later in the post.
        if ($cover_at !== false && ($img_at === false || $cover_at > $img_at)) {
            return substr($content, 0, $cover_at) . substr($content, $cover_at + strlen($covers[0][count($covers[0]) - 1][0]));
        }
        if ($img_at === false) {
            return $content;
        }
        $end = stripos($content, '>', $img_at);
        if ($end === false) {
            return $content;
        }
        return substr($content, 0, $img_at) . substr($content, $end + 1);
    }
}
