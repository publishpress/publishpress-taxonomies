<?php

defined('ABSPATH') || exit;

/** Save template taxonomies through the existing taxonomy service. */
class PublishPress_Taxonomies_Template_Store
{
    /** Require the same capabilities for creating a taxonomy and populating it. */
    public static function permissions()
    {
        if (!current_user_can('simple_tags') || !current_user_can('manage_categories')) {
            return new WP_Error('forbidden', __('You do not have permission to add taxonomies or import terms.', 'simple-tags'));
        }
        if (1 !== (int) SimpleTags_Plugin::get_option_value('active_taxonomies')) {
            return new WP_Error('disabled', __('Enable Taxonomies before adding a template.', 'simple-tags'));
        }
        return true;
    }

    /** Validate template selection and avoid changing an existing taxonomy. */
    private static function validate($name, $visibility)
    {
        $allowed = self::permissions();
        if (is_wp_error($allowed)) {
            return $allowed;
        }
        if (!is_string($name) || !isset(PublishPress_Taxonomies_Templates::templates()[$name])) {
            return new WP_Error('invalid_template', __('Choose a taxonomy template.', 'simple-tags'));
        }
        if (PublishPress_Taxonomies_Templates::exists($name)) {
            return new WP_Error('already_exists', __('A taxonomy with this slug already exists. Your existing taxonomy has not been changed.', 'simple-tags'));
        }
        if (!in_array($visibility, ['public', 'private'], true)) {
            return new WP_Error('invalid_visibility', __('Choose Public or Private for the taxonomy visibility.', 'simple-tags'));
        }
        return true;
    }

    /** Only attach templates to post types the current user can edit. */
    private static function post_types($post_types)
    {
        if (!is_array($post_types) || empty($post_types)) {
            return new WP_Error('invalid_post_types', __('Select at least one post type.', 'simple-tags'));
        }
        foreach ($post_types as $post_type) {
            $type = is_string($post_type) ? get_post_type_object($post_type) : null;
            if (!$type || !$type->show_ui || !current_user_can($type->cap->edit_posts)) {
                return new WP_Error('invalid_post_types', __('Choose post types you have permission to edit.', 'simple-tags'));
            }
        }
        return true;
    }

    /** Keep optional descriptions and visibility independent of term import. */
    private static function definition($name, $description, $visibility)
    {
        $public = 'public' === $visibility ? 1 : 0;
        return array_merge(PublishPress_Taxonomies_Templates::templates()[$name], [
            'name' => $name,
            'description' => is_string($description) ? sanitize_textarea_field($description) : '',
            'public' => $public,
            'publicly_queryable' => $public,
            'show_ui' => 1,
            'show_in_menu' => 1,
            'show_in_nav_menus' => $public,
            'show_admin_column' => 1,
            'show_in_rest' => $public,
            'show_in_quick_edit' => 1,
            'query_var' => $public,
            'query_var_slug' => '',
            'rewrite' => $public,
            'rewrite_slug' => str_replace('_', '-', $name),
            'rewrite_withfront' => 1,
            'rest_base' => '',
            'rest_controller_class' => '',
            'meta_box_cb' => '',
            'default_term' => '',
        ]);
    }

    /** Persist the definition without putting the bundled term list into settings. */
    private static function save($name, $post_types, $description, $visibility)
    {
        $result = taxopress_update_taxonomy([
            'cpt_custom_tax' => self::definition($name, $description, $visibility),
            'cpt_tax_labels' => [],
            'cpt_post_types' => array_values(array_unique($post_types)),
            'cpt_tax_status' => 'new',
        ]);
        $saved = taxopress_get_taxonomy_data();
        if ('add_success' !== $result || !isset($saved[$name])) {
            return new WP_Error('save_failed', __('The taxonomy could not be added. Please try again.', 'simple-tags'));
        }
        return $name;
    }

    /** Validate everything before saving, then queue the optional term import. */
    public static function create($name, $post_types, $description, $visibility, $options)
    {
        $valid = self::validate($name, $visibility);
        if (is_wp_error($valid)) {
            return $valid;
        }
        $valid = self::post_types($post_types);
        if (is_wp_error($valid)) {
            return $valid;
        }
        $include_terms = $options['import_terms'] ?? true;
        if ($include_terms) {
            $count = PublishPress_Taxonomies_Template_Data::term_count($name, $options['term_count'] ?? null);
            if (is_wp_error($count)) {
                return $count;
            }
            $terms = PublishPress_Taxonomies_Template_Data::terms($name);
            if (is_wp_error($terms)) {
                return $terms;
            }
        }
        $result = self::save($name, $post_types, $description, $visibility);
        if (is_wp_error($result) || !$include_terms) {
            return $result;
        }
        if (is_wp_error(PublishPress_Taxonomies_Template_Import::start($name, ['term_count' => $count]))) {
            return new WP_Error('import_start_failed', __('The taxonomy was added, but its term import could not start. Choose Import Terms to try again.', 'simple-tags'));
        }
        return $name;
    }

    /** Import only into a managed, active taxonomy with the required term capability. */
    public static function authorize_import($taxonomy)
    {
        $allowed = self::permissions();
        if (is_wp_error($allowed)) {
            return $allowed;
        }
        $saved = taxopress_get_taxonomy_data();
        if (!is_string($taxonomy) || !isset(PublishPress_Taxonomies_Templates::templates()[$taxonomy], $saved[$taxonomy]) || in_array($taxonomy, (array) taxopress_get_deactivated_taxonomy_data(), true)) {
            return new WP_Error('unavailable_taxonomy', __('Enable this taxonomy in Taxonomies before importing its terms.', 'simple-tags'));
        }
        return self::prepare_import($taxonomy, $saved[$taxonomy]);
    }

    /** Register newly saved definitions and validate the destination's term settings. */
    private static function prepare_import($taxonomy, $definition)
    {
        if (!taxonomy_exists($taxonomy)) {
            $registered = taxopress_register_single_taxonomy($definition);
            if (is_wp_error($registered)) {
                return $registered;
            }
        }
        $object = get_taxonomy($taxonomy);
        if (!$object || !current_user_can($object->cap->manage_terms)) {
            return new WP_Error('forbidden', __('You do not have permission to import terms into this taxonomy.', 'simple-tags'));
        }
        $catalog = PublishPress_Taxonomies_Template_Data::catalog();
        if (!empty($catalog[$taxonomy]['has_parents']) && !$object->hierarchical) {
            return new WP_Error('hierarchy_required', __('This term list includes parent and child terms. Enable Hierarchical in the taxonomy settings before importing.', 'simple-tags'));
        }
        return true;
    }
}
