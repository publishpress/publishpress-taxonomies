<?php

defined('ABSPATH') || exit;

/** Import bundled terms in resumable batches owned by the current user. */
class PublishPress_Taxonomies_Template_Import
{
    /** Each user can resume their own import without exposing another user's job. */
    private static function key($taxonomy)
    {
        // Keep the stored key prefix so imports started before the rename can resume.
        return 'taxopress_template_import_' . get_current_user_id() . '_' . $taxonomy;
    }

    /** Check capabilities, the feature switch, and ownership of the taxonomy definition. */
    private static function authorize($taxonomy)
    {
        return PublishPress_Taxonomies_Template_Store::authorize_import($taxonomy);
    }

    /** Start a new import, or preserve an unfinished import so it can resume. */
    public static function start($taxonomy, $options = [])
    {
        $allowed = self::authorize($taxonomy);
        if (is_wp_error($allowed)) {
            return $allowed;
        }
        $terms = PublishPress_Taxonomies_Template_Data::terms($taxonomy);
        if (is_wp_error($terms)) {
            return $terms;
        }
        $count = PublishPress_Taxonomies_Template_Data::term_count($taxonomy, $options['term_count'] ?? null);
        if (is_wp_error($count)) {
            return $count;
        }
        $options['term_count'] = $count;
        $key = self::lock_key($taxonomy);
        if (!PublishPress_Taxonomies_Template_Lock::acquire($key)) {
            return new WP_Error('import_busy', __('An import request is already running. Please wait a moment.', 'simple-tags'));
        }
        try {
            return self::queue($taxonomy, $options);
        } finally {
            PublishPress_Taxonomies_Template_Lock::release($key);
        }
    }

    /** Store the initial checkpoint while holding the same lock used by batches. */
    private static function queue($taxonomy, $options)
    {
        $catalog = PublishPress_Taxonomies_Template_Data::catalog();
        $job = get_transient(self::key($taxonomy));
        if (empty($options['restart']) && is_array($job) && $job['version'] === $catalog[$taxonomy]['sha256'] && $job['cursor'] < $job['total']) {
            return true;
        }
        $job = [
            'version' => $catalog[$taxonomy]['sha256'],
            'total' => $options['term_count'],
            'cursor' => 0,
            'created' => 0,
            'existing' => 0,
            'parents' => [],
            'error' => '',
        ];
        if (!set_transient(self::key($taxonomy), $job, DAY_IN_SECONDS)) {
            return new WP_Error('import_save_failed', __('The import could not be started. Please try again.', 'simple-tags'));
        }
        return true;
    }

    /** Return only progress and counts; source IDs and stored term IDs stay on the server. */
    public static function status($taxonomy)
    {
        $job = get_transient(self::key($taxonomy));
        $catalog = PublishPress_Taxonomies_Template_Data::catalog();
        if (!is_array($job) || $job['version'] !== ($catalog[$taxonomy]['sha256'] ?? '')) {
            return null;
        }
        $complete = $job['cursor'] >= $job['total'];
        /* translators: 1: number of terms added, 2: number of existing terms kept. */
        $message = sprintf(__('Terms added: %1$d. Already present: %2$d.', 'simple-tags'), $job['created'], $job['existing']);
        if (!$complete) {
            /* translators: 1: terms processed, 2: total terms in the list. */
            $message = sprintf(__('Importing terms: %1$d of %2$d processed.', 'simple-tags'), $job['cursor'], $job['total']);
        }
        return [
            'processed' => $job['cursor'],
            'total' => $job['total'],
            'created' => $job['created'],
            'existing' => $job['existing'],
            'complete' => $complete,
            'error' => $job['error'],
            'message' => $message,
        ];
    }

    /** Reuse a matching term without replacing names, descriptions, or assignments. */
    private static function insert($term, $taxonomy, $parent)
    {
        $result = wp_insert_term($term['name'], $taxonomy, ['parent' => $parent]);
        if (!is_wp_error($result)) {
            return ['id' => (int) $result['term_id'], 'created' => true];
        }
        if ('term_exists' !== $result->get_error_code()) {
            return $result;
        }
        $existing = get_term((int) $result->get_error_data('term_exists'), $taxonomy);
        if (!$existing || is_wp_error($existing) || (int) $existing->parent !== $parent || wp_specialchars_decode($existing->name, ENT_QUOTES) !== $term['name']) {
            /* translators: %s: the term that conflicts with an existing term. */
            return new WP_Error('term_conflict', sprintf(__('The term "%s" conflicts with an existing term. Resolve the conflict, then resume the import.', 'simple-tags'), $term['name']));
        }
        return ['id' => (int) $existing->term_id, 'created' => false];
    }

