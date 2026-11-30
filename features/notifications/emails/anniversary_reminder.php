<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/** @var Graham_FamilyTreeUser $subject_person Person whose anniversary it is. */
/** @var Graham_FamilyTreeUser|null $spouse Their spouse, when that user still exists. */
$name = $subject_person->get_display_name();
$spouse_name = $spouse instanceof Graham_FamilyTreeUser ? $spouse->get_display_name() : '';

if ($spouse_name !== '') {
    $message = '<p>' . sprintf(
        /* translators: 1: person display name, 2: spouse display name */
        esc_html__('💍 Today is %1$s\'s anniversary with %2$s.', 'graham-family-tree'),
        esc_html($name),
        esc_html($spouse_name)
    ) . '</p>';
    $subject = sprintf(
        /* translators: 1: person display name, 2: spouse display name */
        __('💍 Anniversary reminder: %1$s and %2$s', 'graham-family-tree'),
        $name,
        $spouse_name
    );
} else {
    $message = '<p>' . sprintf(
        /* translators: %s: person display name */
        esc_html__('💍 Today is %s\'s anniversary.', 'graham-family-tree'),
        esc_html($name)
    ) . '</p>';
    $subject = sprintf(
        /* translators: %s: person display name */
        __('💍 Anniversary reminder: %s', 'graham-family-tree'),
        $name
    );
}

// Buttons linking to each partner's profile on the site.
$button_style = 'display:inline-block;padding:12px 20px;background:#1d2327;color:#ffffff;text-decoration:none;margin:0 8px 8px 0;';
$message .= '<p style="margin-top:24px;">';
$message .= '<a href="' . esc_url(get_author_posts_url($subject_person->get_id())) . '" style="' . esc_attr($button_style) . '">'
    . sprintf(
        /* translators: %s: person display name */
        esc_html__('View %s\'s profile', 'graham-family-tree'),
        esc_html($name)
    )
    . '</a>';
if ($spouse instanceof Graham_FamilyTreeUser) {
    $message .= '<a href="' . esc_url(get_author_posts_url($spouse->get_id())) . '" style="' . esc_attr($button_style) . '">'
        . sprintf(
            /* translators: %s: spouse display name */
            esc_html__('View %s\'s profile', 'graham-family-tree'),
            esc_html($spouse_name)
        )
        . '</a>';
}
$message .= '</p>';

return array(
    'subject' => $subject,
    'message' => $message,
);
