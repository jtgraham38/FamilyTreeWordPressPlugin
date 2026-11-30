<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/** @var Graham_FamilyTreeUser $person Recipient. */
$name = $person->get_display_name();

$message = '<p>' . sprintf(
    /* translators: %s: person display name */
    esc_html__('🎂 Happy birthday, %s. Wishing you a wonderful year ahead.', 'graham-family-tree'),
    esc_html($name)
) . '</p>';

// Button linking to this person's profile on the site.
$message .= '<p style="margin-top:24px;"><a href="' . esc_url(get_author_posts_url($person->get_id())) . '" style="display:inline-block;padding:12px 20px;background:#1d2327;color:#ffffff;text-decoration:none;">'
    . sprintf(
        /* translators: %s: person display name */
        esc_html__('View %s\'s profile', 'graham-family-tree'),
        esc_html($name)
    )
    . '</a></p>';

return array(
    'subject' => sprintf(
        /* translators: %s: person display name */
        __('🎂 Happy birthday, %s', 'graham-family-tree'),
        $name
    ),
    'message' => $message,
);
