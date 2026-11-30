<?php

defined('ABSPATH') || exit;

/** Configure one chosen template before creating or populating its taxonomy. */
class PublishPress_Taxonomies_Template_Setup
{
    /** Render one form with an explicit import count and a bounded preview. */
    public static function render($name, $card, $selected)
    {
        $count = (int) $card['data']['count'];
        ?>
        <section class="taxonomies-template-panel">
            <h2><?php echo esc_html($card['label']); ?></h2>
            <p><?php echo esc_html(PublishPress_Taxonomies_Template_View::summary($name)); ?></p>
            <p><?php esc_html_e('Slug:', 'simple-tags'); ?> <code><?php echo esc_html($name); ?></code></p>
            <?php if ($card['exists']) : ?>
                <p><?php esc_html_e('Add terms to your existing taxonomy. Its settings and existing terms will be kept.', 'simple-tags'); ?></p>
            <?php endif; ?>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" class="taxonomies-template-form" data-label="<?php echo esc_attr($card['label']); ?>" data-existing="<?php echo $card['exists'] ? '1' : '0'; ?>">
                <input type="hidden" name="action" value="taxopress_add_taxonomy_template">
                <?php wp_nonce_field('taxopress_add_taxonomy_template'); ?>
                <?php if (!$card['exists']) {
                    self::taxonomy_fields($name, $selected);
                } ?>
                <div class="taxonomies-template-term-options">
                    <label for="template-term-count-<?php echo esc_attr($name); ?>"><strong><?php esc_html_e('Number of terms to import', 'simple-tags'); ?></strong></label>
                    <input class="small-text taxonomies-template-term-limit" type="number" id="template-term-count-<?php echo esc_attr($name); ?>" name="template_term_count[<?php echo esc_attr($name); ?>]" min="1" max="<?php echo esc_attr($count); ?>" step="1" value="<?php echo esc_attr($count); ?>" aria-describedby="template-count-help" required>
                    <?php /* translators: %d: total available terms. */ ?>
                    <p class="description" id="template-count-help"><?php echo esc_html(sprintf(__('Choose from 1 to %d. Imports the first terms in the list, including their parents. Terms already present are kept.', 'simple-tags'), $count)); ?></p>
                    <?php self::preview($name, $count); ?>
                </div>
                <div class="taxonomies-template-setup-actions">
                    <button class="button button-primary taxonomies-template-submit" type="submit" name="<?php echo $card['exists'] ? 'taxonomy_template_terms' : 'taxonomy_template'; ?>" value="<?php echo esc_attr($name); ?>"><?php echo esc_html(self::button_label($card, $count)); ?></button>
                    <a href="<?php echo esc_url(PublishPress_Taxonomies_Template_View::url()); ?>"><?php esc_html_e('Cancel', 'simple-tags'); ?></a>
                </div>
            </form>
        </section>
        <?php
    }

    /** Keep native form submission useful even before JavaScript runs. */
    private static function button_label($card, $count)
    {
        if ($card['exists']) {
            /* translators: %d: number of selected terms. */
            return sprintf(_n('Import %d term', 'Import %d terms', $count, 'simple-tags'), $count);
        }
        /* translators: 1: taxonomy name, 2: number of selected terms. */
        return sprintf(_n('Create %1$s and import %2$d term', 'Create %1$s and import %2$d terms', $count, 'simple-tags'), $card['label'], $count);
    }

    /** Show taxonomy settings only when adding a new definition. */
    private static function taxonomy_fields($name, $selected)
    {
        ?>
        <fieldset class="taxonomies-template-post-types">
            <legend><strong><?php esc_html_e('Post Types', 'simple-tags'); ?></strong></legend>
            <?php foreach (get_post_types(['show_ui' => true], 'objects') as $type) : ?>
                <?php if (!current_user_can($type->cap->edit_posts)) {
                    continue;
                } ?>
                <label><input type="checkbox" name="post_types[]" value="<?php echo esc_attr($type->name); ?>" <?php checked(in_array($type->name, $selected, true)); ?>> <?php echo esc_html($type->labels->name); ?></label>
            <?php endforeach; ?>
        </fieldset>
        <div class="taxonomies-template-visibility">
            <label for="template-visibility"><?php esc_html_e('Visibility', 'simple-tags'); ?></label>
            <select id="template-visibility" name="template_visibility[<?php echo esc_attr($name); ?>]">
                <option value="public"><?php esc_html_e('Public', 'simple-tags'); ?></option>
                <option value="private"><?php esc_html_e('Private', 'simple-tags'); ?></option>
            </select>
        </div>
        <div class="taxonomies-template-description">
            <label for="template-description"><?php esc_html_e('Description', 'simple-tags'); ?></label>
            <textarea id="template-description" name="template_descriptions[<?php echo esc_attr($name); ?>]" rows="3"><?php echo esc_textarea(PublishPress_Taxonomies_Template_View::summary($name)); ?></textarea>
        </div>
        <label class="taxonomies-template-include-terms"><input class="taxonomies-template-include-checkbox" type="checkbox" name="template_terms[<?php echo esc_attr($name); ?>]" value="1" checked> <?php esc_html_e('Import terms with this taxonomy', 'simple-tags'); ?></label>
        <?php
    }

    /** Preview at most ten terms, with their parent paths. */
    private static function preview($name, $count)
    {
        $preview = PublishPress_Taxonomies_Template_Data::preview($name);
        ?>
        <details class="taxonomies-template-sample">
            <summary><?php esc_html_e('Preview terms', 'simple-tags'); ?></summary>
            <ol>
                <?php foreach ($preview as $index => $term) : ?>
                    <li data-position="<?php echo esc_attr($index + 1); ?>" title="<?php echo esc_attr($term['path']); ?>" style="margin-inline-start: <?php echo esc_attr($term['depth'] * 12); ?>px"><?php echo esc_html($term['name']); ?></li>
                <?php endforeach; ?>
            </ol>
            <?php /* translators: 1: terms shown, 2: terms selected. */ ?>
            <p class="description taxonomies-template-preview-count"><?php echo esc_html(sprintf(__('Showing %1$d of %2$d selected terms.', 'simple-tags'), count($preview), $count)); ?></p>
        </details>
        <?php
    }
}
