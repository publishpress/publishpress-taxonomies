<?php

/** Isolated Terms Display query regression checks; no live WordPress or database writes. */
define('ABSPATH', __DIR__);
class WP_Error {}
class SimpleTags_Plugin
{
    public static function get_option_value($name) { return $GLOBALS['hidden_enabled']; }
    public static function get_option()
    {
        return ['cloud_selectionby' => 'count', 'cloud_selection' => 'desc', 'cloud_orderby' => 'random', 'cloud_order' => 'asc', 'cloud_format' => 'flat', 'cloud_xformat' => '%tag_name%', 'cloud_limit_qty' => 20, 'cloud_notagstext' => 'No tags', 'cloud_title' => '', 'cloud_max_color' => '#000000', 'cloud_min_color' => '#353535', 'cloud_max_size' => 12, 'cloud_min_size' => 12, 'cloud_unit' => 'pt', 'cloud_taxonomy' => 'post_tag', 'cloud_parent_term' => 'all', 'cloud_display_mode' => 'parents_and_sub', 'cloud_adv_usage' => ''];
    }
}
class SimpleTags_Client
{
    public static function get_rel_attribut() { return ''; }
    public static function sanitize_title_header($header) { return ''; }
    public static function format_internal_tag($format, $term, ...$args) { return $term; }
    public static function output_content($class, $format, $title, $terms, ...$args) { return $terms; }
    public static function random_array(&$values) { $keys = array_keys($values); shuffle($keys); $values = array_replace(array_flip($keys), $values); }
}
function __($text, ...$args) { return $text; }
function get_option($name, $default = false) { return $default; }
function get_cat_ID($name) { return 0; }
function taxonomy_exists($taxonomy) { return in_array($taxonomy, ['post_tag', 'category'], true); }
function taxopress_sanitize_text_field($text) { return $text; }
function remove_accents($text) { return $text; }
function get_term_by($field, $value, $taxonomy)
{
    foreach ($GLOBALS['fixture_terms'] as $term) { if ($term->taxonomy === $taxonomy && $term->$field === $value) { return $term; } }
    return false;
}
function wp_list_pluck($items, $field) { return array_column($items, $field); }
function wp_parse_args($args, $defaults = []) { if (is_string($args)) { parse_str($args, $args); } return array_merge($defaults, (array) $args); }
function wp_parse_id_list($ids) { return array_values(array_unique(array_map('intval', is_array($ids) ? $ids : preg_split('/[\s,]+/', $ids)))); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function is_taxonomy_hierarchical($taxonomy) { return $taxonomy !== 'post_tag'; }
function get_transient($name) { return $GLOBALS['hidden']; }
function maybe_serialize($value) { return serialize($value); }
function wp_cache_get($key, $group) { return $GLOBALS['display_cache'][$group][$key] ?? false; }
function wp_cache_set($key, $value, $group) { $GLOBALS['display_cache'][$group][$key] = $value; }
function add_filter($name, $callback, $priority = 10, $accepted = 1) { $GLOBALS['filters'][$name][$priority][] = [$callback, $accepted]; }
function remove_filter($name, $callback, $priority = 10)
{
    $GLOBALS['filters'][$name][$priority] = array_values(array_filter($GLOBALS['filters'][$name][$priority] ?? [], static function ($entry) use ($callback) { return $entry[0] !== $callback; }));
}
function apply_filters($name, $value, ...$args)
{
    $priorities = $GLOBALS['filters'][$name] ?? [];
    ksort($priorities);
    foreach ($priorities as $entries) {
        foreach ($entries as [$callback, $accepted]) { $value = $callback(...array_slice([$value, ...$args], 0, $accepted)); }
    }
    return $value;
}
function get_posts($args)
{
    $GLOBALS['post_queries'][] = $args;
    return array_slice($GLOBALS['recent_posts'], ($args['paged'] - 1) * $args['posts_per_page'], $args['posts_per_page']);
}
function get_terms($args)
{
    $args = array_merge(['hide_empty' => true, 'number' => 0, 'orderby' => 'name', 'order' => 'ASC', 'fields' => 'all'], $args);
    $clauses = apply_filters('terms_clauses', ['where' => 'taxonomy scope'], [$args['taxonomy']], $args);
    $GLOBALS['queries'][] = [$args, $clauses];
    if ($GLOBALS['throw_query']) { throw new RuntimeException('Query failed'); }
    if ($GLOBALS['error_query']) { return new WP_Error(); }
    // Query caches include SQL predicates, just as WordPress does. They must not freeze a random sample.
    $key = md5(serialize([$args, $clauses]));
    if (($args['cache_results'] ?? true) && isset($GLOBALS['query_cache'][$key])) { return $GLOBALS['query_cache'][$key]; }
    $terms = array_values(array_filter($GLOBALS['fixture_terms'], static function ($term) use ($args, $clauses) {
        if ($term->taxonomy !== $args['taxonomy']) { return false; }
        if (!empty($args['include'])) {
            if (!in_array($term->term_id, wp_parse_id_list($args['include']), true)) { return false; }
        } elseif (in_array($term->term_id, wp_parse_id_list($args['exclude'] ?? []), true)) { return false; }
        if (isset($args['parent']) && $term->parent !== $args['parent']) { return false; }
        if ($args['hide_empty'] && !$term->count) { return false; }
        if (preg_match('/tt.count >= (\d+)/', $clauses['where'], $match) && $term->count < (int) $match[1]) { return false; }
        if (isset($args['object_ids']) && !array_intersect($term->objects, $args['object_ids'])) { return false; }
        return true;
    }));
    if ($args['orderby'] === 'include') {
        $positions = array_flip($args['include']);
        usort($terms, static function ($a, $b) use ($positions) { return $positions[$a->term_id] <=> $positions[$b->term_id]; });
    } elseif ($args['orderby'] !== 'none') {
        $column = in_array($args['orderby'], ['count', 'term_id', 'slug'], true) ? $args['orderby'] : 'name';
        usort($terms, static function ($a, $b) use ($column) { return $a->$column <=> $b->$column; });
    }
    if (strtolower($args['order']) === 'desc' && $args['orderby'] !== 'none') { $terms = array_reverse($terms); }
    if ($args['number'] > 0) { $terms = array_slice($terms, 0, $args['number']); }
    if ($args['fields'] === 'ids') { $terms = array_column($terms, 'term_id'); }
    if ($args['fields'] === 'id=>name') { $terms = array_column($terms, 'name', 'term_id'); }
    if ($args['cache_results'] ?? true) { $GLOBALS['query_cache'][$key] = $terms; }
    return $terms;
}
$wpdb = new class {
    public function prepare($sql, $value) { return str_replace('%d', (string) (int) $value, $sql); }
};
require dirname(__DIR__, 2) . '/inc/class.client.tagcloud.php';
$checks = 0;
function check($value, $message) { $GLOBALS['checks']++; if (!$value) { throw new RuntimeException($message); } }
function reset_fixture()
{
    foreach (['fixture_terms', 'queries', 'display_cache', 'query_cache', 'filters', 'hidden', 'recent_posts', 'post_queries'] as $key) { $GLOBALS[$key] = []; }
    $GLOBALS['hidden_enabled'] = true;
    $GLOBALS['throw_query'] = $GLOBALS['error_query'] = false;
}
function term($id, $count = 1, $parent = 0, $taxonomy = 'post_tag', $name = null, $objects = [])
{
    return (object) ['term_id' => $id, 'name' => $name ?? sprintf('Term %04d', $id), 'slug' => 'term-' . $id, 'count' => $count, 'parent' => $parent, 'taxonomy' => $taxonomy, 'objects' => $objects];
}
function selected($args = [], $post_type = '')
{
    return SimpleTags_Client_TagCloud::getTags(array_merge(['taxonomy' => 'post_tag', 'max' => 25, 'orderby' => 'random', 'order' => 'desc', 'min_usage' => 1], $args), 'post_tag', $post_type);
}
function ids($terms) { return array_column($terms, 'term_id'); }
function count_filters() { return count($GLOBALS['filters']['terms_clauses'][10] ?? []); }

reset_fixture();
for ($id = 1; $id <= 1700; $id++) { $GLOBALS['fixture_terms'][] = term($id, $id > 1675 ? 0 : 1); }
mt_srand(7103);
$samples = $seen = [];
for ($pass = 0; $pass < 30; $pass++) {
    $terms = selected();
    check(count($terms) === 25 && count(array_unique(ids($terms))) === 25, 'Random selects 25 unique eligible terms');
    check(!array_filter($terms, static function ($term) { return $term->count < 1; }), 'Minimum usage excludes unused terms before sampling');
    $samples[] = ids($terms);
    $seen = array_unique(array_merge($seen, ids($terms)));
}
check(count(array_unique(array_map('serialize', $samples))) > 1, 'Cached candidate queries still yield new random samples');
check(count($seen) > 25 && min($seen) < 100 && max($seen) > 1500, 'Sampling reaches beyond an alphabetically limited subset');
check(count_filters() === 0, 'Count filter removed after successful queries');
check($GLOBALS['queries'][0][0]['fields'] === 'ids' && $GLOBALS['queries'][0][0]['number'] === 0, 'Random candidate query retrieves unbounded IDs');
check(count($GLOBALS['queries'][1][0]['include']) === 25 && $GLOBALS['queries'][1][0]['orderby'] === 'include', 'Only sampled IDs are hydrated in their sampled order');
check(count($GLOBALS['query_cache']) === 1, 'Only the stable eligible pool is query-cached, not every random include list');

reset_fixture();
$GLOBALS['fixture_terms'] = [term(1, 0), term(2, 4), term(3, 5)];
$ordered_args = ['taxonomy' => 'post_tag', 'max' => 25, 'orderby' => 'name', 'order' => 'asc', 'min_usage' => 1];
$old_key = md5(maybe_serialize($ordered_args) . 'post_tag');
$GLOBALS['display_cache']['simple-tags']['st_get_tags'] = [$old_key => [term(1, 0)]];
check(ids(selected(['orderby' => 'name', 'order' => 'asc'])) === [2, 3], 'Old cached selections cannot bypass corrected eligibility');
$query_count = count($GLOBALS['queries']);
check(ids(selected(['orderby' => 'name', 'order' => 'asc'])) === [2, 3] && count($GLOBALS['queries']) === $query_count, 'Non-random displays retain their existing final-result cache');
$random_args = ['taxonomy' => 'post_tag', 'max' => 25, 'orderby' => 'random', 'order' => 'desc', 'min_usage' => 1];
$random_key = md5('eligible-v1:' . maybe_serialize($random_args) . 'post_tag');
$GLOBALS['display_cache']['simple-tags']['st_get_tags'] = [$random_key => [term(1, 0)]];
check(count(selected()) === 2, 'Random selection ignores even an existing final-result cache entry');
check($GLOBALS['display_cache']['simple-tags']['st_get_tags'][$random_key][0]->term_id === 1, 'Random draws do not write a frozen sample to the final-result cache');

reset_fixture();
foreach ([term(1, 0), term(2, 1), term(3, 3), term(4, 7), term(5, 9), term(6, 2)] as $term) { $GLOBALS['fixture_terms'][] = $term; }
check(ids(selected(['orderby' => 'name', 'order' => 'asc', 'max' => 2, 'min_usage' => 3])) === [3, 4], 'Thresholds above one apply before ordered LIMIT');
check(ids(selected(['orderby' => 'count', 'order' => 'desc', 'max' => 2, 'min_usage' => 3])) === [5, 4], 'Descending count selection survives hydration');
check(count(selected(['max' => 25, 'min_usage' => 3])) === 3, 'Fewer eligible terms returns all eligible terms');
check(count(selected(['max' => 0, 'min_usage' => 0])) === 6, 'Zero maximum means unlimited, including unused terms when permitted');
check(count(selected(['max' => 5, 'min_usage' => 10])) === 0, 'Empty eligible pool never becomes an unrestricted include query');
$GLOBALS['hidden'] = [2];
check(ids(selected(['hide_terms' => 1, 'max' => 2, 'orderby' => 'name', 'order' => 'asc'])) === [3, 4], 'Hidden terms are excluded before limiting the result');
check(ids(selected(['hide_terms' => 0, 'orderby' => 'name', 'order' => 'asc', 'exclude_terms' => 'term 0002, TERM 0003', 'max' => 2])) === [4, 5], 'Name exclusions apply before the maximum, using existing case-insensitive matching');

reset_fixture();
$GLOBALS['fixture_terms'] = [term(1, 0, 0, 'category'), term(2, 1, 0, 'category'), term(3, 0, 1, 'category'), term(4, 4, 1, 'category'), term(5, 5, 1, 'category'), term(6, 6, 2, 'category'), term(7, 7, 4, 'category'), term(8, 1)];
$base = ['taxonomy' => 'category', 'orderby' => 'name', 'order' => 'asc', 'parent_term' => 'all', 'max' => 2];
check(ids(selected($base + ['display_mode' => 'parents_only'])) === [2], 'Parent-only mode respects exact count threshold');
check(ids(selected($base + ['display_mode' => 'sub_terms_only'])) === [4, 5], 'Unused children do not consume early per-parent limits');
check(count(selected(array_merge($base, ['display_mode' => 'sub_terms_only', 'max' => 20]))) === 3, 'All top-level families contribute immediate children');
check(ids(selected(array_merge($base, ['parent_term' => 1, 'display_mode' => 'parents_and_sub']))) === [4, 5], 'Specific family excludes its unused parent and preserves the child pool');
check(ids(selected(array_merge($base, ['parent_term' => 4, 'display_mode' => 'sub_terms_only']))) === [7], 'Specific-parent mode selects its direct children');
check(!selected(array_merge($base, ['parent_term' => 99, 'display_mode' => 'sub_terms_only'])), 'Empty hierarchy does not query unrelated terms');
$GLOBALS['hidden'] = [4];
check(ids(selected(array_merge($base, ['parent_term' => 1, 'display_mode' => 'parents_and_sub', 'hide_terms' => 1]))) === [5], 'Hidden terms stay excluded when hierarchy supplies an include list');

reset_fixture();
$GLOBALS['recent_posts'] = range(1, 105);
$GLOBALS['fixture_terms'] = [term(1, 1, 0, 'category', null, [1]), term(2, 7, 0, 'category', null, [101]), term(3, 8, 0, 'category', null, [300]), term(4, 9, 2, 'category', null, [105]), term(5, 0, 2, 'category', null, [102])];
check(ids(selected(['taxonomy' => 'category', 'parent_term' => 2, 'display_mode' => 'parents_and_sub', 'limit_days' => 7, 'min_usage' => 2, 'orderby' => 'count', 'order' => 'desc'], 'book')) === [4, 2], 'Timeframe preserves hierarchy, minimum, and ordering');
check(count($GLOBALS['post_queries']) === 2 && $GLOBALS['post_queries'][0]['post_type'] === 'book', 'Timeframe paginates all published post IDs in the requested type');
$GLOBALS['recent_posts'] = [];
check(!selected(['limit_days' => 7]), 'Empty timeframe returns no terms');

reset_fixture();
$GLOBALS['fixture_terms'] = [term(1, 0), term(2, 3)];
$nested_count = null;
$nest = static function ($clauses, $taxonomies, $args) use (&$nested_count) {
    if (isset($args['taxopress_cloud_min_usage'])) { $nested_count = count(get_terms(['taxonomy' => 'post_tag', 'hide_empty' => false])); }
    return $clauses;
};
add_filter('terms_clauses', $nest, 5, 3);
selected();
check($nested_count === 2, 'Minimum predicate does not affect unrelated nested term queries');
check(count_filters() === 0, 'Only the temporary filter is removed');
check(count($GLOBALS['filters']['terms_clauses'][5]) === 1, 'An existing callback remains registered');
remove_filter('terms_clauses', $nest, 5);
$GLOBALS['throw_query'] = true;
try { selected(); check(false, 'Exception should propagate'); } catch (RuntimeException $error) { check($error->getMessage() === 'Query failed', 'Query exception propagates'); }
check(count_filters() === 0, 'Temporary count filter removed when a query throws');
$GLOBALS['throw_query'] = false;
$GLOBALS['error_query'] = true;
check(!selected() && count_filters() === 0, 'WP_Error becomes an empty result without leaked filters');

// Exercise public rendering modes, including the parent/child branch that formerly queried twice.
reset_fixture();
$GLOBALS['fixture_terms'] = [term(1, 3, 0, 'post_tag', 'Alpha'), term(2, 4, 0, 'post_tag', 'Beta'), term(3, 5, 0, 'post_tag', 'Gamma'), term(4, 0, 0, 'post_tag', 'Unused')];
$display = ['max' => 1, 'orderby' => 'name', 'order' => 'asc', 'min_usage' => 1];
check(ids(SimpleTags_Client_TagCloud::extendedTagCloud(http_build_query($display))) === [1], 'Automatic renderer uses the eligible selection');
check(ids(SimpleTags_Client_TagCloud::extendedTagCloud(http_build_query($display + ['term_selection_mode' => 'custom', 'include_terms' => 'Gamma, Unused']))) === [3], 'Custom renderer retains explicit terms and minimum filtering');
check(ids(SimpleTags_Client_TagCloud::extendedTagCloud(http_build_query($display + ['term_selection_mode' => 'combined', 'include_terms' => 'Gamma']))) === [1, 3], 'Combined renderer still appends explicit terms beyond the automatic maximum');
reset_fixture();
for ($id = 1; $id <= 60; $id++) { $GLOBALS['fixture_terms'][] = term($id, 2, $id > 2 ? 1 : 0, 'category'); }
$rendered = SimpleTags_Client_TagCloud::extendedTagCloud(http_build_query(['taxonomy' => 'category', 'format' => 'parent/child', 'display_mode' => 'parents_and_sub', 'max' => 5, 'orderby' => 'random', 'min_usage' => 1]));
check(count($rendered) === 5 && count($GLOBALS['queries']) === 2, 'Parent/child renderer reuses one random sample and its term metadata');
echo $checks . " Terms Display selection checks passed.\n";
