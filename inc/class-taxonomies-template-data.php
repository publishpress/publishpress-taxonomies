<?php

defined('ABSPATH') || exit;

/** Read the bundled, versioned term lists without downloading data at runtime. */
class PublishPress_Taxonomies_Template_Data
{
    /** Validate a requested list size before creating a taxonomy or import job. */
    public static function term_count($name, $value = null)
    {
        $maximum = self::catalog()[$name]['count'] ?? 0;
        if (!$maximum) {
            return new WP_Error('invalid_template', __('Choose a taxonomy template.', 'simple-tags'));
        }
        if (null === $value) {
            return $maximum;
        }
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[0-9]+$/D', (string) $value) || (float) $value < 1 || (float) $value > $maximum) {
            /* translators: %d: total terms available in the selected template. */
            return new WP_Error('invalid_term_count', sprintf(__('Choose a number of terms between 1 and %d.', 'simple-tags'), $maximum));
        }
        return (int) $value;
    }

    /** Show a bounded preview of the same parent-first list used by imports. */
    public static function preview($name)
    {
        $terms = self::terms($name);
        if (is_wp_error($terms)) {
            return [];
        }
        $paths = [];
        $preview = [];
        foreach (array_slice($terms, 0, 10) as $term) {
            $path = $paths[$term['parent']] ?? [];
            $path[] = $term['name'];
            $paths[$term['id']] = $path;
            $preview[] = ['name' => $term['name'], 'depth' => count($path) - 1, 'path' => implode(' › ', $path)];
        }
        return $preview;
    }

    /** Return the lightweight catalog used by the template cards. */
    public static function catalog()
    {
        static $catalog;
        if (null === $catalog) {
            $file = __DIR__ . '/taxonomy-template-data/catalog.json';
            $catalog = is_readable($file) ? wp_json_file_decode($file, ['associative' => true]) : [];
        }
        return is_array($catalog) ? $catalog : [];
    }

    /** Load a known dataset and verify that it matches its bundled catalog. */
    public static function terms($name)
    {
        $catalog = self::catalog();
        if (!is_string($name) || !isset($catalog[$name])) {
            return new WP_Error('invalid_template', __('Choose a taxonomy template.', 'simple-tags'));
        }
        $file = __DIR__ . '/taxonomy-template-data/' . $name . '.json';
        if (!is_readable($file) || hash_file('sha256', $file) !== $catalog[$name]['sha256']) {
            return new WP_Error('missing_template_terms', __('The term list is unavailable. Please reinstall the plugin and try again.', 'simple-tags'));
        }
        $data = wp_json_file_decode($file, ['associative' => true]);
        $terms = $data['terms'] ?? null;
        if (!is_array($terms) || count($terms) !== $catalog[$name]['count']) {
            return new WP_Error('invalid_template_terms', __('The term list could not be read. Please reinstall the plugin and try again.', 'simple-tags'));
        }
        return $terms;
    }
}