    /** Process parents before children and stop at a failed term so a retry is safe. */
    private static function process(&$job, $terms, $taxonomy)
    {
        $deadline = microtime(true) + 8;
        $limit = min($job['cursor'] + 50, $job['total']);
        $job['error'] = '';
        while ($job['cursor'] < $limit) {
            $term = $terms[$job['cursor']];
            $parent = $term['parent'] === '' ? 0 : ($job['parents'][$term['parent']] ?? null);
            if (null === $parent) {
                $job['error'] = __('A parent term is missing. Please start the import again.', 'simple-tags');
                break;
            }
            $result = self::insert($term, $taxonomy, $parent);
            if (is_wp_error($result)) {
                /* translators: 1: failed term, 2: terms processed, 3: total terms, 4: reason for the failure. */
                $job['error'] = sprintf(__('Import paused at "%1$s" after %2$d of %3$d terms: %4$s Terms already imported have been kept.', 'simple-tags'), $term['name'], $job['cursor'], $job['total'], wp_strip_all_tags($result->get_error_message()));
                break;
            }
            $job['parents'][$term['id']] = $result['id'];
            $job[$result['created'] ? 'created' : 'existing']++;
            $job['cursor']++;
            if (microtime(true) >= $deadline) {
                break;
            }
        }
    }

    /** Serialize imports into the same taxonomy, even when different users run them. */
    private static function lock_key($taxonomy)
    {
        // Older and newer requests must share the same lease during an update.
        return 'taxopress_template_terms_' . $taxonomy . '_lock';
    }

    /** Import one batch, preserving the caller's term-counting state. */
    public static function batch($taxonomy)
    {
        $allowed = self::authorize($taxonomy);
        if (is_wp_error($allowed)) {
            return $allowed;
        }
        $terms = PublishPress_Taxonomies_Template_Data::terms($taxonomy);
        if (is_wp_error($terms)) {
            return $terms;
        }
        if (!PublishPress_Taxonomies_Template_Lock::acquire(self::lock_key($taxonomy))) {
            return new WP_Error('import_busy', __('An import request is already running. Please wait a moment.', 'simple-tags'));
        }
        $deferred = wp_defer_term_counting();
        try {
            return self::run($taxonomy, $terms);
        } finally {
            wp_defer_term_counting($deferred);
            PublishPress_Taxonomies_Template_Lock::release(self::lock_key($taxonomy));
        }
    }

    /** Read the latest checkpoint only after acquiring the lock. */
    private static function run($taxonomy, $terms)
    {
        $job = get_transient(self::key($taxonomy));
        $catalog = PublishPress_Taxonomies_Template_Data::catalog();
        if (!is_array($job) || $job['version'] !== $catalog[$taxonomy]['sha256']) {
            return new WP_Error('import_expired', __('This import has expired or its term list has changed. Choose Import Terms to start again.', 'simple-tags'));
        }
        if ($job['cursor'] >= $job['total']) {
            return self::status($taxonomy);
        }
        wp_defer_term_counting(true);
        self::process($job, $terms, $taxonomy);
        if (!PublishPress_Taxonomies_Template_Lock::owns(self::lock_key($taxonomy))) {
            return new WP_Error('import_busy', __('Another request has resumed this import. Please wait a moment.', 'simple-tags'));
        }
        if (!set_transient(self::key($taxonomy), $job, DAY_IN_SECONDS)) {
            return new WP_Error('import_save_failed', __('Import progress could not be saved. Terms already added have been kept. Please try again.', 'simple-tags'));
        }
        return self::status($taxonomy);
    }

    /** Only authenticated, authorized requests with a valid nonce can import a batch. */
    public static function ajax()
    {
        check_ajax_referer('taxopress_import_template_terms', 'nonce');
        $taxonomy = isset($_POST['taxonomy']) ? sanitize_key(sanitize_text_field(wp_unslash($_POST['taxonomy']))) : '';
        $result = self::batch($taxonomy);
        if (is_wp_error($result)) {
            wp_send_json_error(['code' => $result->get_error_code(), 'message' => $result->get_error_message()], 'forbidden' === $result->get_error_code() ? 403 : 400);
        }
        wp_send_json_success($result);
    }
}
