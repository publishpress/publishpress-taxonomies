<?php
/** Standalone template/import regression checks. No database or network writes. */
define('ABSPATH', __DIR__);
define('DAY_IN_SECONDS', 86400);
define('STAGS_DIR', dirname(__DIR__, 2));
define('STAGS_URL', 'https://example.test/plugin');
error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) { throw new RuntimeException("$message at $file:$line"); });
class WP_Error
{
    public function __construct(private $code, private $message, private $data = null) {}
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data($code = '') { return $this->data; }
}
class SimpleTags_Plugin
{
    public static function get_option_value($name) { return $GLOBALS['enabled'] ? 1 : 0; }
}
function __($text, ...$args) { return $text; }
function _n($single, $plural, $number, ...$args) { return $number === 1 ? $single : $plural; }
function esc_html__($text, ...$args) { return htmlspecialchars($text, ENT_QUOTES); }
function esc_attr__($text, ...$args) { return htmlspecialchars($text, ENT_QUOTES); }
function esc_html_e($text, ...$args) { echo esc_html__($text); }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_attr($text) { return esc_html($text); }
function esc_textarea($text) { return esc_html($text); }
function esc_url($text) { return esc_html($text); }
function wp_json_file_decode($file, $args) { return json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function sanitize_key($value) { return strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $value)); }
function sanitize_text_field($value) { return is_scalar($value) ? strip_tags((string) $value) : ''; }
function sanitize_textarea_field($value) { return sanitize_text_field($value); }
function wp_unslash($value) { return $value; }
function wp_strip_all_tags($value) { return strip_tags($value); }
function wp_specialchars_decode($value, $flags) { return html_entity_decode($value, $flags); }
function wp_generate_uuid4() { return uniqid('fixture-', true); }
function wp_cache_delete(...$args) { return true; }
class FixtureDatabase
{
    public $options = 'options';
    public function prepare($query, ...$args) { return ['query' => $query, 'args' => $args]; }
    public function query($statement) {
        if (!str_starts_with($statement['query'], 'INSERT IGNORE')) { throw new RuntimeException('Unexpected fixture query'); }
        [$key, $token] = $statement['args'];
        if (isset($GLOBALS['options'][$key])) { return 0; }
        $GLOBALS['options'][$key] = $token;
        return 1;
    }
    public function delete($table, $where, $formats) {
        $key = $where['option_name'];
        if (isset($GLOBALS['options'][$key]) && (string) $GLOBALS['options'][$key] === $where['option_value']) {
            unset($GLOBALS['options'][$key]);
            return 1;
        }
        return 0;
    }
}
$wpdb = new FixtureDatabase();
function current_user_can($capability) { return !in_array($capability, $GLOBALS['denied'], true); }
function get_current_user_id() { return $GLOBALS['user_id']; }
function get_post_type_object($type) { return in_array($type, ['post', 'page'], true) ? (object) ['show_ui' => true, 'cap' => (object) ['edit_posts' => 'edit_posts']] : null; }
function get_post_types($args, $output) { return ['post' => (object) ['name' => 'post', 'cap' => (object) ['edit_posts' => 'edit_posts'], 'labels' => (object) ['name' => 'Posts']]]; }
function taxopress_get_taxonomy_data() { return $GLOBALS['saved']; }
function taxopress_get_all_edited_taxonomy_data() { return $GLOBALS['saved']; }
function taxopress_get_deactivated_taxonomy_data() { return $GLOBALS['deactivated']; }
function taxonomy_exists($taxonomy) { return isset($GLOBALS['registered'][$taxonomy]); }
function get_taxonomy($taxonomy) { return $GLOBALS['registered'][$taxonomy] ?? false; }
function taxopress_register_single_taxonomy($definition) {
    return $GLOBALS['registered'][$definition['name']] = (object) ['hierarchical' => (bool) $definition['hierarchical'], 'cap' => (object) ['manage_terms' => 'manage_categories']];
}
function taxopress_update_taxonomy($request) {
    if ($GLOBALS['save_failure']) { return 'save_failed'; }
    $definition = $request['cpt_custom_tax'];
    $definition['object_types'] = $request['cpt_post_types'];
    $GLOBALS['saved'][$definition['name']] = $definition;
    return 'add_success';
}
function set_transient($key, $value, $expires) { if ($GLOBALS['transient_failure']) { return false; } $GLOBALS['jobs'][$key] = $value; return true; }
function get_transient($key) { return $GLOBALS['jobs'][$key] ?? false; }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function add_option($key, $value, $deprecated = '', $autoload = null) { if (isset($GLOBALS['options'][$key])) { return false; } $GLOBALS['options'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['options'][$key]); return true; }
function wp_defer_term_counting($value = null) { if ($value !== null) { $GLOBALS['deferred'] = $value; } return $GLOBALS['deferred']; }
function wp_insert_term($name, $taxonomy, $args) {
    ++$GLOBALS['attempts'];
    if ($GLOBALS['throw_insert']) { throw new RuntimeException('Simulated insert exception'); }
    if ($GLOBALS['attempts'] === $GLOBALS['fail_attempt']) { return new WP_Error('db_failed', 'Simulated database failure'); }
    foreach ($GLOBALS['terms'] as $term) {
        if ($term->taxonomy === $taxonomy && $term->parent === $args['parent'] && strtolower($term->name) === strtolower($name)) {
            return new WP_Error('term_exists', 'Term already exists', $term->term_id);
        }
    }
    $id = count($GLOBALS['terms']) + 1;
    $GLOBALS['terms'][$id] = (object) ['term_id' => $id, 'taxonomy' => $taxonomy, 'name' => $name, 'parent' => $args['parent'], 'description' => ''];
    return ['term_id' => $id];
}
function get_term($id, $taxonomy) { return $GLOBALS['terms'][$id] ?? null; }
function check_ajax_referer($action, $field) { if (!$GLOBALS['nonce_valid']) { throw new RuntimeException('Invalid nonce'); } }
function check_admin_referer($action) { if (!$GLOBALS['nonce_valid']) { throw new RuntimeException('Invalid nonce'); } }
function wp_die(...$args) { throw new RuntimeException('Permission denied'); }
function admin_url($path) { return 'https://example.test/wp-admin/' . $path; }
function wp_nonce_field($action) { echo '<input type="hidden" name="_wpnonce" value="fixture">'; }
function wp_create_nonce($action) { return 'fixture-authorized'; }
function wp_verify_nonce($nonce, $action) { return $nonce === 'fixture-authorized'; }
function checked($condition) { if ($condition) { echo 'checked="checked"'; } }
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
require STAGS_DIR . '/inc/class-taxonomies-templates.php';
function reset_fixture() {
    foreach (['saved', 'registered', 'terms', 'jobs', 'options', 'deactivated', 'denied'] as $key) { $GLOBALS[$key] = []; }
    $GLOBALS['enabled'] = true;
    $GLOBALS['user_id'] = 1;
    $GLOBALS['attempts'] = $GLOBALS['fail_attempt'] = 0;
    $GLOBALS['deferred'] = $GLOBALS['throw_insert'] = $GLOBALS['save_failure'] = $GLOBALS['transient_failure'] = false;
    $GLOBALS['nonce_valid'] = true;
    $_GET = $_POST = [];
}
$checks = 0;
function check($value, $message) { if (!$value) { throw new RuntimeException($message); } ++$GLOBALS['checks']; }
function finish_import($name) {
    do { $state = PublishPress_Taxonomies_Template_Import::batch($name); check(!is_wp_error($state), 'Batch must succeed: ' . $name); check($state['error'] === '', 'No term failure: ' . $name); } while (!$state['complete']);
    return $state;
}
reset_fixture();
$templates = PublishPress_Taxonomies_Templates::templates();
$catalog = PublishPress_Taxonomies_Template_Data::catalog();
check(count($templates) === 8 && count($catalog) === 8, 'Every offered template has a fixed term list');
foreach (['people', 'organizations', 'public_companies', 'events'] as $removed) { check(!isset($templates[$removed]), 'Open-ended template removed: ' . $removed); }
foreach ($templates as $name => $template) {
    reset_fixture();
    $data = PublishPress_Taxonomies_Template_Data::terms($name);
    check(!is_wp_error($data) && count($data) === $catalog[$name]['count'], 'Bundled dataset passes its count and hash checks');
    $seen = [];
    foreach ($data as $row) { check($row['parent'] === '' || isset($seen[$row['parent']]), 'Parents precede children'); $seen[$row['id']] = true; }
    check(PublishPress_Taxonomies_Templates::create($name, ['post']) === $name, 'Create taxonomy and queue its terms');
    check($saved[$name]['description'] === '' && !isset($saved[$name]['terms']), 'Description remains optional; term data is not saved as taxonomy settings');
    $state = finish_import($name);
    check($state['created'] === count($data) && $state['existing'] === 0, 'Accurate first-import counts');
    $job = get_transient('taxopress_template_import_1_' . $name);
    foreach ($data as $row) {
        $term = $terms[$job['parents'][$row['id']]];
        check($term->name === $row['name'], 'Names survive import unchanged');
        check($term->parent === ($row['parent'] === '' ? 0 : $job['parents'][$row['parent']]), 'Imported hierarchy matches the source');
    }
    $before = serialize($terms);
    check(PublishPress_Taxonomies_Template_Import::start($name) === true, 'Completed import can be run again');
    $state = finish_import($name);
    check($state['created'] === 0 && $state['existing'] === count($data) && serialize($terms) === $before, 'Repeating import keeps existing terms unchanged');
}
reset_fixture();
check(PublishPress_Taxonomies_Templates::create('countries', ['post'], '', 'private', ['import_terms' => false]) === 'countries', 'Taxonomy-only creation remains available');
check(!$jobs && !$terms && $saved['countries']['public'] === 0 && $saved['countries']['show_in_rest'] === 0, 'Private visibility and opt-out are preserved');
check(PublishPress_Taxonomies_Template_Import::start('countries') === true, 'Terms can be imported into a previously created template');
$fail_attempt = 3;
$state = PublishPress_Taxonomies_Template_Import::batch('countries');
check($state['processed'] === 2 && $state['created'] === 2 && $state['error'] !== '', 'Partial failure reports accurate progress and keeps successful terms');
check(!$deferred && !$options, 'Failure restores counting and releases the lock');
$fail_attempt = 0;
check(PublishPress_Taxonomies_Template_Import::start('countries') === true && PublishPress_Taxonomies_Template_Import::status('countries')['processed'] === 2, 'Starting an unfinished import preserves its checkpoint');
$state = finish_import('countries');
check($state['created'] === 249 && count($terms) === 249, 'Resuming completes without duplicate terms');
check(PublishPress_Taxonomies_Template_Import::start('countries', ['restart' => true]) === true && PublishPress_Taxonomies_Template_Import::status('countries')['processed'] === 0 && count($terms) === 249, 'Restart resets only the checkpoint and retains imported terms');
$user_id = 2;
check(PublishPress_Taxonomies_Template_Import::status('countries') === null && is_wp_error(PublishPress_Taxonomies_Template_Import::batch('countries')), 'Jobs are isolated by user');
$user_id = 1;
$options['taxopress_template_terms_countries_lock'] = time();
$before = $attempts;
check(PublishPress_Taxonomies_Template_Import::batch('countries')->get_error_code() === 'import_busy' && $attempts === $before, 'Overlapping batches do not insert terms');
$user_id = 2;
check(PublishPress_Taxonomies_Template_Import::start('countries')->get_error_code() === 'import_busy', 'Different users cannot insert into the same taxonomy concurrently');
$user_id = 1;
$options['taxopress_template_terms_countries_lock'] = time() - 100;
check(!is_wp_error(PublishPress_Taxonomies_Template_Import::batch('countries')), 'Stale import locks can recover');
$denied = ['manage_categories'];
$before = $attempts;
check(is_wp_error(PublishPress_Taxonomies_Template_Import::batch('countries')) && $attempts === $before, 'Capabilities are rechecked for each batch');
$denied = [];
$enabled = false;
check(is_wp_error(PublishPress_Taxonomies_Template_Import::batch('countries')), 'Disabled Taxonomies feature blocks imports');
$enabled = true;
$deactivated = ['countries'];
check(is_wp_error(PublishPress_Taxonomies_Template_Import::batch('countries')), 'Deactivated taxonomy cannot be populated');
$deactivated = [];
check(is_wp_error(PublishPress_Taxonomies_Template_Data::terms('../../wp-config')), 'Unknown dataset paths are rejected');
check(is_wp_error(PublishPress_Taxonomies_Template_Import::start('category')), 'Unmanaged taxonomies cannot be populated');
$nonce_valid = false;
$before = $attempts;
try { PublishPress_Taxonomies_Template_Import::ajax(); throw new RuntimeException('Nonce was accepted'); } catch (RuntimeException $error) { check($error->getMessage() === 'Invalid nonce' && $attempts === $before, 'AJAX nonce rejects writes'); }
try { PublishPress_Taxonomies_Templates::handle_create(); throw new RuntimeException('Nonce was accepted'); } catch (RuntimeException $error) { check($error->getMessage() === 'Invalid nonce', 'Form nonce rejects writes'); }
reset_fixture();
$saved['people'] = ['name' => 'people', 'description' => 'Keep existing taxonomy'];
check(PublishPress_Taxonomies_Templates::create('locations', ['post'], '', 'public', ['import_terms' => false]) === 'locations' && isset($saved['people']), 'Replacing catalog entries does not delete earlier taxonomies');
taxopress_register_single_taxonomy($saved['locations']);
$registered['locations']->hierarchical = false;
check(PublishPress_Taxonomies_Template_Import::start('locations')->get_error_code() === 'hierarchy_required', 'Hierarchical lists do not silently flatten an edited taxonomy');
reset_fixture();
check(is_wp_error(PublishPress_Taxonomies_Templates::create('countries', [])) && !$saved, 'Missing post types are rejected before saving');
check(is_wp_error(PublishPress_Taxonomies_Templates::create('countries', ['unknown'])) && !$saved, 'Unknown post types are rejected');
check(is_wp_error(PublishPress_Taxonomies_Templates::create('countries', ['post'], '', 'invalid')) && !$saved, 'Invalid visibility is rejected');
$save_failure = true;
check(is_wp_error(PublishPress_Taxonomies_Templates::create('countries', ['post'])) && !$jobs, 'Failed taxonomy saves do not queue imports');
reset_fixture();
$transient_failure = true;
check(PublishPress_Taxonomies_Templates::create('countries', ['post'])->get_error_code() === 'import_start_failed' && isset($saved['countries']) && !$terms, 'Queue failures report partial creation without deleting the taxonomy');
reset_fixture();
ob_start(); PublishPress_Taxonomies_Templates::render(); $html = ob_get_clean();
check(!str_contains($html, '<form') && str_contains($html, '5595 terms available') && substr_count($html, 'Choose Template') === 8 && substr_count($html, 'class="description taxonomies-template-source"') === 8 && str_contains($html, 'This is the official product taxonomy used by Google Shopping.'), 'Browse cards show their counts, choices, and published sources without configuration forms');
$_GET = ['taxonomy_template' => 'countries', 'template_setup' => 1];
ob_start(); PublishPress_Taxonomies_Templates::render(); $html = ob_get_clean();
check(substr_count($html, '<form') === 1 && str_contains($html, '>Description</label>') && !str_contains($html, 'Description (optional)') && str_contains($html, 'rows="3">Countries and territories around the world.</textarea>'), 'The chosen template has one setup form with a prefilled, editable description');
check(str_contains($html, 'min="1" max="249" step="1"') && str_contains($html, 'Create Countries and Territories and import 249 terms'), 'Setup shows exact limits and an explicit primary action');
check(substr_count($html, '<li data-position=') === 10 && !str_contains($html, 'taxonomies-template-source') && !str_contains($html, 'Keep this page'), 'Preview stays bounded and source links and warnings stay removed');
$_POST = ['taxonomy_template' => ['bad'], 'post_types' => [['bad']], 'template_descriptions' => ['countries' => ['bad']], 'template_visibility' => ['countries' => ['bad']]];
$request = (new ReflectionMethod(PublishPress_Taxonomies_Template_Form::class, 'request'))->invoke(null);
check($request['name'] === '' && $request['post_types'] === [], 'Malformed nested form inputs are handled without warnings');
reset_fixture();
PublishPress_Taxonomies_Templates::create('countries', ['page']);
$_GET = ['template_import' => 1, 'taxonomy_template' => 'countries'];
ob_start(); PublishPress_Taxonomies_Templates::render(); $html = ob_get_clean();
check(str_contains($html, 'data-auto-start="0"') && !str_contains($html, 'data-auto-start="1"'), 'A forged query flag cannot automatically resume an import');
check(str_contains($html, 'post_type=page'), 'View Terms retains the selected post type');
$_GET['template_import_nonce'] = 'fixture-authorized';
ob_start(); PublishPress_Taxonomies_Templates::render(); $html = ob_get_clean();
check(str_contains($html, 'data-auto-start="1"'), 'A nonce-authorized redirect can start its user-owned import');
reset_fixture();
check(PublishPress_Taxonomies_Template_Lock::acquire('fixture_lock'), 'Acquire a new import lease');
$options['fixture_lock'] = time() . ':a-newer-request';
check(!PublishPress_Taxonomies_Template_Lock::owns('fixture_lock'), 'An expired owner detects a replacement lease');
PublishPress_Taxonomies_Template_Lock::release('fixture_lock');
check(isset($options['fixture_lock']), 'An old request cannot release a newer request lock');
reset_fixture();
PublishPress_Taxonomies_Templates::create('locations', ['post']);
$throw_insert = true;
try { PublishPress_Taxonomies_Template_Import::batch('locations'); throw new RuntimeException('Insert exception was swallowed'); } catch (RuntimeException $error) { check($error->getMessage() === 'Simulated insert exception' && !$deferred && !$options, 'Unexpected insert exceptions restore counting and release the lease'); }
$throw_insert = false;
check(finish_import('locations')['complete'], 'The checkpoint remains usable after an unexpected exception');
foreach ($templates as $name => $template) {
    foreach ([0, -1, $catalog[$name]['count'] + 1, '1.5', '1e2', 'invalid', ['bad'], '999999999999999999999999999999'] as $invalid) {
        reset_fixture();
        $result = PublishPress_Taxonomies_Templates::create($name, ['post'], '', 'public', ['term_count' => $invalid]);
        check(is_wp_error($result) && $result->get_error_code() === 'invalid_term_count' && !$saved && !$jobs, 'Invalid counts are rejected before saving: ' . $name);
    }
    reset_fixture();
    check(PublishPress_Taxonomies_Templates::create($name, ['post'], '', 'public', ['term_count' => 1]) === $name, 'Every template accepts the minimum');
    $state = finish_import($name);
    check($state['total'] === 1 && $state['created'] === 1 && count($terms) === 1 && reset($terms)->parent === 0, 'Minimum imports exactly one root term');
    check(PublishPress_Taxonomies_Template_Data::term_count($name, $catalog[$name]['count']) === $catalog[$name]['count'], 'Maximum count is accepted');
}
reset_fixture();
PublishPress_Taxonomies_Templates::create('product_categories', ['post'], '', 'public', ['term_count' => 53]);
$state = PublishPress_Taxonomies_Template_Import::batch('product_categories');
check($state['total'] === 53 && $state['processed'] === 50 && !$state['complete'], 'Selected total is used across batches');
check(PublishPress_Taxonomies_Template_Import::start('product_categories') === true, 'An unfinished limited import can resume without supplying its count again');
$state = finish_import('product_categories');
check($state['total'] === 53 && $state['created'] === 53 && count($terms) === 53, 'Resume keeps the chosen count instead of expanding to the full list');
foreach ($terms as $term) { check($term->parent === 0 || isset($terms[$term->parent]), 'Limited imports preserve every parent'); }
check(is_wp_error(PublishPress_Taxonomies_Template_Import::start('product_categories', ['restart' => true, 'term_count' => 5596])) && count($terms) === 53, 'Existing taxonomy imports enforce the maximum too');
check(PublishPress_Taxonomies_Template_Import::start('product_categories', ['restart' => true, 'term_count' => 60]) === true, 'An explicit later import can use a larger selection');
$state = finish_import('product_categories');
check($state['created'] === 7 && $state['existing'] === 53 && count($terms) === 60, 'A larger later import reuses earlier terms');
$_GET = ['taxonomy_template' => 'product_categories', 'template_setup' => 1];
ob_start(); PublishPress_Taxonomies_Templates::render(); $html = ob_get_clean();
check(!str_contains($html, 'name="template_descriptions[') && !str_contains($html, 'name="post_types[]"') && str_contains($html, 'Import 5595 terms'), 'Importing into an existing taxonomy only shows import options');
PublishPress_Taxonomies_Template_Import::start('product_categories', ['restart' => true, 'term_count' => 5]);
ob_start(); PublishPress_Taxonomies_Templates::render(); $html = ob_get_clean();
check(str_contains($html, 'Resume import') && !str_contains($html, '<form') && !str_contains($html, 'Restart import'), 'An unfinished import shows recovery rather than competing setup or restart controls');
$jobs['taxopress_template_import_1_product_categories']['version'] = 'an-older-list';
check(PublishPress_Taxonomies_Template_Import::status('product_categories') === null, 'Outdated checkpoints do not trap users in an import that cannot resume');
ob_start(); PublishPress_Taxonomies_Templates::render(); $html = ob_get_clean();
check(str_contains($html, '<form') && str_contains($html, 'Number of terms to import'), 'A changed dataset can be configured again without deleting existing terms');
$_POST = ['taxonomy_template_terms' => 'product_categories', 'template_term_count' => ['product_categories' => '15']];
$request = (new ReflectionMethod(PublishPress_Taxonomies_Template_Form::class, 'request'))->invoke(null);
check($request['existing'] && $request['include_terms'] && $request['term_count'] === '15', 'The submitted term count reaches the import request unchanged');
echo "PASS: $checks template/import checks across all eight bundled datasets. No site data changed.\n";
