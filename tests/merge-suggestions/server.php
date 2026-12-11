<?php

// Isolated checks for suggestion names consumed as text by the merge UI.
define('ABSPATH', __DIR__);

class WP_Term
{
    public $term_id;
    public $name;
    public $slug;
    public $count = 1;

    public function __construct($id, $name, $slug)
    {
        $this->term_id = $id;
        $this->name = $name;
        $this->slug = $slug;
    }
}

class SimpleTags_Plugin
{
    public static $show_slug = 0;

    public static function get_option_value($name)
    {
        return self::$show_slug;
    }
}

function get_bloginfo($name) { return 'UTF-8'; }
function esc_html__($text, $domain) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function sanitize_text_field($text) { return strip_tags($text); }
function sanitize_title($text) { return $text; }
function is_wp_error($value) { return false; }
function get_terms($args)
{
    $terms = $GLOBALS['test_terms'];
    if (isset($args['name'])) {
        $terms = array_values(array_filter($terms, static function ($term) use ($args) {
            return html_entity_decode($term->name, ENT_QUOTES, 'UTF-8') === $args['name'];
        }));
    }
    return $terms;
}
function get_term_by($field, $value, $taxonomy)
{
    foreach ($GLOBALS['test_terms'] as $term) {
        if ($term->slug === $value) {
            return $term;
        }
    }
    return false;
}

$wpdb = new class {
    public $terms = 'wp_terms';
    public $term_taxonomy = 'wp_term_taxonomy';
    public $results = [];
    public function prepare($query, $taxonomy) { return $query; }
    public function get_results($query) { return array_map(static function ($row) { return clone $row; }, $this->results); }
};

require dirname(__DIR__, 2) . '/inc/class.admin.manage.php';
$checks = 0;
function check($condition, $message)
{
    $GLOBALS['checks']++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$resolver = new ReflectionMethod(SimpleTags_Admin_Manage::class, 'getExistingMergeTerm');
foreach ([0, 1] as $show_slug) {
    SimpleTags_Plugin::$show_slug = $show_slug;
    foreach ([
        'Cats &amp; Dogs',
        'Cats &amp;amp; Dogs',
        'Cats &quot;quoted&quot; Dogs',
        'WFPROOF " autofocus onfocus="alert(1)" x=',
        'Cats 日本語',
    ] as $stored_name) {
        $original = new WP_Term(7, $stored_name, 'first');
        $other = new WP_Term(8, $stored_name . ' News', 'second');
        $GLOBALS['test_terms'] = [$original, $other];
        $expected = html_entity_decode($stored_name, ENT_QUOTES, 'UTF-8');
        $suffix = $show_slug ? ' (first)' : '';
        $different = SimpleTags_Admin_Manage::getDifferentNameMergeSuggestions();
        check(count($different) === 1, 'Similar names still produce a suggestion');
        check($different[0]['term1'] === $expected . $suffix, 'Different-name label decodes exactly once');
        check($different[0]['term2'] === $expected . ' News' . ($show_slug ? ' (second)' : ''), 'Second name decodes exactly once');
        check($original->name === $stored_name, 'Stored term objects are not modified');
        $used_ids = [];
        $identities = [];
        $resolved = $resolver->invokeArgs(null, ['post_tag', $different[0]['term1'], $identities, &$used_ids]);
        check($resolved === $original, 'Suggested label resolves back to the original term with either slug setting');

        $wpdb->results = [(object) ['name' => $stored_name, 'terms' => $stored_name . ' (first), ' . $stored_name . ' (second)', 'count' => 2]];
        $same = SimpleTags_Admin_Manage::getSameNameMergeSuggestions();
        check($same[0]->name === $expected && $same[0]->count === 2, 'Same-name label decodes once without changing counts');
        $expected_terms = $show_slug ? $expected . ' (first), ' . $expected . ' (second)' : preg_replace('/\s*\([^)]+\)/', '', $expected . ' (first), ' . $expected . ' (second)');
        check($same[0]->terms === $expected_terms, 'Same-name merge data retains the existing slug setting');
        check($wpdb->results[0]->name === $stored_name, 'Database fixture remains unchanged');
    }
}
echo $checks . " server suggestion compatibility checks passed.\n";
