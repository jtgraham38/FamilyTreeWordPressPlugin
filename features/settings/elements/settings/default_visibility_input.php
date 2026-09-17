<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

// Current default visibility option.
$option_name = $this->prefixed('default_visibility');
$value = $this->get_default_visibility();
$choices = array(
    'public'  => __('Public', 'graham-family-tree'),
    'members' => __('Members only', 'graham-family-tree'),
    'private' => __('Private', 'graham-family-tree'),
);
?>
<select name="<?php echo esc_attr($option_name); ?>" id="<?php echo esc_attr($option_name); ?>">
    <?php foreach ($choices as $key => $label) : ?>
        <option value="<?php echo esc_attr($key); ?>" <?php selected($value, $key); ?>>
            <?php echo esc_html($label); ?>
        </option>
    <?php endforeach; ?>
</select>
<p class="description">
    <?php echo esc_html__('Applied when a user has no family tree profile yet.', 'graham-family-tree'); ?>
</p>
