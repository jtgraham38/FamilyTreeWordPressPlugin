<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

use jtgraham38\jgwordpresskit\PluginFeature;

/**
 * Writing rules that apply to every post.
 *
 * Images are limited to one per 200 words, plus one. Dates in post text,
 * excerpts, and date blocks link to that date's archive.
 */
class FamilyTree_WritingFeature extends PluginFeature {

    /**
     * Compiled date pattern, built once per request.
     *
     * @var string|null
     */
    private $date_pattern = null;

    /**
     * Register filters for this feature.
     */
    public function add_filters() {
        // Block editor saves, and every other post insert.
        add_filter('rest_pre_insert_post', array($this, 'reject_excess_images'), 10, 2);
        add_filter('wp_insert_post_data', array($this, 'limit_post_images'), 10, 2);

        // Link dates after shortcodes and paragraphs have been expanded.
        add_filter('the_content', array($this, 'link_dates_in_html'), 12);
        add_filter('the_excerpt', array($this, 'link_dates_in_html'), 12);
        add_filter('comment_text', array($this, 'link_dates_in_html'), 12);
        add_filter('widget_text_content', array($this, 'link_dates_in_html'), 12);
        add_filter('render_block', array($this, 'link_date_block'), 10, 2);
    }

    /**
     * Register editor warnings, the classic-editor notice, and front-end date links.
     */
    public function add_actions() {
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_editor_assets'));
        add_action('admin_notices', array($this, 'render_limit_notice'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_date_links'));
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

    /**
     * Point a post date or comment date block at that day's archive.
     *
     * @param string $block_content Rendered block HTML.
     * @param array  $block         Block data.
     * @return string
     */
    public function link_date_block($block_content, $block) {
        $name = isset($block['blockName']) ? $block['blockName'] : '';
        if ($name !== 'core/post-date' && $name !== 'core/comment-date') {
            return $block_content;
        }
        if (!is_string($block_content) || $block_content === '') {
            return $block_content;
        }

        // The datetime attribute is the real date, even when the label says "3 days ago".
        if (!preg_match('/<time\b[^>]*\bdatetime="([^"]+)"/i', $block_content, $match)) {
            return $block_content;
        }
        $timestamp = strtotime($match[1]);
        if (!$timestamp) {
            return $block_content;
        }
        $url = esc_url(get_day_link(
            (int) wp_date('Y', $timestamp),
            (int) wp_date('n', $timestamp),
            (int) wp_date('j', $timestamp)
        ));

        // A block that is already a link should go to the archive instead of the post.
        if (preg_match('/<a\b[^>]*\bhref="/i', $block_content)) {
            return preg_replace('/(<a\b[^>]*\bhref=")[^"]*(")/i', '$1' . $url . '$2', $block_content, 1);
        }

        return preg_replace('/(<time\b[^>]*>)(.*?)(<\/time>)/is', '$1<a href="' . $url . '">$2</a>$3', $block_content, 1);
    }

    /**
     * Load the script that links theme dates and timeline years the server never sees as HTML.
     */
    public function enqueue_date_links() {
        $version = $this->config('version');
        if (!$version) {
            $version = '1.0.0';
        }

        wp_enqueue_script(
            $this->prefixed('date_links'),
            $this->get_base_url() . 'features/writing/assets/js/date-links.js',
            array(),
            $version,
            true
        );

        // Year, month, and day archive URL shapes, with __Y__ __M__ __D__ tokens.
        $patterns = $this->date_archive_patterns();
        wp_localize_script($this->prefixed('date_links'), 'graTreeDates', $patterns);
    }

    /**
     * Wrap recognizable dates in links to the matching year, month, or day archive.
     *
     * A year alone links to that year. A month and year link to that month.
     * A full date links to that day. Text already inside a link is left alone.
     *
     * @param string $html HTML or plain text.
     * @return string
     */
    public function link_dates_in_html($html) {
        if (is_admin() || !is_string($html) || $html === '') {
            return $html;
        }

        // Walk text separately from tags so markup and existing links stay intact.
        $parts = preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) {
            return $html;
        }

        $skip = 0;
        $skip_tags = array('a' => true, 'script' => true, 'style' => true, 'code' => true, 'pre' => true, 'textarea' => true);
        $out = '';
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            // Opening and closing tags change whether the following text can be linked.
            if ($part[0] === '<') {
                if (preg_match('/^<\s*\/\s*([a-z0-9]+)/i', $part, $closing)) {
                    $tag = strtolower($closing[1]);
                    if (isset($skip_tags[$tag]) && $skip > 0) {
                        $skip--;
                    }
                } elseif (preg_match('/^<\s*([a-z0-9]+)/i', $part, $opening)) {
                    $tag = strtolower($opening[1]);
                    $self_closing = substr(rtrim($part), -2) === '/>';
                    if (isset($skip_tags[$tag]) && !$self_closing) {
                        $skip++;
                    }
                }
                $out .= $part;
                continue;
            }

            if ($skip > 0) {
                $out .= $part;
                continue;
            }

            $out .= $this->link_dates_in_text($part);
        }

        return $out;
    }

    /**
     * Archive URL patterns for front-end dates. Tokens are __Y__, __M__, and __D__.
     *
     * @return array{year:string,month:string,day:string,padMonth:bool,padDay:bool}
     */
    public function date_archive_patterns() {
        $year_url = get_year_link(1990);
        $month_url = get_month_link(1990, 3);
        $day_url = get_day_link(1990, 3, 5);

        return array(
            'year'     => $this->archive_pattern($year_url, 1990, 0, 0),
            'month'    => $this->archive_pattern($month_url, 1990, 3, 0),
            'day'      => $this->archive_pattern($day_url, 1990, 3, 5),
            'padMonth' => strpos($month_url, '03') !== false,
            'padDay'   => strpos($day_url, '05') !== false,
        );
    }

    /**
     * Replace a sample archive URL's year, month, and day with tokens.
     *
     * @param string $url   Sample archive URL.
     * @param int    $year  Sample year.
     * @param int    $month Sample month, or 0.
     * @param int    $day   Sample day, or 0.
     * @return string
     */
    private function archive_pattern($url, $year, $month, $day) {
        $url = str_replace((string) $year, '__Y__', $url);
        if ($month > 0) {
            $padded = sprintf('%02d', $month);
            if (strpos($url, $padded) !== false) {
                $url = preg_replace('/' . $padded . '/', '__M__', $url, 1);
            } else {
                $url = preg_replace('/(?<!\d)' . $month . '(?!\d)/', '__M__', $url, 1);
            }
        }
        if ($day > 0) {
            $padded = sprintf('%02d', $day);
            if (strpos($url, $padded) !== false) {
                $url = preg_replace('/' . $padded . '/', '__D__', $url, 1);
            } else {
                $url = preg_replace('/(?<!\d)' . $day . '(?!\d)/', '__D__', $url, 1);
            }
        }
        return $url;
    }

    /**
     * Link dates in one text node.
     *
     * @param string $text Plain text.
     * @return string
     */
    private function link_dates_in_text($text) {
        $linked = preg_replace_callback($this->date_pattern(), array($this, 'replace_date_match'), $text);
        return is_string($linked) ? $linked : $text;
    }

    /**
     * Regex that finds full dates first, then month-and-year, then a bare year.
     *
     * @return string
     */
    private function date_pattern() {
        if ($this->date_pattern !== null) {
            return $this->date_pattern;
        }

        // Locale month names, longest first, so "September" wins over "Sep".
        global $wp_locale;
        $names = array(
            'January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December',
            'Jan', 'Feb', 'Mar', 'Apr', 'Jun', 'Jul', 'Aug', 'Sep', 'Sept', 'Oct', 'Nov', 'Dec',
        );
        if ($wp_locale instanceof WP_Locale) {
            for ($month = 1; $month <= 12; $month++) {
                $names[] = $wp_locale->get_month($month);
                $names[] = rtrim($wp_locale->get_month_abbrev($wp_locale->get_month($month)), '.');
            }
        }
        $names = array_unique(array_filter(array_map('strval', $names)));
        usort($names, function ($a, $b) {
            return strlen($b) - strlen($a);
        });
        $months = implode('|', array_map(function ($name) {
            return preg_quote($name, '/');
        }, $names));

        $year = '(?:1[0-9]{3}|20[0-9]{2})';
        $edge_before = '(?<![\p{L}\p{N}_\/.:-])';
        $edge_after = '(?![\p{L}\p{N}_\/-])';

        // Full dates, then year-month, then month-year, then a year by itself.
        $this->date_pattern = '/' . $edge_before . '(?:'
            . '(?<iso>' . $year . '-(?<imo>0[1-9]|1[0-2])-(?<iday>0[1-9]|[12][0-9]|3[01]))'
            . '|(?<num>(?<n1>\d{1,2})\/(?<n2>\d{1,2})\/(?<ny>' . $year . '))'
            . '|(?<mdy>(?<mon1>' . $months . ')\.?\s+(?<md>\d{1,2})(?:st|nd|rd|th)?\,?\s+(?<my>' . $year . '))'
            . '|(?<dmy>(?<dm>\d{1,2})(?:st|nd|rd|th)?\s+(?<mon2>' . $months . ')\.?\s+(?<dy>' . $year . '))'
            . '|(?<ym>' . $year . '-(?<ymo>0[1-9]|1[0-2]))(?!-\d)'
            . '|(?<monthyear>(?<mon3>' . $months . ')\.?\s+(?<moy>' . $year . '))'
            . '|(?<bare>' . $year . ')'
            . ')' . $edge_after . '/iu';

        return $this->date_pattern;
    }

    /**
     * Turn one regex match into an archive link, or leave it when the date is impossible.
     *
     * @param array $match preg_replace_callback match.
     * @return string
     */
    private function replace_date_match($match) {
        $year = 0;
        $month = 0;
        $day = 0;
        $parsed = false;

        // Full ISO date.
        if (!empty($match['iso'])) {
            $year = (int) substr($match['iso'], 0, 4);
            $month = (int) $match['imo'];
            $day = (int) $match['iday'];
            $parsed = true;
        } elseif (!empty($match['num'])) {
            // Slash dates: month/day when both fit, otherwise day/month.
            $first = (int) $match['n1'];
            $second = (int) $match['n2'];
            $year = (int) $match['ny'];
            if ($first >= 1 && $first <= 12 && $second >= 1 && $second <= 31) {
                $month = $first;
                $day = $second;
                $parsed = true;
            } elseif ($second >= 1 && $second <= 12 && $first >= 1 && $first <= 31) {
                $month = $second;
                $day = $first;
                $parsed = true;
            }
        } elseif (!empty($match['mdy'])) {
            $year = (int) $match['my'];
            $month = $this->month_number($match['mon1']);
            $day = (int) $match['md'];
            $parsed = true;
        } elseif (!empty($match['dmy'])) {
            $year = (int) $match['dy'];
            $month = $this->month_number($match['mon2']);
            $day = (int) $match['dm'];
            $parsed = true;
        } elseif (!empty($match['ym'])) {
            $year = (int) substr($match['ym'], 0, 4);
            $month = (int) $match['ymo'];
            $parsed = true;
        } elseif (!empty($match['monthyear'])) {
            $year = (int) $match['moy'];
            $month = $this->month_number($match['mon3']);
            $parsed = true;
        } elseif (!empty($match['bare'])) {
            $year = (int) $match['bare'];
            $parsed = true;
        }

        if (!$parsed || $year < 1000 || $month < 0 || $month > 12 || $day < 0 || $day > 31) {
            return $match[0];
        }
        if ($day > 0 && !checkdate($month, $day, $year)) {
            return $match[0];
        }
        if ($month === 0 && $day > 0) {
            return $match[0];
        }

        // Day archive, month archive, or year archive, matching how much of the date was written.
        if ($day > 0) {
            $url = get_day_link($year, $month, $day);
        } elseif ($month > 0) {
            $url = get_month_link($year, $month);
        } else {
            $url = get_year_link($year);
        }

        return '<a href="' . esc_url($url) . '">' . $match[0] . '</a>';
    }

    /**
     * Month number for an English or localized month name.
     *
     * @param string $name Month name or abbreviation.
     * @return int 1-12, or 0 when it is not a month.
     */
    private function month_number($name) {
        $name = strtolower(rtrim(trim($name), '.'));
        $lookup = array(
            'january' => 1, 'jan' => 1,
            'february' => 2, 'feb' => 2,
            'march' => 3, 'mar' => 3,
            'april' => 4, 'apr' => 4,
            'may' => 5,
            'june' => 6, 'jun' => 6,
            'july' => 7, 'jul' => 7,
            'august' => 8, 'aug' => 8,
            'september' => 9, 'sep' => 9, 'sept' => 9,
            'october' => 10, 'oct' => 10,
            'november' => 11, 'nov' => 11,
            'december' => 12, 'dec' => 12,
        );

        global $wp_locale;
        if ($wp_locale instanceof WP_Locale) {
            for ($month = 1; $month <= 12; $month++) {
                $lookup[strtolower($wp_locale->get_month($month))] = $month;
                $abbr = strtolower(rtrim($wp_locale->get_month_abbrev($wp_locale->get_month($month)), '.'));
                $lookup[$abbr] = $month;
            }
        }

        return isset($lookup[$name]) ? (int) $lookup[$name] : 0;
    }
}
