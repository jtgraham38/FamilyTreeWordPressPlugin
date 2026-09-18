<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/** @var string $chart_id Unique container id. */
/** @var int $height Chart container height in pixels. */
/** @var array $chart_data family-chart data array. */
/** @var string $main_id Initial focus person id. */
/** @var bool $show_all Whether this is the full-site tree. */
/** @var Graham_FamilyTreeUser|null $root Focus person when not showing all. */
?>
<div class="gra-tree-tree">
    <h3 class="gra-tree-tree__heading">
        <?php
        if (!empty($show_all)) {
            echo esc_html__('Family tree', 'graham-family-tree');
        } elseif ($root instanceof Graham_FamilyTreeUser) {
            echo esc_html(
                sprintf(
                    /* translators: %s: person display name */
                    __('Family tree — %s', 'graham-family-tree'),
                    $root->get_display_name()
                )
            );
        } else {
            echo esc_html__('Family tree', 'graham-family-tree');
        }
        ?>
    </h3>
    <div
        id="<?php echo esc_attr($chart_id); ?>"
        class="f3 gra-tree-tree__chart"
        style="width:100%;height:<?php echo esc_attr((string) $height); ?>px;"
        data-gra-tree-chart="<?php echo esc_attr(wp_json_encode($chart_data)); ?>"
        data-gra-tree-main="<?php echo esc_attr($main_id); ?>"
    ></div>
</div>
