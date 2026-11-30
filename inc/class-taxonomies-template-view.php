<?php

defined('ABSPATH') || exit;

/** Keep browsing, configuration, and import results on separate screens. */
class PublishPress_Taxonomies_Template_View
{
    /** Render the selected step without changing any taxonomy or import job. */
    public static function render($cards, $selected, $result, $requested, $auto_start, $step = '')
    {
        ?>
        <div class="wrap st_wrap st-taxonomy-templates-page">
            <h1 class="wp-heading-inline"><?php esc_html_e('Taxonomy Templates', 'simple-tags'); ?></h1>
            <a class="page-title-action" href="<?php echo esc_url(admin_url('admin.php?page=st_taxonomies')); ?>"><?php esc_html_e('Back to Taxonomies', 'simple-tags'); ?></a>
            <hr class="wp-header-end">
            <?php self::notice($result); ?>
            <?php if (isset($cards[$requested]) && (!$cards[$requested]['exists'] || $cards[$requested]['managed'])) {
                self::selection($requested, $cards[$requested], $selected, $result, $auto_start, $step);
            } else {
                self::catalog($cards);
            } ?>
        </div>
        <?php
    }

    /** Use a read-only URL for choosing a template or opening its import. */
    public static function url($name = '', $step = '')
    {
        return add_query_arg(['page' => 'st_taxonomies', 'templates' => 1, 'taxonomy_template' => $name, 'template_setup' => $step === 'setup' ? 1 : 0], admin_url('admin.php'));
    }

    /** Supply a shared description for template cards and the setup form. */
    public static function summary($name)
    {
        $summaries = [
            'countries' => __('Countries and territories around the world.', 'simple-tags'),
            'us_states' => __('The 50 US states and Washington, DC.', 'simple-tags'),
            'locations' => __('Continents and geographic subregions.', 'simple-tags'),
            'languages' => __('Languages for organizing multilingual content.', 'simple-tags'),
            'subjects' => __('News subjects with detailed topics and subtopics.', 'simple-tags'),
            'industries' => __('Twenty broad industry sectors.', 'simple-tags'),
            'product_categories' => __('Product types grouped into categories and subcategories.', 'simple-tags'),
            'content_categories' => __('Topics for organizing editorial and advertising content.', 'simple-tags'),
        ];
        return $summaries[$name] ?? '';
    }

    /** Describe each list's published source without implying upstream endorsement. */
    private static function source_description($name)
    {
        $sources = [
            'countries' => __('This list uses country and territory names from Unicode CLDR.', 'simple-tags'),
            'us_states' => __('This list uses the U.S. Census Bureau state reference, including the 50 states and Washington, DC.', 'simple-tags'),
            'locations' => __('This list uses continents and geographic subregions from Unicode CLDR.', 'simple-tags'),
            'languages' => __('This list uses two-letter language codes from IANA and English names from Unicode CLDR.', 'simple-tags'),
            'subjects' => __('This list uses active English topics from the official IPTC Media Topics taxonomy.', 'simple-tags'),
            'industries' => __('This list uses the 20 broad sectors from the 2022 NAICS classification published by the U.S. Census Bureau.', 'simple-tags'),
            'product_categories' => __('This is the official product taxonomy used by Google Shopping.', 'simple-tags'),
            'content_categories' => __('This list uses hierarchical categories from the official IAB Tech Lab Content Taxonomy 3.1.', 'simple-tags'),
        ];
        return $sources[$name] ?? '';
    }

