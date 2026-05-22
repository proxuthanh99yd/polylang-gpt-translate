<?php
if (!defined('ABSPATH')) exit;
?>

<div class="wrap">
    <h1><?php _e('Polylang GPT Translate Settings', 'polylang-gpt-translate'); ?></h1>
    <form id="plgt-api-key-form" method="post" action="<?php echo admin_url('admin.php?page=plgt-settings'); ?>">
        <?php wp_nonce_field('plgt_save_api_key', 'plgt_api_key_nonce'); ?>
        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="plgt-openai-api-key"><?php _e('API key', 'polylang-gpt-translate'); ?></label>
                </th>
                <td>
                    <input type="password" id="plgt-openai-api-key" name="plgt_openai_api_key"
                        value="<?php echo esc_attr($current_api_key ?? ''); ?>" class="regular-text"
                        placeholder="sk-..." required style="width: 350px;" />
                    <button type="button" class="button"
                        id="plgt-check-api-key"><?php _e('Check connection to OpenAI', 'polylang-gpt-translate'); ?></button>
                    <!-- <button type="button" class="button"
                        id="plgt-check-quota"><?php _e('Check Quota & Usage', 'polylang-gpt-translate'); ?></button>
                    <button type="button" class="button"
                        id="plgt-refresh-quota"><?php _e('Refresh Quota', 'polylang-gpt-translate'); ?></button> -->
                    <p class="description">
                        <?php _e('Create your account on OpenAI, then find your API key at the bottom of your account page.', 'polylang-gpt-translate'); ?>
                        <a href="https://platform.openai.com/api-keys"
                            target="_blank">https://platform.openai.com/api-keys</a>
                    </p>
                    <div id="plgt-api-key-message" style="margin-top:10px;display:none"></div>
                    <div id="plgt-quota-message" style="margin-top:10px;display:none"></div>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="plgt-openai-model"><?php _e('Model', 'polylang-gpt-translate'); ?></label>
                </th>
                <td>
                    <select id="plgt-openai-model" name="plgt_openai_model" style="width: 350px;">
                        <?php foreach ($available_models as $model_key => $model_info): ?>
                            <option value="<?php echo esc_attr($model_key); ?>"
                                <?php selected($current_model ?? 'gpt-3.5-turbo', $model_key); ?>
                                data-input-cost="<?php echo esc_attr($model_info['input_cost']); ?>"
                                data-output-cost="<?php echo esc_attr($model_info['output_cost']); ?>"
                                data-description="<?php echo esc_attr($model_info['description']); ?>">
                                <?php echo esc_html($model_info['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="button" id="plgt-refresh-models" style="margin-left: 10px;">
                        <?php _e('Refresh Models', 'polylang-gpt-translate'); ?>
                    </button>
                    <div id="plgt-model-info"
                        style="margin-top: 10px; padding: 10px; background: #f9f9f9; border-left: 4px solid #0073aa; display: none;">
                        <p><strong><?php _e('Model Information:', 'polylang-gpt-translate'); ?></strong></p>
                        <p id="plgt-model-description"></p>
                        <p><strong><?php _e('Pricing (per 1K tokens):', 'polylang-gpt-translate'); ?></strong></p>
                        <ul>
                            <li><?php _e('Input:', 'polylang-gpt-translate'); ?> $<span id="plgt-input-cost"></span>
                            </li>
                            <li><?php _e('Output:', 'polylang-gpt-translate'); ?> $<span id="plgt-output-cost"></span>
                            </li>
                        </ul>
                        <p><em><?php _e('Note: Translation costs depend on text length and target language complexity.', 'polylang-gpt-translate'); ?></em>
                        </p>
                    </div>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label><?php _e('Auto-Translate Post Types', 'polylang-gpt-translate'); ?></label>
                </th>
                <td>
                    <fieldset>
                        <legend class="screen-reader-text">
                            <?php _e('Auto-Translate Post Types', 'polylang-gpt-translate'); ?></legend>
                        <?php foreach ($available_post_types as $post_type => $post_type_obj): ?>
                            <label style="display: block; margin-bottom: 8px;">
                                <input type="checkbox" name="plgt_auto_translate_post_types[]"
                                    value="<?php echo esc_attr($post_type); ?>"
                                    <?php checked(in_array($post_type, $current_post_types ?? [])); ?> />
                                <strong><?php echo esc_html($post_type_obj->labels->name); ?></strong>
                                <span style="color: #666;">(<?php echo esc_html($post_type); ?>)</span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <p class="description">
                        <?php _e('Select which post types should be automatically translated when creating Polylang translations.', 'polylang-gpt-translate'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label><?php _e('Auto-Translate Taxonomies', 'polylang-gpt-translate'); ?></label>
                </th>
                <td>
                    <fieldset>
                        <legend class="screen-reader-text">
                            <?php _e('Auto-Translate Taxonomies', 'polylang-gpt-translate'); ?></legend>
                        <?php foreach ($available_taxonomies as $taxonomy => $taxonomy_obj): ?>
                            <label style="display: block; margin-bottom: 8px;">
                                <input type="checkbox" name="plgt_auto_translate_taxonomies[]"
                                    value="<?php echo esc_attr($taxonomy); ?>"
                                    <?php checked(in_array($taxonomy, $current_taxonomies ?? [])); ?> />
                                <strong><?php echo esc_html($taxonomy_obj->labels->name); ?></strong>
                                <span style="color: #666;">(<?php echo esc_html($taxonomy); ?>)</span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <p class="description">
                        <?php _e('Select which taxonomies should be automatically translated when creating Polylang translations. These taxonomies will also display a "Translation" column in the admin list.', 'polylang-gpt-translate'); ?>
                    </p>
                </td>
            </tr>

            <!-- RankMath SEO Integration Section -->
            <!-- <tr>
                <th scope="row">
                    <label><?php _e('RankMath SEO Integration', 'polylang-gpt-translate'); ?></label>
                </th>
                <td>
                    <fieldset>
                        <legend class="screen-reader-text">
                            <?php _e('RankMath SEO Integration', 'polylang-gpt-translate'); ?></legend>
                        <label style="display: block; margin-bottom: 15px;">
                            <input type="checkbox" name="plgt_enable_rankmath_translation"
                                value="1" <?php checked($enable_rankmath ?? 0); ?> />
                            <strong><?php _e('Enable RankMath SEO translation', 'polylang-gpt-translate'); ?></strong>
                        </label>

                        <?php if (class_exists('RankMath') || function_exists('rank_math')): ?>
                            <div style="margin-left: 20px; padding: 10px; background: #f0f8ff; border-left: 4px solid #0073aa;">
                                <p><strong><?php _e('RankMath SEO Fields to Translate:', 'polylang-gpt-translate'); ?></strong></p>

                                <label style="display: block; margin-bottom: 8px;">
                                    <input type="checkbox" name="plgt_rankmath_translate_title"
                                        value="1" <?php checked($rankmath_translate_title ?? 1); ?> />
                                    <strong><?php _e('SEO Title', 'polylang-gpt-translate'); ?></strong>
                                    <span style="color: #666;">(rank_math_title)</span>
                                </label>

                                <label style="display: block; margin-bottom: 8px;">
                                    <input type="checkbox" name="plgt_rankmath_translate_description"
                                        value="1" <?php checked($rankmath_translate_description ?? 1); ?> />
                                    <strong><?php _e('SEO Description', 'polylang-gpt-translate'); ?></strong>
                                    <span style="color: #666;">(rank_math_description)</span>
                                </label>

                                <label style="display: block; margin-bottom: 8px;">
                                    <input type="checkbox" name="plgt_rankmath_translate_focus_keyword"
                                        value="1" <?php checked($rankmath_translate_focus_keyword ?? 1); ?> />
                                    <strong><?php _e('Focus Keyword', 'polylang-gpt-translate'); ?></strong>
                                    <span style="color: #666;">(rank_math_focus_keyword)</span>
                                </label>

                                <label style="display: block; margin-bottom: 8px;">
                                    <input type="checkbox" name="plgt_rankmath_translate_social_media"
                                        value="1" <?php checked($rankmath_translate_social_media ?? 1); ?> />
                                    <strong><?php _e('Social Media Fields', 'polylang-gpt-translate'); ?></strong>
                                    <span style="color: #666;">(Facebook & Twitter titles/descriptions)</span>
                                </label>
                            </div>
                        <?php else: ?>
                            <div style="margin-left: 20px; padding: 10px; background: #fff3cd; border-left: 4px solid #ffc107;">
                                <p><strong><?php _e('RankMath SEO plugin not detected', 'polylang-gpt-translate'); ?></strong></p>
                                <p><?php _e('To use RankMath SEO translation features, please install and activate the RankMath SEO plugin.', 'polylang-gpt-translate'); ?></p>
                            </div>
                        <?php endif; ?>
                    </fieldset>
                    <p class="description">
                        <?php _e('Automatically translate RankMath SEO metadata when creating Polylang translations. This includes SEO titles, descriptions, focus keywords, and social media fields.', 'polylang-gpt-translate'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label><?php _e('Quota & Usage', 'polylang-gpt-translate'); ?></label>
                </th>
                <td>
                    <div id="plgt-quota-info"
                        style="margin-top: 10px; padding: 10px; background: #f9f9f9; border-left: 4px solid #0073aa; display: none;">
                        <p><strong><?php _e('Current Usage:', 'polylang-gpt-translate'); ?></strong></p>
                        <div id="plgt-usage-details">
                            <p><?php _e('Total usage this month:', 'polylang-gpt-translate'); ?> $<span
                                    id="plgt-total-usage">0.00</span></p>
                            <p><?php _e('Billing period:', 'polylang-gpt-translate'); ?> <span
                                    id="plgt-billing-period"></span></p>
                            <div id="plgt-billing-details"
                                style="margin-top: 10px; padding: 8px; background: #fff; border: 1px solid #ddd;">
                                <p><strong><?php _e('Subscription Details:', 'polylang-gpt-translate'); ?></strong></p>
                                <div id="plgt-subscription-info"></div>
                            </div>
                        </div>
                    </div>
                </td>
            </tr> -->

            <!-- ACF Option Page Translation Section -->
            <tr>
                <th scope="row">
                    <label><?php _e('ACF Option Page Translation', 'polylang-gpt-translate'); ?></label>
                </th>
                <td>
                    <fieldset>
                        <legend class="screen-reader-text">
                            <?php _e('ACF Option Page Translation', 'polylang-gpt-translate'); ?></legend>
                        
                        <div id="plgt-option-page-mappings" style="margin-bottom: 20px;">
                            <?php
                            $option_translates = $option_translates ?? [];
                            $polylang_languages = function_exists('pll_languages_list') ? pll_languages_list() : ['vi', 'en', 'zh'];
                            
                            if (empty($option_translates)) {
                                // Show one empty mapping row
                                $option_translates = [
                                    [
                                        'source_option' => '',
                                        'targets' => [
                                            ['lang' => '', 'target_option' => '']
                                        ]
                                    ]
                                ];
                            }
                            
                            foreach ($option_translates as $mapping_index => $mapping):
                                $source_option = isset($mapping['source_option']) ? esc_attr($mapping['source_option']) : '';
                                $targets = isset($mapping['targets']) && is_array($mapping['targets']) ? $mapping['targets'] : [['lang' => '', 'target_option' => '']];
                            ?>
                                <div class="plgt-option-mapping" style="margin-bottom: 20px; padding: 15px; border: 1px solid #ddd; background: #f9f9f9;">
                                    <div style="margin-bottom: 10px;">
                                        <label style="font-weight: bold;">
                                            <?php _e('Source Option Page:', 'polylang-gpt-translate'); ?>
                                            <input type="text" 
                                                name="plgt_option_translates[<?php echo $mapping_index; ?>][source_option]" 
                                                value="<?php echo $source_option; ?>" 
                                                placeholder="e.g., header-vi" 
                                                style="width: 200px; margin-left: 10px;" />
                                        </label>
                                    </div>
                                    
                                    <div style="margin-left: 20px;">
                                        <strong><?php _e('Target Options:', 'polylang-gpt-translate'); ?></strong>
                                        <div class="plgt-target-options" style="margin-top: 10px;">
                                            <?php foreach ($targets as $target_index => $target): 
                                                $target_lang = isset($target['lang']) ? esc_attr($target['lang']) : '';
                                                $target_option = isset($target['target_option']) ? esc_attr($target['target_option']) : '';
                                            ?>
                                                <div class="plgt-target-row" style="margin-bottom: 10px; display: flex; align-items: center;">
                                                    <select name="plgt_option_translates[<?php echo $mapping_index; ?>][targets][<?php echo $target_index; ?>][lang]" 
                                                        style="width: 100px; margin-right: 10px;">
                                                        <option value=""><?php _e('Language', 'polylang-gpt-translate'); ?></option>
                                                        <?php foreach ($polylang_languages as $lang): ?>
                                                            <option value="<?php echo esc_attr($lang); ?>" <?php selected($target_lang, $lang); ?>>
                                                                <?php echo strtoupper($lang); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <input type="text" 
                                                        name="plgt_option_translates[<?php echo $mapping_index; ?>][targets][<?php echo $target_index; ?>][target_option]" 
                                                        value="<?php echo $target_option; ?>" 
                                                        placeholder="e.g., header-en" 
                                                        style="width: 200px; margin-right: 10px;" />
                                                    <button type="button" class="button plgt-remove-target" style="margin-right: 5px;">
                                                        <?php _e('Remove', 'polylang-gpt-translate'); ?>
                                                    </button>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <button type="button" class="button plgt-add-target" style="margin-top: 10px;">
                                            <?php _e('+ Add Target', 'polylang-gpt-translate'); ?>
                                        </button>
                                    </div>
                                    
                                    <button type="button" class="button plgt-remove-mapping" style="margin-top: 10px; color: #dc3232;">
                                        <?php _e('Remove Mapping', 'polylang-gpt-translate'); ?>
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <button type="button" class="button" id="plgt-add-option-mapping">
                            <?php _e('+ Add Option Page Mapping', 'polylang-gpt-translate'); ?>
                        </button>
                        
                        <p class="description" style="margin-top: 15px;">
                            <?php _e('Configure which ACF Option Pages should be translated to which target option pages. The source option page fields will be translated/copied to the target option pages based on ACF field translation settings.', 'polylang-gpt-translate'); ?>
                        </p>
                    </fieldset>
                </td>
            </tr>

            <!-- Cross-Site Sync Settings Section -->
            <tr>
                <td colspan="2">
                    <h2><?php _e('Cross-Site Sync Settings', 'polylang-gpt-translate'); ?></h2>
                    <p class="description">
                        <?php _e('Configure cross-site sync settings for receiving sync requests from Web A.', 'polylang-gpt-translate'); ?><br>
                        <strong><?php _e('Note:', 'polylang-gpt-translate'); ?></strong> <?php _e('Web A will send its public key in the request header. RSA signature verification is automatic. Web B does NOT need to generate keys!', 'polylang-gpt-translate'); ?>
                    </p>
                </td>
            </tr>
            <?php 
            // Display Cross-Site Sync Settings section
            do_settings_sections('plgt_settings'); 
            ?>
        </table>
        <p class="submit">
            <button type="submit"
                class="button button-primary"><?php _e('Save Changes', 'polylang-gpt-translate'); ?></button>
            <span class="spinner" style="float: none; margin-top: 0; margin-left: 10px;"></span>
        </p>
    </form>
</div>

<script type="text/javascript">
jQuery(document).ready(function($) {
    var mappingIndex = <?php echo count($option_translates ?? []); ?>;
    var polylangLanguages = <?php echo json_encode($polylang_languages ?? ['vi', 'en', 'zh']); ?>;
    
    // Add new option page mapping
    $('#plgt-add-option-mapping').on('click', function() {
        var mappingHtml = '<div class="plgt-option-mapping" style="margin-bottom: 20px; padding: 15px; border: 1px solid #ddd; background: #f9f9f9;">' +
            '<div style="margin-bottom: 10px;">' +
            '<label style="font-weight: bold;">' +
            '<?php _e('Source Option Page:', 'polylang-gpt-translate'); ?> ' +
            '<input type="text" name="plgt_option_translates[' + mappingIndex + '][source_option]" value="" placeholder="e.g., header-vi" style="width: 200px; margin-left: 10px;" />' +
            '</label>' +
            '</div>' +
            '<div style="margin-left: 20px;">' +
            '<strong><?php _e('Target Options:', 'polylang-gpt-translate'); ?></strong>' +
            '<div class="plgt-target-options" style="margin-top: 10px;">' +
            getTargetRowHtml(mappingIndex, 0) +
            '</div>' +
            '<button type="button" class="button plgt-add-target" style="margin-top: 10px;"><?php _e('+ Add Target', 'polylang-gpt-translate'); ?></button>' +
            '</div>' +
            '<button type="button" class="button plgt-remove-mapping" style="margin-top: 10px; color: #dc3232;"><?php _e('Remove Mapping', 'polylang-gpt-translate'); ?></button>' +
            '</div>';
        
        $('#plgt-option-page-mappings').append(mappingHtml);
        mappingIndex++;
    });
    
    // Remove option page mapping
    $(document).on('click', '.plgt-remove-mapping', function() {
        $(this).closest('.plgt-option-mapping').remove();
    });
    
    // Add target option
    $(document).on('click', '.plgt-add-target', function() {
        var mapping = $(this).closest('.plgt-option-mapping');
        var mappingIndexAttr = mapping.find('input[name*="[source_option]"]').attr('name');
        var mappingIndex = mappingIndexAttr.match(/\[(\d+)\]/)[1];
        var targetIndex = mapping.find('.plgt-target-row').length;
        
        mapping.find('.plgt-target-options').append(getTargetRowHtml(mappingIndex, targetIndex));
    });
    
    // Remove target option
    $(document).on('click', '.plgt-remove-target', function() {
        $(this).closest('.plgt-target-row').remove();
    });

    // Refresh models from OpenAI API
    $('#plgt-refresh-models').on('click', function() {
        var $button = $(this);
        var originalText = $button.text();

        $button.prop('disabled', true).text('<?php _e('Refreshing...', 'polylang-gpt-translate'); ?>');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'plgt_refresh_models',
                nonce: '<?php echo wp_create_nonce('plgt_translate'); ?>'
            },
            success: function(response) {
                if (response.success) {
                    // Reload the page to show updated models
                    location.reload();
                } else {
                    alert(response.data.message || '<?php _e('Failed to refresh models', 'polylang-gpt-translate'); ?>');
                    $button.prop('disabled', false).text(originalText);
                }
            },
            error: function() {
                alert('<?php _e('Network error occurred', 'polylang-gpt-translate'); ?>');
                $button.prop('disabled', false).text(originalText);
            }
        });
    });

    function getTargetRowHtml(mappingIndex, targetIndex) {
        var langOptions = '';
        polylangLanguages.forEach(function(lang) {
            langOptions += '<option value="' + lang + '">' + lang.toUpperCase() + '</option>';
        });
        
        return '<div class="plgt-target-row" style="margin-bottom: 10px; display: flex; align-items: center;">' +
            '<select name="plgt_option_translates[' + mappingIndex + '][targets][' + targetIndex + '][lang]" style="width: 100px; margin-right: 10px;">' +
            '<option value=""><?php _e('Language', 'polylang-gpt-translate'); ?></option>' +
            langOptions +
            '</select>' +
            '<input type="text" name="plgt_option_translates[' + mappingIndex + '][targets][' + targetIndex + '][target_option]" value="" placeholder="e.g., header-en" style="width: 200px; margin-right: 10px;" />' +
            '<button type="button" class="button plgt-remove-target" style="margin-right: 5px;"><?php _e('Remove', 'polylang-gpt-translate'); ?></button>' +
            '</div>';
    }
});
</script>