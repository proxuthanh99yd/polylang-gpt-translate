<?php

/**
 * ACF Option Page Metabox Renderer
 * Handles HTML rendering for the option page metabox
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Option_Page_Metabox_Renderer')) {
    class PLGT_ACF_Option_Page_Metabox_Renderer extends PLGT_Metabox_Base
    {
        /**
         * Get metabox HTML
         */
        public function get_metabox_html($option_slug, $source_option, $targets, $languages, $current_lang, $current_is_source, $option_menu_slugs = [], $option_titles = [])
        {
            $current_lang_name = isset($languages[$current_lang]) ? $languages[$current_lang]['name'] : $current_lang;
            $current_flag = isset($languages[$current_lang]) && !empty($languages[$current_lang]['flag']) 
                ? '<img src="' . esc_url($languages[$current_lang]['flag']) . '" alt="' . esc_attr($current_lang_name) . '" width="16" height="11" style="width: 16px; height: 11px;">' 
                : '';

            ob_start();
            ?>
            <div id="plgt_option_page_ml_box" class="postbox">
                <div class="postbox-header">
                    <h2 class="hndle ui-sortable-handle"><?php _e('Languages', 'polylang-gpt-translate'); ?></h2>
                    <div class="handle-actions hide-if-no-js">
                        <button type="button" class="handlediv" aria-expanded="true">
                            <span class="screen-reader-text"><?php _e('Toggle panel: Languages', 'polylang-gpt-translate'); ?></span>
                            <span class="toggle-indicator" aria-hidden="true"></span>
                        </button>
                    </div>
                </div>
                <div class="inside">
                    <input type="hidden" id="plgt_option_page_nonce" name="plgt_option_page_nonce" value="<?php echo wp_create_nonce('plgt_option_page'); ?>">
                    <input type="hidden" id="plgt_current_option_slug" value="<?php echo esc_attr($option_slug); ?>">
                    <input type="hidden" id="plgt_source_option_slug" value="<?php echo esc_attr($source_option); ?>">

                    <div id="option-page-translations" class="translations">
                        <p><strong><?php _e('Translations', 'polylang-gpt-translate'); ?></strong></p>
                        <table style="width: 100%;">
                            <tbody>
                                <?php 
                                // Get source language
                                $source_lang = $this->detect_language_from_option_slug($source_option);
                                if (empty($source_lang) && function_exists('pll_default_language')) {
                                    $source_lang = pll_default_language();
                                }
                                $source_lang_name = isset($languages[$source_lang]) ? $languages[$source_lang]['name'] : $source_lang;
                                $source_flag = isset($languages[$source_lang]) && !empty($languages[$source_lang]['flag']) 
                                    ? '<img src="' . esc_url($languages[$source_lang]['flag']) . '" alt="' . esc_attr($source_lang_name) . '" width="16" height="11" style="width: 16px; height: 11px;">' 
                                    : '';
                                $source_is_current = ($source_option === $option_slug);
                                
                                // Display source option first
                                ?>
                                <tr>
                                    <th class="pll-language-column" style="width: 30px; padding: 5px 0;">
                                        <?php echo $source_flag; ?>
                                    </th>
                                    <td class="pll-sync-column pll-column-icon" style="padding: 5px 0;">
                                        <!-- Source option doesn't have sync button -->
                                    </td>
                                    <td class="pll-translation-column" style="padding: 5px 0;">
                                        <?php 
                                            $source_menu_slug = isset($option_menu_slugs[$source_option]) ? $option_menu_slugs[$source_option] : $source_option;
                                            $source_title = isset($option_titles[$source_option]) ? $option_titles[$source_option] : $source_option;
                                        ?>
                                        <?php if ($source_is_current): ?>
                                            <strong><?php echo esc_html($source_title); ?></strong> <em>(<?php _e('Current', 'polylang-gpt-translate'); ?>)</em>
                                        <?php else: ?>
                                            <a href="<?php echo esc_url(admin_url('admin.php?page=' . $source_menu_slug)); ?>" 
                                               class="plgt-option-page-link">
                                                <?php echo esc_html($source_title); ?>
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php 
                                // Display target options
                                foreach ($targets as $target): 
                                    $target_lang = $target['lang'];
                                    $target_option = $target['target_option'];
                                    $target_lang_name = isset($languages[$target_lang]) ? $languages[$target_lang]['name'] : $target_lang;
                                    $target_flag = isset($languages[$target_lang]) && !empty($languages[$target_lang]['flag']) 
                                        ? '<img src="' . esc_url($languages[$target_lang]['flag']) . '" alt="' . esc_attr($target_lang_name) . '" width="16" height="11" style="width: 16px; height: 11px;">' 
                                        : '';
                                    $is_current = ($target_option === $option_slug);
                                ?>
                                    <tr>
                                        <th class="pll-language-column" style="width: 30px; padding: 5px 0;">
                                            <?php echo $target_flag; ?>
                                        </th>
                                        <td class="pll-sync-column pll-column-icon" style="padding: 5px 0;">
                                            <?php if ($current_is_source && !$is_current): ?>
                                                <button type="button" 
                                                    class="plgt-sync-option-page button button-small dashicons-before dashicons-controls-repeat" 
                                                    data-source-option="<?php echo esc_attr($source_option); ?>"
                                                    data-target-option="<?php echo esc_attr($target_option); ?>"
                                                    data-source-lang="<?php echo esc_attr($current_lang); ?>"
                                                    data-target-lang="<?php echo esc_attr($target_lang); ?>"
                                                    title="<?php printf(__('Translate %s to %s', 'polylang-gpt-translate'), esc_attr($source_option), esc_attr($target_option)); ?>">
                                                    <span class="screen-reader-text"><?php _e('Synchronize this option page', 'polylang-gpt-translate'); ?></span>
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                        <td class="pll-translation-column" style="padding: 5px 0;">
                                            <?php 
                                                $target_menu_slug = isset($option_menu_slugs[$target_option]) ? $option_menu_slugs[$target_option] : $target_option;
                                                $target_title = isset($option_titles[$target_option]) ? $option_titles[$target_option] : $target_option;
                                            ?>
                                            <?php if ($is_current): ?>
                                                <strong><?php echo esc_html($target_title); ?></strong> <em>(<?php _e('Current', 'polylang-gpt-translate'); ?>)</em>
                                            <?php else: ?>
                                                <a href="<?php echo esc_url(admin_url('admin.php?page=' . $target_menu_slug)); ?>" 
                                                   class="plgt-option-page-link">
                                                    <?php echo esc_html($target_title); ?>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php
            return ob_get_clean();
        }
    }
}
