<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/** @var WP_User $user */
/** @var array $profile */
/** @var bool $can_edit_relationships */
/** @var array $all_users */
/** @var string $field_prefix Kit-prefixed profile field name. */
/** @var string $nonce_action */
/** @var string $nonce_name */
/** @var FamilyTree_UserFeature $this */

$personal = $profile['personal'];
$relationships = $profile['relationships'];
$permissions = $profile['permissions'];
?>
<h2><?php echo esc_html__('Family Tree', 'graham-family-tree'); ?></h2>
<?php wp_nonce_field($nonce_action, $nonce_name); ?>
<table class="form-table" role="presentation">
    <tr>
        <th><label for="<?php echo esc_attr($field_prefix); ?>_birth_date"><?php echo esc_html__('Birth date', 'graham-family-tree'); ?></label></th>
        <td>
            <input
                type="date"
                name="<?php echo esc_attr($field_prefix); ?>[personal][birth_date]"
                id="<?php echo esc_attr($field_prefix); ?>_birth_date"
                value="<?php echo esc_attr($personal['birth_date']); ?>"
                class="regular-text"
            />
        </td>
    </tr>
    <tr>
        <th><label for="<?php echo esc_attr($field_prefix); ?>_death_date"><?php echo esc_html__('Death date', 'graham-family-tree'); ?></label></th>
        <td>
            <input
                type="date"
                name="<?php echo esc_attr($field_prefix); ?>[personal][death_date]"
                id="<?php echo esc_attr($field_prefix); ?>_death_date"
                value="<?php echo esc_attr($personal['death_date']); ?>"
                class="regular-text"
            />
        </td>
    </tr>
    <tr>
        <th><label for="<?php echo esc_attr($field_prefix); ?>_birth_place"><?php echo esc_html__('Birth place', 'graham-family-tree'); ?></label></th>
        <td>
            <input
                type="text"
                name="<?php echo esc_attr($field_prefix); ?>[personal][birth_place]"
                id="<?php echo esc_attr($field_prefix); ?>_birth_place"
                value="<?php echo esc_attr($personal['birth_place']); ?>"
                class="regular-text"
            />
        </td>
    </tr>

    <?php
    // Relationship multi-selects (parents, spouses, children).
    $relation_fields = array(
        'parent_ids' => array(
            'label' => __('Parents', 'graham-family-tree'),
            'help'  => __('Select up to two parents.', 'graham-family-tree'),
        ),
        'spouse_ids' => array(
            'label' => __('Spouses', 'graham-family-tree'),
            'help'  => __('Spouse links are kept in sync both ways on save.', 'graham-family-tree'),
        ),
        'child_ids' => array(
            'label' => __('Children', 'graham-family-tree'),
            'help'  => __('Parent/child links are kept in sync both ways on save.', 'graham-family-tree'),
        ),
    );
    foreach ($relation_fields as $rel_key => $rel_meta) :
        $selected = isset($relationships[$rel_key]) ? $relationships[$rel_key] : array();
        $select_id = $field_prefix . '_' . $rel_key;
        ?>
        <tr>
            <th><label for="<?php echo esc_attr($select_id); ?>"><?php echo esc_html($rel_meta['label']); ?></label></th>
            <td>
                <select
                    name="<?php echo esc_attr($field_prefix); ?>[relationships][<?php echo esc_attr($rel_key); ?>][]"
                    id="<?php echo esc_attr($select_id); ?>"
                    multiple
                    size="6"
                    style="min-width: 280px;"
                    <?php disabled(!$can_edit_relationships); ?>
                >
                    <?php foreach ($all_users as $option_user) :
                        if ((int) $option_user->ID === (int) $user->ID) {
                            continue;
                        }
                        ?>
                        <option
                            value="<?php echo esc_attr($option_user->ID); ?>"
                            <?php selected(in_array((int) $option_user->ID, array_map('intval', $selected), true)); ?>
                        >
                            <?php echo esc_html($option_user->display_name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!$can_edit_relationships) : ?>
                    <?php foreach ($selected as $selected_id) : ?>
                        <input type="hidden" name="<?php echo esc_attr($field_prefix); ?>[relationships][<?php echo esc_attr($rel_key); ?>][]" value="<?php echo esc_attr($selected_id); ?>" />
                    <?php endforeach; ?>
                    <p class="description"><?php echo esc_html__('Only administrators can edit relationships.', 'graham-family-tree'); ?></p>
                <?php elseif ($rel_meta['help'] !== '') : ?>
                    <p class="description"><?php echo esc_html($rel_meta['help']); ?></p>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>

    <tr>
        <th><label for="<?php echo esc_attr($field_prefix); ?>_visibility"><?php echo esc_html__('Visibility', 'graham-family-tree'); ?></label></th>
        <td>
            <select
                name="<?php echo esc_attr($field_prefix); ?>[permissions][visibility]"
                id="<?php echo esc_attr($field_prefix); ?>_visibility"
            >
                <option value="public" <?php selected($permissions['visibility'], 'public'); ?>><?php echo esc_html__('Public', 'graham-family-tree'); ?></option>
                <option value="members" <?php selected($permissions['visibility'], 'members'); ?>><?php echo esc_html__('Members only', 'graham-family-tree'); ?></option>
                <option value="private" <?php selected($permissions['visibility'], 'private'); ?>><?php echo esc_html__('Private', 'graham-family-tree'); ?></option>
            </select>
        </td>
    </tr>
    <tr>
        <th><?php echo esc_html__('Display', 'graham-family-tree'); ?></th>
        <td>
            <label>
                <input
                    type="checkbox"
                    name="<?php echo esc_attr($field_prefix); ?>[permissions][show_on_tree]"
                    value="1"
                    <?php checked(!empty($permissions['show_on_tree'])); ?>
                />
                <?php echo esc_html__('Show on family tree', 'graham-family-tree'); ?>
            </label>
            <br />
            <label>
                <input
                    type="checkbox"
                    name="<?php echo esc_attr($field_prefix); ?>[permissions][show_on_timeline]"
                    value="1"
                    <?php checked(!empty($permissions['show_on_timeline'])); ?>
                />
                <?php echo esc_html__('Show on timeline', 'graham-family-tree'); ?>
            </label>
        </td>
    </tr>
</table>
