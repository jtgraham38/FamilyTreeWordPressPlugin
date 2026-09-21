<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/** @var string[] $parts Labeled field snippets already assembled. */
/** @var string $edit_url Edit-profile URL for the owner, or empty. */
?>
<p class="gra-tree-profile">
    <?php echo esc_html(implode(', ', $parts)); ?>
    <?php if ($edit_url !== '') : ?>
        <a class="gra-tree-profile__edit" href="<?php echo esc_url($edit_url); ?>">
            <?php echo esc_html__('Edit profile', 'graham-family-tree'); ?>
        </a>
    <?php endif; ?>
</p>
