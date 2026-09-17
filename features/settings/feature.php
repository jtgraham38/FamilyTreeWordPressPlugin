<?php

//exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

require_once plugin_dir_path(__FILE__) . '../../vendor/autoload.php';

use jtgraham38\jgwordpresskit\PluginFeature;
use Meilisearch\Exceptions\CommunicationException;
use Meilisearch\Exceptions\ApiException;

class ScrySearch_IndexesFeature extends PluginFeature {
    
    public function add_filters() {
    }
    
    public function add_actions() {
        // Register settings
        add_action('admin_init', array($this, 'register_settings'));

       
    }
    //register settings (select which post types to index)
    public function register_settings() {
        // // Only allow administrators to access these settings
        // if (!current_user_can('manage_options')) {
        //     //log a debug message with the logging feature
        //     $this->get_feature('scry_ms_logs')->log('debug', __('User does not have manage_options permission. Exiting register_settings.', "scry-search"));
        //     return;
        // }


        // //register the indexes settings section
        // add_settings_section(
        //     $this->prefixed('indexes_settings_section'),
        //     'Indexes',
        //     function() {
        //         echo '<p>Configure the indexes for Scry Search for Meilisearch.</p>';
        //     },
        //     $this->prefixed('indexes_settings_group')
        // );

        // //add the settings fields
        // add_settings_field(
        //     $this->prefixed('post_types'),
        //     'Post Types to Index',
        //     function() {
        //         require_once plugin_dir_path(__FILE__) . 'elements/settings/post_types_input.php';
        //     },
        //     $this->prefixed('indexes_settings_group'),
        //     $this->prefixed('indexes_settings_section')
        // );

        // add_settings_field(
        //     $this->prefixed('index_affix'),
        //     'Index Affix',
        //     function() {
        //         require_once plugin_dir_path(__FILE__) . 'elements/settings/index_affix_input.php';
        //     },
        //     $this->prefixed('indexes_settings_group'),
        //     $this->prefixed('indexes_settings_section')
        // );

        // // Register settings
        // register_setting(
        //     $this->prefixed('indexes_settings_group'),
        //     $this->prefixed('post_types'),
        //     array(
        //         'type' => 'array',
        //         'description' => 'Post types to index for Scry Search for Meilisearch.',
        //         'sanitize_callback' => function($input) {
        //             //ensure input is an array
        //             if (!is_array($input)) {
        //                 return array();
        //             }

        //             //get all post types registered in wordpress
        //             $post_types = get_post_types(array(), 'names');

        //             //remove any post types that are not registered in wordpress
        //             $input = array_intersect($input, $post_types);

        //             //sanitize the input
        //             $input = array_map('sanitize_text_field', $input);

        //             //return the input
        //             return $input;
        //         },
        //         'default' => array(),
        //         'show_in_rest' => false,
        //     )
        // );

        // register_setting(
        //     $this->prefixed('indexes_settings_group'),
        //     $this->prefixed('index_affix'),
        //     array(
        //         'type' => 'string',
        //         'description' => 'Index affix for the indexes.',
        //         'sanitize_callback' => function($input) {
        //             //ensure input ends in an underscore, if it is not 0 length
        //             if (!empty($input) && substr($input, -1) !== '_') {
        //                 $input .= '_';
        //             }
        //             return sanitize_text_field($input);
        //         },
        //         'default' => '',
        //         'show_in_rest' => false,
        //     )
        // );


    }
}