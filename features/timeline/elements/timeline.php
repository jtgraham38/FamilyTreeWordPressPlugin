<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/** @var Graham_FamilyTreeUser $person */
/** @var array $events */
/** @var array $chart_events */
/** @var string $timeline_id */
?>
<div class="gra-tree-timeline" data-gra-tree-timeline>
    <h3 class="gra-tree-timeline__heading">
        <?php
        echo esc_html(
            sprintf(
                /* translators: %s: person display name */
                __('Timeline for %s', 'graham-family-tree'),
                $person->get_display_name()
            )
        );
        ?>
    </h3>
    <?php if (empty($chart_events)) : ?>
        <p class="gra-tree-timeline__empty"><?php echo esc_html__('No events to show yet.', 'graham-family-tree'); ?></p>
    <?php else : ?>
        <div
            id="<?php echo esc_attr($timeline_id); ?>"
            class="gra-tree-timeline__chart"
            role="img"
            aria-label="<?php echo esc_attr__('Interactive life timeline', 'graham-family-tree'); ?>"
        ></div>
        <script type="application/json" class="gra-tree-timeline__data"><?php
            echo wp_json_encode($chart_events, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        ?></script>
    <?php endif; ?>
</div>
