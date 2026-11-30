<?php

defined('ABSPATH') || exit;

/** Handle the nonce-protected template form and redirect after mutations. */
class PublishPress_Taxonomies_Template_Form
{
    /** Parse only sanitized scalar values, including malformed nested submissions. */
    private static function request()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Called only after handle() verifies the form nonce.
        $create = isset($_POST['taxonomy_template']) ? sanitize_key(sanitize_text_field(wp_unslash($_POST['taxonomy_template']))) : '';
        $import = isset($_POST['taxonomy_template_terms']) ? sanitize_key(sanitize_text_field(wp_unslash($_POST['taxonomy_template_terms']))) : '';
        $post_types = isset($_POST['post_types']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['post_types'])) : [];
        $descriptions = isset($_POST['template_descriptions']) ? array_map('sanitize_textarea_field', (array) wp_unslash($_POST['template_descriptions'])) : [];
        $visibility = isset($_POST['template_visibility']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['template_visibility'])) : [];
        $counts = isset($_POST['template_term_count']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['template_term_count'])) : [];
        $name = $import !== '' ? $import : $create;
        return [
            'name' => $name,
            'existing' => $import !== '',
            'post_types' => array_values(array_filter(array_map('sanitize_key', $post_types))),
            'description' => $descriptions[$name] ?? '',
            'visibility' => $visibility[$name] ?? 'public',
            'include_terms' => $import !== '' || isset($_POST['template_terms'][$name]),
            'term_count' => $counts[$name] ?? null,
        ];
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /** Perform the selected operation after permission and nonce validation. */
    public static function handle()
    {
        if (!current_user_can('simple_tags') || !current_user_can('manage_categories')) {
            wp_die(esc_html__('You do not have permission to add taxonomies.', 'simple-tags'), '', ['response' => 403]);
        }
        check_admin_referer('taxopress_add_taxonomy_template');
        $request = self::request();
        $result = $request['existing']
            ? PublishPress_Taxonomies_Template_Import::start($request['name'], ['term_count' => $request['term_count']])
            : PublishPress_Taxonomies_Templates::create($request['name'], $request['post_types'], $request['description'], $request['visibility'], ['import_terms' => $request['include_terms'], 'term_count' => $request['term_count']]);
        self::redirect($request, $result);
    }

    /** Keep result messages fixed and retain the selected post types after redirect. */
    private static function redirect($request, $result)
    {
        $code = $request['existing'] ? 'import_queued' : 'added';
        if (is_wp_error($result)) {
            $code = $result->get_error_code();
        }
        wp_safe_redirect(add_query_arg([
            'page' => 'st_taxonomies',
            'templates' => 1,
            'template_result' => $code,
            'template_setup' => is_wp_error($result) && $code !== 'import_start_failed' ? 1 : 0,
            'taxonomy_template' => $request['name'],
            'template_import' => $request['include_terms'] && !is_wp_error($result) ? 1 : 0,
            'template_import_nonce' => $request['include_terms'] && !is_wp_error($result) ? wp_create_nonce('taxopress_start_template_import_' . $request['name']) : false,
            'post_types' => $request['post_types'],
        ], admin_url('admin.php')) . '#template-' . $request['name']);
        exit;
    }
}
