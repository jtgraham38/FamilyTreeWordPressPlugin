<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/** @var Graham_FamilyTreeUser $subject_person Person whose birthday it is. */
$name = $subject_person->get_display_name();

$message = '<p>' . sprintf(
    /* translators: %s: person display name */
    esc_html__('🎂 Today is %s\'s birthday.', 'graham-family-tree'),
    esc_html($name)
) . '</p>';

// Button linking to the birthday person's profile on the site.
$message .= '<p style="margin-top:24px;"><a href="' . esc_url(get_author_posts_url($subject_person->get_id())) . '" style="display:inline-block;padding:12px 20px;background:#1d2327;color:#ffffff;text-decoration:none;">'
    . sprintf(
        /* translators: %s: person display name */
        esc_html__('View %s\'s profile', 'graham-family-tree'),
        esc_html($name)
    )
    . '</a></p>';

return array(
    'subject' => sprintf(
        /* translators: %s: person display name */
        __('🎂 Birthday reminder: %s', 'graham-family-tree'),
        $name
    ),
    'message' => $message,
);
