<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

// Whether users may edit their own relationship fields.
$option_name = $this->prefixed('allow_self_edit_relationships');
$checked = $this->allow_self_edit_relationships();
?>
<label for="<?php echo esc_attr($option_name); ?>">
    <input
        type="checkbox"
        name="<?php echo esc_attr($option_name); ?>"
        id="<?php echo esc_attr($option_name); ?>"
        value="1"
        <?php checked($checked); ?>
    />
    <?php echo esc_html__('Allow non-admin users to edit parents, spouses, and children on their own profile.', 'graham-family-tree'); ?>
</label>
<p class="description">
    <?php echo esc_html__('Administrators can always edit relationships for any user.', 'graham-family-tree'); ?>
</p>
