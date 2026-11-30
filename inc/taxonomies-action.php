<?php

defined('ABSPATH') || exit;

require_once STAGS_DIR . '/inc/class-taxonomies-templates.php';
// Keep action IDs stable for existing forms and open import pages.
add_action('admin_post_taxopress_add_taxonomy_template', ['PublishPress_Taxonomies_Templates', 'handle_create']);
add_action('wp_ajax_taxopress_import_taxonomy_template_terms', ['PublishPress_Taxonomies_Template_Import', 'ajax']);
add_action('admin_enqueue_scripts', ['PublishPress_Taxonomies_Templates', 'enqueue']);

add_action('admin_init', 'taxopress_flush_rewrite_rules');
add_action('admin_init', 'taxopress_process_taxonomy', 8);
add_action('init', 'taxopress_do_convert_taxonomy_terms');
add_action('init', 'taxopress_create_custom_taxonomies', 9);  // Leave on standard init for legacy purposes.
add_action('init', 'unregister_tags', 999);
add_action('init', 'taxopress_recreate_custom_taxonomies', 999);
add_action('save_post', 'taxopress_set_default_taxonomy_terms', 100, 2);
add_action('restrict_manage_posts', 'taxopress_get_dropdown');
add_filter('wp_dropdown_cats', 'taxopress_filter_dropdown_cats');
add_filter('get_terms_args', 'taxopress_get_terms_args', 5, 2);
add_filter('get_terms', 'taxopress_filter_terms', 5, 4);
add_filter('get_the_terms', 'taxopress_terms_order_frontend', 5, 3);
