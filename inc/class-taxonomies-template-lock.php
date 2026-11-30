<?php

defined('ABSPATH') || exit;

/** Protect import checkpoints across overlapping requests and expired leases. */
class PublishPress_Taxonomies_Template_Lock
{
    private static $tokens = [];

    /** Acquire an option-backed lease without replacing another active request. */
    public static function acquire($key)
    {
        $existing = get_option($key, false);
        if (false !== $existing) {
            if ((int) $existing >= time() - 90) {
                return false;
            }
            self::remove($key, (string) $existing);
        }
        $token = time() . ':' . wp_generate_uuid4();
        if (!self::insert($key, $token)) {
            return false;
        }
        self::$tokens[$key] = $token;
        return true;
    }

    /** add_option() can upsert a racing option; INSERT IGNORE cannot replace its owner. */
    private static function insert($key, $token)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lease creation; option caches are invalidated immediately below.
        $inserted = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $wpdb->options (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $key, $token));
        if (1 !== $inserted) {
            return false;
        }
        wp_cache_delete($key, 'options');
        wp_cache_delete('notoptions', 'options');
        return true;
    }

    /** Re-read the lease so an expired request cannot overwrite a newer checkpoint. */
    public static function owns($key)
    {
        wp_cache_delete($key, 'options');
        return isset(self::$tokens[$key]) && get_option($key, false) === self::$tokens[$key];
    }

    /** Release only this request's token, including when another request took over. */
    public static function release($key)
    {
        if (isset(self::$tokens[$key])) {
            self::remove($key, self::$tokens[$key]);
            unset(self::$tokens[$key]);
        }
    }

    /** Compare and delete atomically, then invalidate the normal option cache. */
    private static function remove($key, $token)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-delete prevents deleting a newer lease; the option cache is invalidated below.
        $deleted = $wpdb->delete($wpdb->options, ['option_name' => $key, 'option_value' => $token], ['%s', '%s']);
        if ($deleted) {
            wp_cache_delete($key, 'options');
        }
    }
}
