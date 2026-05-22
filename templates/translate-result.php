<?php

/**
 * Template for displaying translation results
 * 
 * This template is used to show translation results in admin area
 */

if (!defined('ABSPATH')) exit;
?>

<div class="plgt-translate-result">
    <div class="plgt-result-header">
        <h3><?php _e('Translation Result', 'polylang-gpt-translate'); ?></h3>
        <span class="plgt-result-status <?php echo isset($status) ? esc_attr($status) : 'success'; ?>">
            <?php echo isset($status) && $status === 'error' ? __('Error', 'polylang-gpt-translate') : __('Success', 'polylang-gpt-translate'); ?>
        </span>
    </div>

    <?php if (isset($error) && $error): ?>
        <div class="plgt-error-message">
            <p><?php echo esc_html($error); ?></p>
        </div>
    <?php endif; ?>

    <?php if (isset($original_text) && isset($translated_text)): ?>
        <div class="plgt-text-comparison">
            <div class="plgt-original">
                <h4><?php _e('Original Text', 'polylang-gpt-translate'); ?></h4>
                <div class="plgt-text-content">
                    <?php echo wp_kses_post($original_text); ?>
                </div>
            </div>

            <div class="plgt-translated">
                <h4><?php _e('Translated Text', 'polylang-gpt-translate'); ?></h4>
                <div class="plgt-text-content">
                    <?php echo wp_kses_post($translated_text); ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (isset($metadata) && is_array($metadata)): ?>
        <div class="plgt-metadata">
            <h4><?php _e('Translation Details', 'polylang-gpt-translate'); ?></h4>
            <ul>
                <?php foreach ($metadata as $key => $value): ?>
                    <li><strong><?php echo esc_html($key); ?>:</strong> <?php echo esc_html($value); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</div>