<?php

defined('ABSPATH') || exit;

require_once __DIR__ . '/class-taxonomies-template-data.php';
require_once __DIR__ . '/class-taxonomies-template-lock.php';
require_once __DIR__ . '/class-taxonomies-template-import.php';
require_once __DIR__ . '/class-taxonomies-template-view.php';
require_once __DIR__ . '/class-taxonomies-template-setup.php';
require_once __DIR__ . '/class-taxonomies-template-store.php';
require_once __DIR__ . '/class-taxonomies-template-form.php';

/** Ready-made taxonomy definitions with optional bundled term imports. */
class PublishPress_Taxonomies_Templates
{
    /** Return the bundled taxonomy templates. */
    public static function templates()
    {
        return [
            'countries' => [
                'label' => __('Countries and Territories', 'simple-tags'),
                'singular_label' => __('Country or Territory', 'simple-tags'),
                'hierarchical' => 0,
            ],
            'us_states' => [
                'label' => __('US States', 'simple-tags'),
                'singular_label' => __('US State', 'simple-tags'),
                'hierarchical' => 0,
            ],
            'locations' => [
                'label' => __('Geographic Regions', 'simple-tags'),
                'singular_label' => __('Geographic Region', 'simple-tags'),
                'hierarchical' => 1,
            ],
            'languages' => [
                'label' => __('Languages', 'simple-tags'),
                'singular_label' => __('Language', 'simple-tags'),
                'hierarchical' => 0,
            ],
            'subjects' => [
                'label' => __('Subjects', 'simple-tags'),
                'singular_label' => __('Subject', 'simple-tags'),
                'hierarchical' => 1,
            ],
            'industries' => [
                'label' => __('Industries', 'simple-tags'),
                'singular_label' => __('Industry', 'simple-tags'),
                'hierarchical' => 1,
            ],
            'product_categories' => [
                'label' => __('Product Categories', 'simple-tags'),
                'singular_label' => __('Product Category', 'simple-tags'),
                'hierarchical' => 1,
            ],
            'content_categories' => [
                'label' => __('Content Categories', 'simple-tags'),
                'singular_label' => __('Content Category', 'simple-tags'),
                'hierarchical' => 1,
            ],
        ];
    }

    /** Include saved and deactivated definitions when checking for conflicts. */
    public static function exists($name)
    {
        return taxonomy_exists($name)
            || isset(taxopress_get_all_edited_taxonomy_data()[$name])
            || in_array($name, (array) taxopress_get_deactivated_taxonomy_data(), true);
    }

    /** Create a selected template through the existing taxonomy save service. */
    public static function create($name, $post_types, $description = '', $visibility = 'public', $options = [])
    {
        return PublishPress_Taxonomies_Template_Store::create($name, $post_types, $description, $visibility, $options);
    }

    /** Handle the nonce-protected template form and redirect after saving. */
    public static function handle_create()
    {
        PublishPress_Taxonomies_Template_Form::handle();
    }

    /** Load the import controls only on the template catalog. */
    public static function enqueue()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen selection.
        if (!isset($_GET['templates'], $_GET['page']) || $_GET['page'] !== 'st_taxonomies') {
            return;
        }
        wp_enqueue_script('taxonomies-template-import', STAGS_URL . '/assets/js/taxonomy-templates.js', ['jquery'], (string) filemtime(STAGS_DIR . '/assets/js/taxonomy-templates.js'), true);
        wp_enqueue_style('taxonomies-template-import', STAGS_URL . '/assets/css/taxonomy-templates.css', [], (string) filemtime(STAGS_DIR . '/assets/css/taxonomy-templates.css'));
        wp_localize_script('taxonomies-template-import', 'taxonomiesTemplateImport', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('taxopress_import_template_terms'),
            'error' => __('The import was interrupted. Terms already added have been kept. Reload this page, then choose Resume import to try again.', 'simple-tags'),
            'running' => __('Importing terms…', 'simple-tags'),
            'complete' => __('Import complete', 'simple-tags'),
            'paused' => __('Import paused', 'simple-tags'),
            /* translators: 1: taxonomy name, 2: number of terms selected. */
            'createTerms' => __('Create %1$s and import %2$d terms', 'simple-tags'),
            /* translators: 1: taxonomy name, 2: number of terms selected. */
            'createTerm' => __('Create %1$s and import %2$d term', 'simple-tags'),
            'createOnly' => __('Create taxonomy', 'simple-tags'),
            /* translators: %d: number of terms selected. */
            'importTerms' => __('Import %d terms', 'simple-tags'),
            /* translators: %d: number of terms selected. */
            'importTerm' => __('Import %d term', 'simple-tags'),
            /* translators: 1: terms shown in the preview, 2: terms selected for import. */
            'preview' => __('Showing %1$d of %2$d selected terms.', 'simple-tags'),
        ]);
    }

    /** Read scalar query values without accepting nested request arrays. */
    private static function query($key)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen and notice selection; import auto-start is separately nonce-protected.
        return isset($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : '';
    }

    /** Display the template catalog and post type selection. */
    public static function render()
    {
        $templates = self::templates();
        $managed = taxopress_get_taxonomy_data();
        $catalog = PublishPress_Taxonomies_Template_Data::catalog();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only selection retained after redirect.
        $selected = isset($_GET['post_types']) ? array_map('sanitize_text_field', (array) wp_unslash($_GET['post_types'])) : ['post'];
        $selected = array_values(array_filter(array_map('sanitize_key', $selected)));
        $result = sanitize_key(self::query('template_result'));
        $requested = sanitize_key(self::query('taxonomy_template'));
        $auto_nonce = self::query('template_import_nonce');
        $auto_start = self::query('template_import') === '1' && wp_verify_nonce($auto_nonce, 'taxopress_start_template_import_' . $requested);
        $cards = [];
        foreach ($templates as $name => $template) {
            $cards[$name] = array_merge($template, [
                'exists' => self::exists($name),
                'managed' => isset($managed[$name]),
                'data' => $catalog[$name] ?? [],
                'progress' => PublishPress_Taxonomies_Template_Import::status($name),
                'post_type' => $managed[$name]['object_types'][0] ?? 'post',
            ]);
        }
        $setup = self::query('template_setup') === '1';
        PublishPress_Taxonomies_Template_View::render($cards, $selected, $result, $requested, $auto_start, $setup ? 'setup' : '');
    }
}
