<?php

/**
 * Translate Sync Metabox Template for Taxonomy
 * 
 * @var WP_Term $term Current term object
 * @var string $taxonomy Taxonomy name
 * @var string $current_lang Current term language code
 * @var string $current_lang_name Current term language name
 * @var string $default_lang Default language code
 * @var string $default_lang_name Default language name
 * @var WP_Term $main_lang_term Main language term object
 */

if (!defined('ABSPATH')) exit;
?>

<tr class="form-field plgt-translate-sync-row">
    <th scope="row">
        <label><?php _e('ChatGPT Translate', 'polylang-gpt-translate'); ?></label>
    </th>
    <td>
        <div class="plgt-translate-sync-metabox">
            <p>
                <?php
                printf(
                    __('Sync and translate content from %s (%s) to %s (%s).', 'polylang-gpt-translate'),
                    esc_html($main_lang_term->name),
                    esc_html($default_lang_name),
                    esc_html($term->name),
                    esc_html($current_lang_name)
                );
                ?>
            </p>

            <p class="description">
                <?php _e('Only empty fields will be updated with translated content.', 'polylang-gpt-translate'); ?>
            </p>

            <button
                type="button"
                id="plgt-translate-sync-taxonomy-btn"
                class="button button-primary"
                data-term-id="<?php echo esc_attr($term->term_id); ?>"
                data-main-term-id="<?php echo esc_attr($main_lang_term->term_id); ?>"
                data-from-lang="<?php echo esc_attr($default_lang); ?>"
                data-to-lang="<?php echo esc_attr($current_lang); ?>"
                style="margin-top: 10px;">
                <span class="plgt-btn-text"><?php _e('Translate Sync', 'polylang-gpt-translate'); ?></span>
                <span class="plgt-btn-spinner" style="display: none;">
                    <span class="spinner is-active" style="float: none; margin: 0 5px;"></span>
                    <?php _e('Translating...', 'polylang-gpt-translate'); ?>
                </span>
            </button>

            <div id="plgt-translate-sync-taxonomy-message" style="margin-top: 10px; display: none;"></div>
        </div>
    </td>
</tr>