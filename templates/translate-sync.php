<?php

/**
 * Translate Sync Metabox Template
 * 
 * @var WP_Post $post Current post object
 * @var string $current_lang Current post language code
 * @var string $current_lang_name Current post language name
 * @var string $default_lang Default language code
 * @var string $default_lang_name Default language name
 * @var WP_Post $main_lang_post Main language post object
 */

if (!defined('ABSPATH')) exit;
?>

<div class="plgt-translate-sync-metabox">
    <p>
        <?php
        printf(
            __('Sync and translate content from %s (%s) to %s (%s).', 'polylang-gpt-translate'),
            esc_html($main_lang_post->post_title),
            esc_html($default_lang_name),
            esc_html($post->post_title),
            esc_html($current_lang_name)
        );
        ?>
    </p>

    <p class="description">
        <?php _e('Only empty fields will be updated with translated content.', 'polylang-gpt-translate'); ?>
    </p>

    <button
        type="button"
        id="plgt-translate-sync-btn"
        class="button button-primary button-large"
        data-post-id="<?php echo esc_attr($post->ID); ?>"
        data-main-post-id="<?php echo esc_attr($main_lang_post->ID); ?>"
        data-from-lang="<?php echo esc_attr($default_lang); ?>"
        data-to-lang="<?php echo esc_attr($current_lang); ?>"
        style="width: 100%; margin-top: 10px;">
        <span class="plgt-btn-text"><?php _e('Translate Sync', 'polylang-gpt-translate'); ?></span>
        <span class="plgt-btn-spinner" style="display: none;">
            <span class="spinner is-active" style="float: none; margin: 0 5px;"></span>
            <?php _e('Translating...', 'polylang-gpt-translate'); ?>
        </span>
    </button>

    <div id="plgt-translate-sync-message" style="margin-top: 10px; display: none;"></div>
</div>