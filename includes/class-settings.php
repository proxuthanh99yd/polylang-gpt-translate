<?php
if (!defined('ABSPATH')) exit;

/**
 * Settings page handler class
 */
class PLGT_Settings
{
    /**
     * Clear models cache
     */
    public function clear_models_cache()
    {
        delete_transient('plgt_available_models');
        error_log('PLGT: Models cache cleared');
    }

    /**
     * AJAX handler to refresh models
     */
    public function refresh_models()
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied']);
        }
        check_ajax_referer('plgt_translate', 'nonce');

        error_log('PLGT: Manual refresh models requested');

        // Clear cache
        $this->clear_models_cache();

        // Fetch fresh models
        $models = $this->fetch_available_models();

        error_log('PLGT: Manual refresh models completed, returned ' . count($models) . ' models');

        wp_send_json_success([
            'message' => __('Models refreshed successfully!', 'polylang-gpt-translate'),
            'models' => $models
        ]);
    }

    /**
     * Initialize settings page
     */
    public function __construct()
    {
        add_action('admin_init', [$this, 'init_settings']);
        add_action('wp_ajax_plgt_check_openai_key', [$this, 'check_openai_key']);
        add_action('wp_ajax_plgt_check_quota', [$this, 'check_quota']);
        add_action('wp_ajax_plgt_refresh_quota', [$this, 'refresh_quota']);
        add_action('wp_ajax_plgt_refresh_models', [$this, 'refresh_models']);
    }

    /**
     * Initialize WordPress settings
     */
    public function init_settings()
    {
        register_setting('plgt_settings', 'plgt_openai_api_key');
        register_setting('plgt_settings', 'plgt_openai_model');
        register_setting('plgt_settings', 'plgt_auto_translate_post_types');
        register_setting('plgt_settings', 'plgt_auto_translate_taxonomies');

        // RankMath SEO settings
        register_setting('plgt_settings', 'plgt_enable_rankmath_translation');
        register_setting('plgt_settings', 'plgt_rankmath_translate_title');
        register_setting('plgt_settings', 'plgt_rankmath_translate_description');
        register_setting('plgt_settings', 'plgt_rankmath_translate_focus_keyword');
        register_setting('plgt_settings', 'plgt_rankmath_translate_social_media');

        // ACF Option Page settings
        register_setting('plgt_settings', '_pll_option_translates');
    }

    /**
     * Fetch available models from OpenAI API
     */
    public function fetch_available_models()
    {
        // Check cache first (cache for 1 hour)
        $cached_models = get_transient('plgt_available_models');
        if ($cached_models !== false) {
            error_log('PLGT: Using cached models data');
            return $cached_models;
        }

        $api_key = get_option('plgt_openai_api_key', '');
        if (empty($api_key)) {
            error_log('PLGT: No API key set, using default models');
            // Return default models if no API key is set
            return $this->get_default_models();
        }

        error_log('PLGT: Fetching models from OpenAI API');

        // Fetch models from OpenAI API
        $response = wp_remote_get('https://api.openai.com/v1/models', [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
            ],
            'timeout' => 10,
        ]);

        if (is_wp_error($response)) {
            error_log('PLGT: Failed to fetch models from OpenAI API: ' . $response->get_error_message());
            return $this->get_default_models();
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            error_log('PLGT: OpenAI API returned error code: ' . $response_code . ' - Response: ' . wp_remote_retrieve_body($response));
            return $this->get_default_models();
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (!$data || !isset($data['data']) || !is_array($data['data'])) {
            error_log('PLGT: Invalid response from OpenAI API - Response: ' . $body);
            return $this->get_default_models();
        }

        // Filter and format models for translation (only include chat models)
        $available_models = [];
        $chat_models = ['gpt-4o', 'gpt-4o-mini', 'gpt-3.5-turbo', 'gpt-4', 'gpt-4-turbo'];

        foreach ($data['data'] as $model) {
            if (isset($model['id']) && in_array($model['id'], $chat_models)) {
                $available_models[$model['id']] = $this->format_model_info($model['id']);
            }
        }

        error_log('PLGT: Successfully fetched ' . count($available_models) . ' models from OpenAI API');

        // If no models found from API, use defaults
        if (empty($available_models)) {
            error_log('PLGT: No supported models found from API, using defaults');
            $available_models = $this->get_default_models();
        }

        // Cache for 1 hour
        set_transient('plgt_available_models', $available_models, HOUR_IN_SECONDS);
        error_log('PLGT: Models cached for 1 hour');

        return $available_models;
    }

    /**
     * Get default models when API is not available
     */
    private function get_default_models()
    {
        return [
            'gpt-4o' => [
                'name' => 'GPT-4o',
                'input_cost' => 0.0025, // per 1K tokens
                'output_cost' => 0.01,  // per 1K tokens
                'description' => 'Most capable model, best for complex translations'
            ],
            'gpt-4o-mini' => [
                'name' => 'GPT-4o Mini',
                'input_cost' => 0.00015, // per 1K tokens
                'output_cost' => 0.0006, // per 1K tokens
                'description' => 'Fast and efficient, good for most translations'
            ],
            'gpt-3.5-turbo' => [
                'name' => 'GPT-3.5 Turbo',
                'input_cost' => 0.0005, // per 1K tokens
                'output_cost' => 0.0015, // per 1K tokens
                'description' => 'Cost-effective option for basic translations'
            ]
        ];
    }

    /**
     * Format model information with pricing
     */
    private function format_model_info($model_id)
    {
        $model_pricing = [
            'gpt-4o' => [
                'name' => 'GPT-4o',
                'input_cost' => 0.0025,
                'output_cost' => 0.01,
                'description' => 'Most capable model, best for complex translations'
            ],
            'gpt-4o-mini' => [
                'name' => 'GPT-4o Mini',
                'input_cost' => 0.00015,
                'output_cost' => 0.0006,
                'description' => 'Fast and efficient, good for most translations'
            ],
            'gpt-3.5-turbo' => [
                'name' => 'GPT-3.5 Turbo',
                'input_cost' => 0.0005,
                'output_cost' => 0.0015,
                'description' => 'Cost-effective option for basic translations'
            ],
            'gpt-4' => [
                'name' => 'GPT-4',
                'input_cost' => 0.03,
                'output_cost' => 0.06,
                'description' => 'Advanced reasoning and complex translations'
            ],
            'gpt-4-turbo' => [
                'name' => 'GPT-4 Turbo',
                'input_cost' => 0.01,
                'output_cost' => 0.03,
                'description' => 'Faster GPT-4 with large context window'
            ]
        ];

        return $model_pricing[$model_id] ?? [
            'name' => $model_id,
            'input_cost' => 0.0025,
            'output_cost' => 0.01,
            'description' => 'Unknown model'
        ];
    }

    /**
     * Render settings page
     */
    public function render_page()
    {
        $current_api_key = get_option('plgt_openai_api_key', '');

        // Handle form submit (backend)
        if (
            isset($_POST['plgt_api_key_nonce']) &&
            wp_verify_nonce($_POST['plgt_api_key_nonce'], 'plgt_save_api_key') &&
            current_user_can('manage_options')
        ) {
            $api_key = isset($_POST['plgt_openai_api_key']) ? sanitize_text_field($_POST['plgt_openai_api_key']) : '';
            $model = isset($_POST['plgt_openai_model']) ? sanitize_text_field($_POST['plgt_openai_model']) : 'gpt-3.5-turbo';

            // Handle post types and taxonomies
            $post_types = isset($_POST['plgt_auto_translate_post_types']) ? array_map('sanitize_text_field', $_POST['plgt_auto_translate_post_types']) : [];
            $taxonomies = isset($_POST['plgt_auto_translate_taxonomies']) ? array_map('sanitize_text_field', $_POST['plgt_auto_translate_taxonomies']) : [];

            // Handle RankMath SEO settings
            $enable_rankmath = isset($_POST['plgt_enable_rankmath_translation']) ? 1 : 0;
            $rankmath_translate_title = isset($_POST['plgt_rankmath_translate_title']) ? 1 : 0;
            $rankmath_translate_description = isset($_POST['plgt_rankmath_translate_description']) ? 1 : 0;
            $rankmath_translate_focus_keyword = isset($_POST['plgt_rankmath_translate_focus_keyword']) ? 1 : 0;
            $rankmath_translate_social_media = isset($_POST['plgt_rankmath_translate_social_media']) ? 1 : 0;

            // Handle ACF Option Page mappings
            $option_translates = [];
            if (isset($_POST['plgt_option_translates']) && is_array($_POST['plgt_option_translates'])) {
                foreach ($_POST['plgt_option_translates'] as $mapping) {
                    if (!empty($mapping['source_option']) && !empty($mapping['targets']) && is_array($mapping['targets'])) {
                        $sanitized_mapping = [
                            'source_option' => sanitize_text_field($mapping['source_option']),
                            'targets' => []
                        ];
                        foreach ($mapping['targets'] as $target) {
                            if (!empty($target['lang']) && !empty($target['target_option'])) {
                                $sanitized_mapping['targets'][] = [
                                    'lang' => sanitize_text_field($target['lang']),
                                    'target_option' => sanitize_text_field($target['target_option'])
                                ];
                            }
                        }
                        if (!empty($sanitized_mapping['targets'])) {
                            $option_translates[] = $sanitized_mapping;
                        }
                    }
                }
            }

            if (empty($api_key)) {
                $plgt_message = ['type' => 'error', 'text' => __('API key cannot be empty', 'polylang-gpt-translate')];
            } else {
                update_option('plgt_openai_api_key', $api_key);
                update_option('plgt_openai_model', $model);
                update_option('plgt_auto_translate_post_types', $post_types);
                update_option('plgt_auto_translate_taxonomies', $taxonomies);

                // Save RankMath settings
                update_option('plgt_enable_rankmath_translation', $enable_rankmath);
                update_option('plgt_rankmath_translate_title', $rankmath_translate_title);
                update_option('plgt_rankmath_translate_description', $rankmath_translate_description);
                update_option('plgt_rankmath_translate_focus_keyword', $rankmath_translate_focus_keyword);
                update_option('plgt_rankmath_translate_social_media', $rankmath_translate_social_media);

                // Save ACF Option Page mappings
                update_option('_pll_option_translates', $option_translates);

                // Save Cross-Site Sync Settings
                // IP Whitelist
                if (isset($_POST['plgt_sync_ip_whitelist'])) {
                    $ip_whitelist = sanitize_textarea_field($_POST['plgt_sync_ip_whitelist']);
                    // Use sanitize callback from Sync_Settings
                    if (class_exists('PLGT\CrossSiteSync\Server\Sync_Settings')) {
                        $ip_whitelist = \PLGT\CrossSiteSync\Server\Sync_Settings::sanitize_ip_whitelist($ip_whitelist);
                    }
                    update_option('plgt_sync_ip_whitelist', $ip_whitelist);
                }

                // Web A Public Key
                if (isset($_POST['plgt_sync_web_a_public_key'])) {
                    $public_key = sanitize_textarea_field($_POST['plgt_sync_web_a_public_key']);
                    // Use sanitize callback from Sync_Settings
                    if (class_exists('PLGT\CrossSiteSync\Server\Sync_Settings')) {
                        $public_key = \PLGT\CrossSiteSync\Server\Sync_Settings::sanitize_public_key($public_key);
                    }
                    update_option('plgt_sync_web_a_public_key', $public_key);
                }

                // Store Client Keys
                $store_client_keys = isset($_POST['plgt_sync_store_client_keys']) && $_POST['plgt_sync_store_client_keys'] === '1' ? '1' : '0';
                update_option('plgt_sync_store_client_keys', $store_client_keys);

                // Enable Sync Logging  
                $enable_sync_logging = isset($_POST['plgt_sync_enable_logging']) && $_POST['plgt_sync_enable_logging'] === '1' ? '1' : '0';
                update_option('plgt_sync_enable_logging', $enable_sync_logging);

                // Clear models cache when API key changes
                if ($api_key !== $current_api_key) {
                    error_log('PLGT: API key changed, clearing models cache');
                    delete_transient('plgt_available_models');
                }

                $plgt_message = ['type' => 'success', 'text' => __('Settings saved successfully!', 'polylang-gpt-translate')];
            }
            // Hiển thị thông báo phía trên form
            echo '<div class="notice notice-' . esc_attr($plgt_message['type']) . ' is-dismissible"><p>' . esc_html($plgt_message['text']) . '</p></div>';
        }

        $current_model = get_option('plgt_openai_model', 'gpt-3.5-turbo');
        $current_post_types = get_option('plgt_auto_translate_post_types', ['post', 'page']);
        $current_taxonomies = get_option('plgt_auto_translate_taxonomies', ['category', 'post_tag']);

        // RankMath SEO settings
        $enable_rankmath = get_option('plgt_enable_rankmath_translation', 0);
        $rankmath_translate_title = get_option('plgt_rankmath_translate_title', 1);
        $rankmath_translate_description = get_option('plgt_rankmath_translate_description', 1);
        $rankmath_translate_focus_keyword = get_option('plgt_rankmath_translate_focus_keyword', 1);
        $rankmath_translate_social_media = get_option('plgt_rankmath_translate_social_media', 1);

        // ACF Option Page mappings
        $option_translates = get_option('_pll_option_translates', []);

        // Fetch available models from OpenAI API
        $available_models = $this->fetch_available_models();

        // Get available post types
        $available_post_types = get_post_types(['public' => true], 'objects');

        // Get available taxonomies
        $available_taxonomies = get_taxonomies(['public' => true], 'objects');

        // Pass data to template
        $template_data = [
            'current_api_key' => $current_api_key,
            'current_model' => $current_model,
            'current_post_types' => $current_post_types,
            'current_taxonomies' => $current_taxonomies,
            'available_models' => $available_models,
            'available_post_types' => $available_post_types,
            'available_taxonomies' => $available_taxonomies,
            // RankMath SEO settings
            'enable_rankmath' => $enable_rankmath,
            'rankmath_translate_title' => $rankmath_translate_title,
            'rankmath_translate_description' => $rankmath_translate_description,
            'rankmath_translate_focus_keyword' => $rankmath_translate_focus_keyword,
            'rankmath_translate_social_media' => $rankmath_translate_social_media,
            // ACF Option Page mappings
            'option_translates' => $option_translates
        ];

        // Load template with data
        PLGT_Template_Loader::load('settings.php', $template_data);
    }





    /**
     * Check OpenAI API key
     */
    public function check_openai_key()
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied']);
        }
        check_ajax_referer('plgt_translate', 'nonce');

        $api_key = isset($_POST['api_key']) ? sanitize_text_field($_POST['api_key']) : '';
        if (empty($api_key)) {
            wp_send_json_error(['message' => 'API key is empty']);
        }

        $response = wp_remote_get('https://api.openai.com/v1/models', [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
            ],
            'timeout' => 10,
        ]);

        if (is_wp_error($response)) {
            wp_send_json_error(['message' => 'Request error: ' . $response->get_error_message()]);
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code === 200) {
            wp_send_json_success(['message' => 'Kết nối thành công! API key hợp lệ.']);
        } else {
            $body = wp_remote_retrieve_body($response);
            $msg = 'Kết nối thất bại! Mã lỗi: ' . $code;
            if ($body) {
                $data = json_decode($body, true);
                if (!empty($data['error']['message'])) {
                    $msg .= ' - ' . esc_html($data['error']['message']);
                }
            }
            wp_send_json_error(['message' => $msg]);
        }
    }

    /**
     * Check OpenAI API quota and usage using credit_grants endpoint
     */
    public function check_quota()
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied']);
        }
        check_ajax_referer('plgt_translate', 'nonce');
        $api_key = isset($_POST['api_key']) ? sanitize_text_field($_POST['api_key']) : '';
        if (empty($api_key)) {
            wp_send_json_error(['message' => 'API key is empty']);
        }

        // Check if we have cached data first
        $cached_quota = plgt_get_cached_quota();
        if ($cached_quota) {
            wp_send_json_success($cached_quota);
        }

        // Get current date for billing period
        $current_date = current_time('Y-m-d');
        $start_date = date('Y-m-d', strtotime('first day of this month'));
        $end_date = date('Y-m-d', strtotime('last day of this month'));

        // Get credit grants information
        $credit_response = wp_remote_get('https://api.openai.com/v1/dashboard/billing/credit_grants', [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type' => 'application/json',
            ],
            'timeout' => 15,
        ]);

        if (is_wp_error($credit_response)) {
            wp_send_json_error(['message' => 'Request error: ' . $credit_response->get_error_message()]);
        }
        $credit_code = wp_remote_retrieve_response_code($credit_response);
        if ($credit_code === 200) {
            $credit_body = wp_remote_retrieve_body($credit_response);
            $credit_data = json_decode($credit_body, true);

            // Get usage for current month
            $usage_response = wp_remote_get("https://api.openai.com/v1/usage?start_date={$start_date}&end_date={$end_date}", [
                'headers' => [
                    'Authorization' => 'Bearer ' . $api_key,
                ],
                'timeout' => 15,
            ]);

            $usage_data = null;
            $total_usage = 0;
            $daily_breakdown = [];

            if (!is_wp_error($usage_response) && wp_remote_retrieve_response_code($usage_response) === 200) {
                $usage_body = wp_remote_retrieve_body($usage_response);
                $usage_data = json_decode($usage_body, true);

                if ($usage_data && isset($usage_data['total_usage'])) {
                    $formatted_usage = plgt_format_usage_data($usage_data);
                    $total_usage = $formatted_usage['total_usage'];
                    $daily_breakdown = $formatted_usage['daily_breakdown'];
                }
            }

            // Get billing info
            $billing_response = wp_remote_get('https://api.openai.com/v1/dashboard/billing/subscription', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $api_key,
                ],
                'timeout' => 15,
            ]);

            $billing_data = null;
            if (!is_wp_error($billing_response) && wp_remote_retrieve_response_code($billing_response) === 200) {
                $billing_body = wp_remote_retrieve_body($billing_response);
                $billing_data = json_decode($billing_body, true);
            }

            $result = [
                'total_usage' => round($total_usage, 2),
                'current_date' => $current_date,
                'billing_period' => [
                    'start' => $start_date,
                    'end' => $end_date
                ],
                'billing_data' => $billing_data,
                'daily_breakdown' => $daily_breakdown,
                'credit_grants' => $credit_data
            ];

            // Cache the result
            plgt_cache_quota($result);

            wp_send_json_success($result);
        } else {
            $body = wp_remote_retrieve_body($credit_response);
            $msg = 'Failed to get credit grants information. Error code: ' . $credit_code;
            if ($body) {
                $data = json_decode($body, true);
                if (!empty($data['error']['message'])) {
                    $msg .= ' - ' . esc_html($data['error']['message']);
                }
            }
            wp_send_json_error(['message' => $msg]);
        }
    }

    /**
     * Refresh quota information (bypass cache)
     */
    public function refresh_quota()
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied']);
        }
        check_ajax_referer('plgt_translate', 'nonce');

        $api_key = isset($_POST['api_key']) ? sanitize_text_field($_POST['api_key']) : '';
        if (empty($api_key)) {
            wp_send_json_error(['message' => 'API key is empty']);
        }

        // Clear cache first
        delete_transient('plgt_quota_cache');

        // Get current date for billing period
        $current_date = current_time('Y-m-d');
        $start_date = date('Y-m-d', strtotime('first day of this month'));
        $end_date = date('Y-m-d', strtotime('last day of this month'));

        // Get credit grants information
        $credit_response = wp_remote_get('https://api.openai.com/dashboard/billing/credit_grants', [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type' => 'application/json',
            ],
            'timeout' => 15,
        ]);

        if (is_wp_error($credit_response)) {
            wp_send_json_error(['message' => 'Request error: ' . $credit_response->get_error_message()]);
        }

        $credit_code = wp_remote_retrieve_response_code($credit_response);
        if ($credit_code === 200) {
            $credit_body = wp_remote_retrieve_body($credit_response);
            $credit_data = json_decode($credit_body, true);

            // Get usage for current month
            $usage_response = wp_remote_get("https://api.openai.com/v1/usage?start_date={$start_date}&end_date={$end_date}", [
                'headers' => [
                    'Authorization' => 'Bearer ' . $api_key,
                ],
                'timeout' => 15,
            ]);

            $usage_data = null;
            $total_usage = 0;
            $daily_breakdown = [];

            if (!is_wp_error($usage_response) && wp_remote_retrieve_response_code($usage_response) === 200) {
                $usage_body = wp_remote_retrieve_body($usage_response);
                $usage_data = json_decode($usage_body, true);

                if ($usage_data && isset($usage_data['total_usage'])) {
                    $formatted_usage = plgt_format_usage_data($usage_data);
                    $total_usage = $formatted_usage['total_usage'];
                    $daily_breakdown = $formatted_usage['daily_breakdown'];
                }
            }

            // Get billing info
            $billing_response = wp_remote_get('https://api.openai.com/v1/dashboard/billing/subscription', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $api_key,
                ],
                'timeout' => 15,
            ]);

            $billing_data = null;
            if (!is_wp_error($billing_response) && wp_remote_retrieve_response_code($billing_response) === 200) {
                $billing_body = wp_remote_retrieve_body($billing_response);
                $billing_data = json_decode($billing_body, true);
            }

            $result = [
                'total_usage' => round($total_usage, 2),
                'current_date' => $current_date,
                'billing_period' => [
                    'start' => $start_date,
                    'end' => $end_date
                ],
                'billing_data' => $billing_data,
                'daily_breakdown' => $daily_breakdown,
                'credit_grants' => $credit_data
            ];

            // Cache the result
            plgt_cache_quota($result);

            wp_send_json_success($result);
        } else {
            $body = wp_remote_retrieve_body($credit_response);
            $msg = 'Failed to get credit grants information. Error code: ' . $credit_code;
            if ($body) {
                $data = json_decode($body, true);
                if (!empty($data['error']['message'])) {
                    $msg .= ' - ' . esc_html($data['error']['message']);
                }
            }
            wp_send_json_error(['message' => $msg]);
        }
    }
}
