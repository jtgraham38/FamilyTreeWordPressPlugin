<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/** @var string $chart_id Unique container id. */
/** @var int $height Chart container height in pixels. */
/** @var array $chart_data family-chart data array. */
/** @var Graham_FamilyTreeUser $root Focus person. */
?>
<div class="gra-tree-tree">
    <h3 class="gra-tree-tree__heading">
        <?php
        echo esc_html(
            sprintf(
                /* translators: %s: person display name */
                __('Family tree — %s', 'graham-family-tree'),
                $root->get_display_name()
            )
        );
        ?>
    </h3>
    <div
        id="<?php echo esc_attr($chart_id); ?>"
        class="f3 gra-tree-tree__chart"
        style="width:100%;height:<?php echo esc_attr((string) $height); ?>px;"
        data-gra-tree-chart="<?php echo esc_attr(wp_json_encode($chart_data)); ?>"
        data-gra-tree-main="<?php echo esc_attr((string) $root->get_id()); ?>"
    ></div>
</div>