    /** Browse compact cards before showing configuration fields. */
    private static function catalog($cards)
    {
        ?>
        <p><?php esc_html_e('Choose a template, then decide where to use it and how many terms to import.', 'simple-tags'); ?></p>
        <div class="taxonomies-template-grid">
            <?php foreach ($cards as $name => $card) : ?>
                <section class="card taxonomies-template">
                    <h2><?php echo esc_html($card['label']); ?></h2>
                    <p><?php echo esc_html(self::summary($name)); ?></p>
                    <p class="description taxonomies-template-source"><?php echo esc_html(self::source_description($name)); ?></p>
                    <?php /* translators: %d: the total terms available in a template. */ ?>
                    <p class="taxonomies-template-term-count"><?php echo esc_html(sprintf(_n('%d term available', '%d terms available', $card['data']['count'], 'simple-tags'), $card['data']['count'])); ?></p>
                    <?php self::card_actions($name, $card); ?>
                </section>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /** Keep only the relevant primary action for each saved state. */
    private static function card_actions($name, $card)
    {
        ?>
        <div class="taxonomies-template-actions">
            <?php if (!$card['exists']) : ?>
                <a class="button button-primary" href="<?php echo esc_url(self::url($name, 'setup')); ?>"><?php esc_html_e('Choose Template', 'simple-tags'); ?></a>
            <?php elseif ($card['managed']) : ?>
                <span class="taxonomies-template-added-status"><?php esc_html_e('Taxonomy created', 'simple-tags'); ?></span>
                <?php if ($card['progress'] && !$card['progress']['complete']) : ?>
                    <a class="button button-primary" href="<?php echo esc_url(self::url($name)); ?>"><?php esc_html_e('View import', 'simple-tags'); ?></a>
                <?php else : ?>
                    <?php self::manage_link($name, $card['post_type']); ?>
                    <a href="<?php echo esc_url(self::url($name, 'setup')); ?>"><?php echo esc_html($card['progress'] ? __('Import terms again', 'simple-tags') : __('Import Terms', 'simple-tags')); ?></a>
                <?php endif; ?>
            <?php else : ?>
                <span><?php esc_html_e('A taxonomy already uses this slug.', 'simple-tags'); ?></span>
            <?php endif; ?>
        </div>
        <?php
    }

    /** Resume unfinished work instead of offering a competing restart action. */
    private static function selection($name, $card, $selected, $result, $auto_start, $step)
    {
        $unfinished = $card['progress'] && !$card['progress']['complete'];
        ?>
        <p><a href="<?php echo esc_url(self::url()); ?>">&larr; <?php esc_html_e('All templates', 'simple-tags'); ?></a></p>
        <?php if (!$unfinished && ($step === 'setup' || (!$card['progress'] && $result !== 'added' && $result !== 'import_start_failed'))) {
            PublishPress_Taxonomies_Template_Setup::render($name, $card, $selected);
        } else {
            self::outcome($name, $card, $auto_start);
        }
    }

    /** Present a focused result with one clear next action. */
    private static function outcome($name, $card, $auto_start)
    {
        ?>
        <section id="template-<?php echo esc_attr($name); ?>" class="taxonomies-template-panel">
            <h2><?php echo esc_html($card['label']); ?></h2>
            <?php if ($card['progress']) {
                self::progress($name, $card['progress'], $auto_start, $card['post_type']);
            } else { ?>
                <p><?php esc_html_e('Your taxonomy is ready.', 'simple-tags'); ?></p>
                <?php self::manage_link($name, $card['post_type']); ?>
                <p><a href="<?php echo esc_url(self::url($name, 'setup')); ?>"><?php esc_html_e('Import Terms', 'simple-tags'); ?></a></p>
            <?php } ?>
            <p><a href="<?php echo esc_url(add_query_arg(['page' => 'st_taxonomies', 'add' => 'taxonomy', 'action' => 'edit', 'taxopress_taxonomy' => $name], admin_url('admin.php'))); ?>"><?php esc_html_e('Edit Taxonomy', 'simple-tags'); ?></a></p>
        </section>
        <?php
    }

    /** Link to the terms for the taxonomy's actual post type. */
    public static function manage_link($name, $post_type)
    {
        ?>
        <a class="button button-primary taxonomies-template-manage-terms" href="<?php echo esc_url(add_query_arg(['taxonomy' => $name, 'post_type' => $post_type], admin_url('edit-tags.php'))); ?>"><?php esc_html_e('View Terms', 'simple-tags'); ?></a>
        <?php
    }

    /** Show paused, running, and completed states without a restart button. */
    private static function progress($name, $progress, $auto_start, $post_type)
    {
        $complete = $progress['complete'];
        $can_start = !$complete && $auto_start && $progress['error'] === '';
        ?>
        <div class="taxonomies-template-import" data-taxonomy="<?php echo esc_attr($name); ?>" data-auto-start="<?php echo $can_start ? '1' : '0'; ?>">
            <h3 class="taxonomies-template-import-state"><?php echo esc_html($complete ? __('Import complete', 'simple-tags') : __('Import paused', 'simple-tags')); ?></h3>
            <p class="taxonomies-template-import-message" role="status" aria-live="polite"><?php echo esc_html(self::progress_message($progress)); ?></p>
            <progress value="<?php echo esc_attr($progress['processed']); ?>" max="<?php echo esc_attr($progress['total']); ?>" aria-label="<?php echo esc_attr__('Term import progress', 'simple-tags'); ?>"></progress>
            <div class="taxonomies-template-progress-actions">
                <button type="button" class="button button-primary taxonomies-template-resume" <?php echo $complete ? 'hidden' : ''; ?>><?php esc_html_e('Resume import', 'simple-tags'); ?></button>
                <span class="taxonomies-template-view-result" <?php echo !$complete ? 'hidden' : ''; ?>><?php self::manage_link($name, $post_type); ?></span>
                <a class="taxonomies-template-import-again" href="<?php echo esc_url(self::url($name, 'setup')); ?>" <?php echo !$complete ? 'hidden' : ''; ?>><?php esc_html_e('Import terms again', 'simple-tags'); ?></a>
            </div>
        </div>
        <?php
    }

    /** Describe a stored checkpoint without claiming its browser is still running. */
    private static function progress_message($progress)
    {
        if ($progress['error'] !== '') {
            return $progress['error'];
        }
        if ($progress['complete']) {
            return $progress['message'];
        }
        /* translators: 1: terms processed, 2: selected total. */
        return sprintf(__('%1$d of %2$d terms processed. Resume to continue.', 'simple-tags'), $progress['processed'], $progress['total']);
    }

    /** Only display fixed, translated messages selected by a known result code. */
    private static function notice($result)
    {
        $messages = [
            'added' => __('Taxonomy created successfully.', 'simple-tags'),
            'import_queued' => __('The term import is ready.', 'simple-tags'),
            'already_exists' => __('A taxonomy with this slug already exists.', 'simple-tags'),
            'invalid_post_types' => __('Select at least one post type you have permission to edit.', 'simple-tags'),
            'invalid_template' => __('Choose a taxonomy template.', 'simple-tags'),
            'invalid_term_count' => __('Choose a whole number between 1 and the number of terms available.', 'simple-tags'),
            'invalid_visibility' => __('Choose Public or Private for the taxonomy visibility.', 'simple-tags'),
            'disabled' => __('Enable Taxonomies before adding a template.', 'simple-tags'),
            'forbidden' => __('You do not have permission to import terms.', 'simple-tags'),
            'unavailable_taxonomy' => __('Enable this taxonomy in Taxonomies before importing its terms.', 'simple-tags'),
            'hierarchy_required' => __('This term list includes parent and child terms. Enable Hierarchical in the taxonomy settings before importing.', 'simple-tags'),
            'save_failed' => __('The taxonomy could not be added. Please try again.', 'simple-tags'),
            'import_start_failed' => __('The taxonomy was added, but its term import could not start. Choose Import Terms to try again.', 'simple-tags'),
            'import_save_failed' => __('The import could not be started. Please try again.', 'simple-tags'),
            'import_busy' => __('An import request is already running. Please wait a moment, then resume the import.', 'simple-tags'),
            'missing_template_terms' => __('The term list is unavailable. Please reinstall the plugin and try again.', 'simple-tags'),
            'invalid_template_terms' => __('The term list could not be read. Please reinstall the plugin and try again.', 'simple-tags'),
        ];
        if (isset($messages[$result])) { ?>
            <div class="notice taxopress-notice <?php echo in_array($result, ['added', 'import_queued'], true) ? 'notice-success' : 'notice-error'; ?> is-dismissible"><p><?php echo esc_html($messages[$result]); ?></p></div>
        <?php }
    }
}
