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

// Prefer sex; fall back to legacy gender; otherwise unset.
$sex_value = '';
if (!empty($personal['sex']) && ($personal['sex'] === 'M' || $personal['sex'] === 'F')) {
    $sex_value = $personal['sex'];
} elseif (!empty($personal['gender']) && ($personal['gender'] === 'M' || $personal['gender'] === 'F')) {
    $sex_value = $personal['gender'];
}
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
    <tr>
        <th><label for="<?php echo esc_attr($field_prefix); ?>_sex"><?php echo esc_html__('Sex', 'graham-family-tree'); ?></label></th>
        <td>
            <select
                name="<?php echo esc_attr($field_prefix); ?>[personal][sex]"
                id="<?php echo esc_attr($field_prefix); ?>_sex"
            >
                <option value="" <?php selected($sex_value, ''); ?>><?php echo esc_html__('Not set', 'graham-family-tree'); ?></option>
                <option value="M" <?php selected($sex_value, 'M'); ?>><?php echo esc_html__('Male', 'graham-family-tree'); ?></option>
                <option value="F" <?php selected($sex_value, 'F'); ?>><?php echo esc_html__('Female', 'graham-family-tree'); ?></option>
            </select>
            <p class="description"><?php echo esc_html__('Used for family tree card colors (male/female).', 'graham-family-tree'); ?></p>
        </td>
    </tr>
    <tr>
        <th><?php echo esc_html__('Profile photo', 'graham-family-tree'); ?></th>
        <td>
            <?php
            $photo_id = isset($personal['photo_id']) ? absint($personal['photo_id']) : 0;
            $photo_url = $photo_id > 0 ? wp_get_attachment_image_url($photo_id, array(96, 96)) : '';
            ?>
            <div class="gra-tree-photo-field" data-photo-field>
                <div class="gra-tree-photo-field__preview" style="margin-bottom: 8px;">
                    <?php if (is_string($photo_url) && $photo_url !== '') : ?>
                        <img
                            src="<?php echo esc_url($photo_url); ?>"
                            alt=""
                            width="96"
                            height="96"
                            style="object-fit: cover; border-radius: 4px;"
                            data-photo-preview
                        />
                    <?php else : ?>
                        <img
                            src=""
                            alt=""
                            width="96"
                            height="96"
                            style="object-fit: cover; border-radius: 4px; display: none;"
                            data-photo-preview
                        />
                    <?php endif; ?>
                </div>
                <input
                    type="hidden"
                    name="<?php echo esc_attr($field_prefix); ?>[personal][photo_id]"
                    id="<?php echo esc_attr($field_prefix); ?>_photo_id"
                    value="<?php echo esc_attr((string) $photo_id); ?>"
                    data-photo-id
                />
                <button type="button" class="button" data-photo-select>
                    <?php echo esc_html__('Select photo', 'graham-family-tree'); ?>
                </button>
                <button type="button" class="button" data-photo-remove <?php echo $photo_id > 0 ? '' : 'style="display:none;"'; ?>>
                    <?php echo esc_html__('Remove photo', 'graham-family-tree'); ?>
                </button>
                <p class="description">
                    <?php echo esc_html__('Optional local photo for the family tree. Falls back to Gravatar if empty.', 'graham-family-tree'); ?>
                </p>
            </div>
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
            'help'  => __('Spouse links are kept in sync both ways on save. Set a start date below for each spouse.', 'graham-family-tree'),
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

                <?php
                // Per-spouse marriage / partnership start dates (shown for current selection).
                if ($rel_key === 'spouse_ids' && !empty($selected)) :
                    $spouse_dates = isset($relationships['spouse_dates']) && is_array($relationships['spouse_dates'])
                        ? $relationships['spouse_dates']
                        : array();
                    ?>
                    <fieldset style="margin-top: 1em;">
                        <legend><?php echo esc_html__('Became spouse on', 'graham-family-tree'); ?></legend>
                        <p class="description" style="margin-top: 0;">
                            <?php echo esc_html__('Optional date each partnership began. Save after adding a new spouse to set their date.', 'graham-family-tree'); ?>
                        </p>
                        <?php foreach ($selected as $spouse_id) :
                            $spouse_user = get_userdata((int) $spouse_id);
                            if (!$spouse_user instanceof WP_User) {
                                continue;
                            }
                            $date_value = '';
                            if (isset($spouse_dates[(int) $spouse_id])) {
                                $date_value = (string) $spouse_dates[(int) $spouse_id];
                            } elseif (isset($spouse_dates[(string) $spouse_id])) {
                                $date_value = (string) $spouse_dates[(string) $spouse_id];
                            }
                            $date_id = $field_prefix . '_spouse_date_' . (int) $spouse_id;
                            ?>
                            <p>
                                <label for="<?php echo esc_attr($date_id); ?>">
                                    <?php
                                    echo esc_html(
                                        sprintf(
                                            /* translators: %s: spouse display name */
                                            __('With %s', 'graham-family-tree'),
                                            $spouse_user->display_name
                                        )
                                    );
                                    ?>
                                </label>
                                <br />
                                <input
                                    type="date"
                                    name="<?php echo esc_attr($field_prefix); ?>[relationships][spouse_dates][<?php echo esc_attr((string) (int) $spouse_id); ?>]"
                                    id="<?php echo esc_attr($date_id); ?>"
                                    value="<?php echo esc_attr($date_value); ?>"
                                    class="regular-text"
                                    <?php disabled(!$can_edit_relationships); ?>
                                />
                                <?php if (!$can_edit_relationships && $date_value !== '') : ?>
                                    <input
                                        type="hidden"
                                        name="<?php echo esc_attr($field_prefix); ?>[relationships][spouse_dates][<?php echo esc_attr((string) (int) $spouse_id); ?>]"
                                        value="<?php echo esc_attr($date_value); ?>"
                                    />
                                <?php endif; ?>
                            </p>
                        <?php endforeach; ?>
                    </fieldset>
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
    <tr>
        <th><?php echo esc_html__('Email notifications', 'graham-family-tree'); ?></th>
        <td>
            <p class="description">
                <?php echo esc_html__('All includes every person. Immediate includes parents, siblings, and children. None sends nothing except your own birthday and anniversary.', 'graham-family-tree'); ?>
            </p>
            <?php
            $notification_prefs = isset($profile['notifications']) && is_array($profile['notifications'])
                ? $profile['notifications']
                : array();
            $pref_fields = array(
                'birthdays'     => __('Birthdays', 'graham-family-tree'),
                'anniversaries' => __('Anniversaries', 'graham-family-tree'),
                'remembrances'  => __('Remembrances', 'graham-family-tree'),
            );
            $pref_choices = array(
                'all'       => __('All', 'graham-family-tree'),
                'immediate' => __('Immediate', 'graham-family-tree'),
                'none'      => __('None', 'graham-family-tree'),
            );
            foreach ($pref_fields as $pref_key => $pref_label) :
                $pref_value = isset($notification_prefs[$pref_key]) ? (string) $notification_prefs[$pref_key] : 'immediate';
                $pref_id = $field_prefix . '_notify_' . $pref_key;
                ?>
                <p>
                    <label for="<?php echo esc_attr($pref_id); ?>"><?php echo esc_html($pref_label); ?></label>
                    <br />
                    <select
                        name="<?php echo esc_attr($field_prefix); ?>[notifications][<?php echo esc_attr($pref_key); ?>]"
                        id="<?php echo esc_attr($pref_id); ?>"
                    >
                        <?php foreach ($pref_choices as $choice_value => $choice_label) : ?>
                            <option value="<?php echo esc_attr($choice_value); ?>" <?php selected($pref_value, $choice_value); ?>>
                                <?php echo esc_html($choice_label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </p>
            <?php endforeach; ?>
        </td>
    </tr>
</table>
