<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/** @var Graham_FamilyTreeUser $person */
/** @var array $events */
?>
<div class="gra-tree-timeline">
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
    <?php if (empty($events)) : ?>
        <p class="gra-tree-timeline__empty"><?php echo esc_html__('No events to show yet.', 'graham-family-tree'); ?></p>
    <?php else : ?>
        <ol class="gra-tree-timeline__list">
            <?php foreach ($events as $event) : ?>
                <li class="gra-tree-timeline__item gra-tree-timeline__item--<?php echo esc_attr($event['type']); ?>">
                    <time class="gra-tree-timeline__date" datetime="<?php echo esc_attr($event['date']); ?>">
                        <?php echo esc_html($event['date']); ?>
                    </time>
                    <div class="gra-tree-timeline__content">
                        <strong class="gra-tree-timeline__title">
                            <?php if (!empty($event['url'])) : ?>
                                <a href="<?php echo esc_url($event['url']); ?>"><?php echo esc_html($event['title']); ?></a>
                            <?php else : ?>
                                <?php echo esc_html($event['title']); ?>
                            <?php endif; ?>
                        </strong>
                        <?php if (!empty($event['body'])) : ?>
                            <p class="gra-tree-timeline__body"><?php echo esc_html($event['body']); ?></p>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
</div>
