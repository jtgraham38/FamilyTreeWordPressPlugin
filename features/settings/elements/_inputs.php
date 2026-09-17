<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap">
    <h1><?php echo esc_html__('Family Tree Settings', 'graham-family-tree'); ?></h1>
    <form method="post" action="options.php">
        <?php
        settings_fields($this->prefixed('settings_group'));
        do_settings_sections($this->prefixed('settings'));
        submit_button();
        ?>
    </form>
</div>
