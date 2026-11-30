<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/** @var Graham_FamilyTreeUser $person Recipient. */
/** @var Graham_FamilyTreeUser|null $spouse Spouse from the most recent marriage, when that user still exists. */
$name = $person->get_display_name();
$spouse_name = $spouse instanceof Graham_FamilyTreeUser ? $spouse->get_display_name() : '';

$subject = sprintf(
    /* translators: %s: person display name */
    __('💍 Happy anniversary, %s', 'graham-family-tree'),
    $name
);

if ($spouse_name !== '') {
    $message = '<p>' . sprintf(
        /* translators: 1: person display name, 2: spouse display name */
        esc_html__('💍 Happy anniversary, %1$s. Wishing you and %2$s a wonderful day together.', 'graham-family-tree'),
        esc_html($name),
        esc_html($spouse_name)
    ) . '</p>';
} else {
    $message = '<p>' . sprintf(
        /* translators: %s: person display name */
        esc_html__('💍 Happy anniversary, %s. Wishing you a wonderful day.', 'graham-family-tree'),
        esc_html($name)
    ) . '</p>';
}

// Buttons linking to each partner's profile on the site.
$button_style = 'display:inline-block;padding:12px 20px;background:#1d2327;color:#ffffff;text-decoration:none;margin:0 8px 8px 0;';
$message .= '<p style="margin-top:24px;">';
$message .= '<a href="' . esc_url(get_author_posts_url($person->get_id())) . '" style="' . esc_attr($button_style) . '">'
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
