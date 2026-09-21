<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/** @var string[] $parts Labeled field snippets already assembled. */
?>
<p class="gra-tree-profile"><?php echo esc_html(implode(', ', $parts)); ?></p>
