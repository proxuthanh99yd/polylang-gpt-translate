<?php

/**
 * Sync REST API
 * REST API endpoint for receiving sync requests from Web A
 */

namespace PLGT\CrossSiteSync\Server;

use PLGT\PLGT_Logger;
use PLGT\CrossSiteSync\Server\Sync_Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if (!defined('ABSPATH')) {
    exit;
}

class Sync_REST_API
{
    /**
     * Register REST API routes
     */
    public static function register_routes()
    {
        register_rest_route('plgt/v1', '/sync', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [__CLASS__, 'handle_sync_request'],
            'permission_callback' => '__return_true', // We'll handle auth manually
        ]);

        register_rest_route('plgt/v1', '/sync/public-key', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [__CLASS__, 'get_public_key'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('plgt/v1', '/sync-taxonomy', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [__CLASS__, 'handle_sync_taxonomy_request'],
            'permission_callback' => '__return_true', // We'll handle auth manually
        ]);
    }

    /**
     * Handle sync request
     * 
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public static function handle_sync_request(WP_REST_Request $request)
    {
        // Increase execution time limit for sync operations
        // Translation process can take time, especially with many ACF fields and GPT API calls
        @set_time_limit(300); // 5 minutes
        @ini_set('max_execution_time', 300);

        PLGT_Logger::cross_site_sync('Sync request received', [
            'method' => $request->get_method(),
            'headers' => self::get_safe_headers_for_log($request)
        ], 'info');

        // 1. Verify authentication
        $auth_result = self::verify_authentication($request);
        if (is_wp_error($auth_result)) {
            return $auth_result;
        }

        // 2. Parse request body
        $data = json_decode($request->get_body(), true);
        if (!$data || json_last_error() !== JSON_ERROR_NONE) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Invalid JSON in request body', [
                    'error' => json_last_error_msg()
                ], 'error');
            }
            return new WP_Error('invalid_json', 'Invalid JSON in request body', ['status' => 400]);
        }

        // 3. Validate required fields
        $validation_result = self::validate_sync_data($data);
        if (is_wp_error($validation_result)) {
            return $validation_result;
        }

        // 4. Import data with explicit taxonomy and ACF entity policies
        $taxonomy_sync_policy = isset($data['taxonomy_sync_policy']) ? sanitize_key($data['taxonomy_sync_policy']) : 'skip';
        if (!in_array($taxonomy_sync_policy, ['skip', 'import'], true)) {
            $taxonomy_sync_policy = 'skip';
        }

        $acf_entity_sync_policy = isset($data['acf_entity_sync_policy']) ? sanitize_key($data['acf_entity_sync_policy']) : 'skip';
        if (!in_array($acf_entity_sync_policy, ['skip', 'import'], true)) {
            $acf_entity_sync_policy = 'skip';
        }

        $data['taxonomy_sync_policy'] = $taxonomy_sync_policy;
        $data['skip_taxonomies'] = $taxonomy_sync_policy === 'skip';
        $data['acf_entity_sync_policy'] = $acf_entity_sync_policy;
        $data['skip_acf_entity_fields'] = $acf_entity_sync_policy === 'skip';

        PLGT_Logger::cross_site_sync('Sync import policies set', [
            'skip_taxonomies' => $data['skip_taxonomies'],
            'taxonomy_sync_policy' => $data['taxonomy_sync_policy'],
            'acf_entity_sync_policy' => $data['acf_entity_sync_policy'],
            'skip_acf_entity_fields' => $data['skip_acf_entity_fields']
        ], 'info');

        $importer = new Data_Importer();
        $result = $importer->import_post($data);

        if (is_wp_error($result)) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Import failed', [
                    'error' => $result->get_error_message()
                ], 'error');
            }
            return $result;
        }

        // 4.5. Set post language (before translation)
        $source_lang = $data['source_lang'] ?? 'ja';
        $target_lang = $data['target_main_lang'] ?? 'vi';

        // Validate target language code
        $is_valid_lang = false;
        if (function_exists('pll_languages_list')) {
            $available_langs = pll_languages_list(['fields' => 'slug']);
            $is_valid_lang = in_array($target_lang, $available_langs);
        }

        $lang_set = false;
        $sync_warnings = [];

        if (!$is_valid_lang) {
            $sync_warnings[] = 'invalid_target_language';
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Invalid target language code', [
                    'post_id' => $result['post_id'],
                    'target_lang' => $target_lang,
                    'available_langs' => $available_langs ?? []
                ], 'warning');
            }
        }

        // Set post language to target language
        if (function_exists('pll_set_post_language') && $is_valid_lang) {
            // Check current language first
            $current_lang = function_exists('pll_get_post_language') ? pll_get_post_language($result['post_id']) : null;

            if ($current_lang && $current_lang !== $target_lang) {
                // Post already has a different language, try to set it anyway
                $lang_set = pll_set_post_language($result['post_id'], $target_lang);
            } elseif (!$current_lang) {
                // Post has no language, set it
                $lang_set = pll_set_post_language($result['post_id'], $target_lang);
            } else {
                // Post already has the correct language
                $lang_set = true;
            }

            if (!$lang_set) {
                $sync_warnings[] = 'post_language_not_set';
            }

            if (Sync_Settings::is_logging_enabled()) {
                if ($lang_set) {
                    PLGT_Logger::cross_site_sync('Post language set', [
                        'post_id' => $result['post_id'],
                        'target_lang' => $target_lang,
                        'previous_lang' => $current_lang
                    ], 'info');
                } else {
                    PLGT_Logger::cross_site_sync('Failed to set post language', [
                        'post_id' => $result['post_id'],
                        'target_lang' => $target_lang,
                        'current_lang' => $current_lang
                    ], 'warning');
                }
            }
        } elseif (!$is_valid_lang) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Skipping language set - invalid language code', [
                    'post_id' => $result['post_id'],
                    'target_lang' => $target_lang
                ], 'error');
            }
        } else {
            $sync_warnings[] = 'post_language_setter_unavailable';
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Skipping language set - Polylang setter unavailable', [
                    'post_id' => $result['post_id'],
                    'target_lang' => $target_lang
                ], 'warning');
            }
        }

        // 5. Translate post
        $translation_service = new Translation_Service();

        $translate_result = $translation_service->translate_post(
            $result['post_id'],
            $source_lang,
            $target_lang
        );

        if (is_wp_error($translate_result)) {
            $sync_warnings[] = 'post_translation_failed';
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Translation failed', [
                    'post_id' => $result['post_id'],
                    'error' => $translate_result->get_error_message()
                ], 'error');
            }
        }

        // 6. Return response
        $post = get_post($result['post_id']);
        $post_url = get_permalink($result['post_id']);
        $is_complete = empty($sync_warnings);

        if (Sync_Settings::is_logging_enabled()) {
            PLGT_Logger::cross_site_sync($is_complete ? 'Sync completed successfully' : 'Sync completed with warnings', [
                'post_id' => $result['post_id'],
                'source_post_id' => $data['source_post_id'] ?? 0,
                'source_site' => $data['source_site'] ?? '',
                'warnings' => $sync_warnings
            ], $is_complete ? 'info' : 'warning');
        }

        return new WP_REST_Response([
            'success' => $is_complete,
            'data' => [
                'post_id' => $result['post_id'],
                'post_url' => $post_url,
                'post_title' => $post ? $post->post_title : '',
                'message' => $is_complete ? 'Post synced and translated successfully' : 'Post synced with warnings',
                'warnings' => $sync_warnings
            ]
        ], $is_complete ? 200 : 207);
    }

    /**
     * Handle taxonomy sync request
     * 
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public static function handle_sync_taxonomy_request(WP_REST_Request $request)
    {
        // Increase execution time limit for sync operations
        @set_time_limit(300); // 5 minutes
        @ini_set('max_execution_time', 300);

        PLGT_Logger::cross_site_sync('Taxonomy sync request received', [
            'method' => $request->get_method(),
            'headers' => self::get_safe_headers_for_log($request)
        ], 'info');

        // 1. Verify authentication
        $auth_result = self::verify_authentication($request);
        if (is_wp_error($auth_result)) {
            return $auth_result;
        }

        // 2. Parse request body
        $data = json_decode($request->get_body(), true);
        if (!$data || json_last_error() !== JSON_ERROR_NONE) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Invalid JSON in taxonomy sync request body', [
                    'error' => json_last_error_msg()
                ], 'error');
            }
            return new WP_Error('invalid_json', 'Invalid JSON in request body', ['status' => 400]);
        }

        // 3. Validate required fields
        if (empty($data['term_data']) || empty($data['term_data']['taxonomy'])) {
            return new WP_Error('missing_fields', 'Missing required fields: term_data, taxonomy', ['status' => 400]);
        }

        if (empty($data['source_site']) || !is_string($data['source_site']) || !filter_var($data['source_site'], FILTER_VALIDATE_URL)) {
            return new WP_Error('missing_fields', 'source_site must be a valid URL', ['status' => 400]);
        }

        // 4. ACF entity-field policy (mirrors the post route)
        $acf_entity_sync_policy = sanitize_key($data['acf_entity_sync_policy'] ?? '');
        if (!in_array($acf_entity_sync_policy, ['skip', 'import'], true)) {
            $acf_entity_sync_policy = 'skip';
        }
        $data['acf_entity_sync_policy'] = $acf_entity_sync_policy;
        $data['skip_acf_entity_fields'] = $acf_entity_sync_policy === 'skip';

        // 5. Import taxonomy term
        $importer = new Data_Importer();
        $result = $importer->import_taxonomy_term($data);

        if (is_wp_error($result)) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Taxonomy import failed', [
                    'error' => $result->get_error_message()
                ], 'error');
            }
            return $result;
        }

        // 5. Set term language (before translation)
        $source_lang = $data['source_lang'] ?? 'ja';
        $target_lang = $data['target_main_lang'] ?? 'vi';
        $term_id = $result['term_id'];

        $term_warnings = [];
        if (function_exists('pll_set_term_language')) {
            $is_valid_lang = false;
            if (function_exists('pll_languages_list')) {
                $languages = pll_languages_list(['fields' => 'slug']);
                $is_valid_lang = in_array($target_lang, $languages);
            }

            if ($is_valid_lang) {
                $current_lang = pll_get_term_language($term_id);
                $term_lang_set = pll_set_term_language($term_id, $target_lang);

                if ($term_lang_set) {
                    if (Sync_Settings::is_logging_enabled()) {
                        PLGT_Logger::cross_site_sync('Term language set', [
                            'term_id' => $term_id,
                            'target_lang' => $target_lang,
                            'previous_lang' => $current_lang
                        ], 'info');
                    }
                } else {
                    $term_warnings[] = 'term_language_not_set';
                    if (Sync_Settings::is_logging_enabled()) {
                        PLGT_Logger::cross_site_sync('Failed to set term language', [
                            'term_id' => $term_id,
                            'target_lang' => $target_lang,
                            'previous_lang' => $current_lang
                        ], 'warning');
                    }
                }
            } else {
                $term_warnings[] = 'invalid_target_language';
            }
        } else {
            $term_warnings[] = 'term_language_setter_unavailable';
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Skipping term language set - Polylang setter unavailable', [
                    'term_id' => $term_id,
                    'target_lang' => $target_lang
                ], 'warning');
            }
        }

        // 6. Translate term
        $translation_service = new Translation_Service();

        $translate_result = $translation_service->translate_taxonomy_term(
            $term_id,
            $source_lang,
            $target_lang
        );

        if (is_wp_error($translate_result)) {
            $term_warnings[] = 'term_translation_failed';
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Taxonomy translation failed', [
                    'term_id' => $term_id,
                    'error' => $translate_result->get_error_message()
                ], 'warning');
            }
        } else {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Taxonomy translation completed', [
                    'term_id' => $term_id,
                    'source_lang' => $source_lang,
                    'target_lang' => $target_lang
                ], 'info');
            }
        }

        // 7. Get term URL
        $term = get_term($term_id);
        $term_url = '';
        if ($term && !is_wp_error($term)) {
            $term_url = get_term_link($term);
        }

        $is_complete = empty($term_warnings);

        return new WP_REST_Response([
            'success' => $is_complete,
            'data' => [
                'term_id' => $term_id,
                'term_url' => $term_url,
                'term_name' => $term && !is_wp_error($term) ? $term->name : '',
                'message' => $is_complete ? 'Term synced and translated successfully' : 'Term synced with warnings',
                'warnings' => $term_warnings,
            ]
        ], $is_complete ? 200 : 207);
    }

    private static function get_safe_headers_for_log(WP_REST_Request $request)
    {
        $headers = $request->get_headers();
        // WP canonicalizes header keys: strtolower + '-' => '_' (canonicalize_header_name()).
        $sensitive_headers = ['x_signature', 'x_public_key', 'x_nonce', 'authorization', 'cookie'];

        foreach ($headers as $name => $value) {
            $normalized_name = str_replace('-', '_', strtolower($name));
            if (in_array($normalized_name, $sensitive_headers, true)) {
                $headers[$name] = ['[redacted]'];
            }
        }

        return $headers;
    }

    /**
     * Verify authentication
     *
     * @param WP_REST_Request $request Request object
     * @return true|WP_Error
     */
    private static function verify_authentication(WP_REST_Request $request)
    {
        // Get headers
        $timestamp = $request->get_header('X-Timestamp');
        $nonce = $request->get_header('X-Nonce');
        $signature = $request->get_header('X-Signature');
        $source_site = $request->get_header('X-Source-Site');
        $body = $request->get_body();

        // Validate required headers (public key can be in header or pre-configured)
        if (empty($timestamp) || empty($nonce) || empty($signature)) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Authentication failed: Missing required headers', [
                    'headers' => self::get_safe_headers_for_log($request)
                ], 'warning');
            }
            return new WP_Error('rest_forbidden', __('Missing required authentication headers.', 'polylang-gpt-translate'), ['status' => 403]);
        }

        // 1. Validate timestamp (prevent replay attacks)
        $current_time = time();
        $timestamp_int = (int)$timestamp;
        if (abs($current_time - $timestamp_int) > 300) { // 5 minutes tolerance
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Authentication failed: Timestamp out of range', [
                    'timestamp' => $timestamp,
                    'current_time' => $current_time
                ], 'warning');
            }
            return new WP_Error('rest_forbidden', __('Timestamp is too old or in the future.', 'polylang-gpt-translate'), ['status' => 403]);
        }

        // 2. Check nonce (prevent replay attacks)
        $nonce_transient_key = 'plgt_sync_nonce_' . md5($nonce);
        if (get_transient($nonce_transient_key)) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Authentication failed: Nonce already used', [
                    'nonce_hash' => md5($nonce)
                ], 'warning');
            }
            return new WP_Error('rest_forbidden', __('Nonce has already been used.', 'polylang-gpt-translate'), ['status' => 403]);
        }
        // 3. Get public key - PINNED KEY ONLY (fail closed).
        // Never trust a public key delivered in the same request it authenticates:
        // an attacker could sign with their own keypair and supply its public half.
        $public_key_decoded = Sync_Settings::get_web_a_public_key();
        if (empty($public_key_decoded)) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Authentication failed: Web A public key is not configured', [], 'warning');
            }
            return new WP_Error('rest_forbidden', __('Web A public key is not configured. Please contact the site administrator.', 'polylang-gpt-translate'), ['status' => 403]);
        }

        // 4. Verify RSA Signature
        $data_to_verify = $timestamp . $nonce . $body;
        if (!RSA_Key_Manager::verify_signature($data_to_verify, $signature, $public_key_decoded)) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Authentication failed: Invalid RSA signature', [
                    'signature_hash' => md5($signature),
                    'public_key_hash' => md5($public_key_decoded)
                ], 'warning');
            }
            return new WP_Error('rest_forbidden', __('Invalid signature.', 'polylang-gpt-translate'), ['status' => 403]);
        }

        // 5. Optional: IP Whitelist
        $ip_whitelist = Sync_Settings::get_ip_whitelist();
        if (!empty($ip_whitelist)) {
            $client_ip = $_SERVER['REMOTE_ADDR'] ?? '';
            if (!in_array($client_ip, $ip_whitelist)) {
                if (Sync_Settings::is_logging_enabled()) {
                    PLGT_Logger::cross_site_sync('Authentication failed: IP not whitelisted', [
                        'client_ip' => $client_ip
                    ], 'warning');
                }
                return new WP_Error('rest_forbidden', __('Client IP not allowed.', 'polylang-gpt-translate'), ['status' => 403]);
            }
        }

        set_transient($nonce_transient_key, true, 600); // Store nonce for 10 minutes

        // Optional: Store client public key
        if (!empty($source_site) && Sync_Settings::should_store_client_keys()) {
            RSA_Key_Manager::store_client_public_key($source_site, $public_key_decoded);
        }

        if (Sync_Settings::is_logging_enabled()) {
            PLGT_Logger::cross_site_sync('Authentication successful', [
                'source_site' => $source_site
            ], 'info');
        }

        return true;
    }

    /**
     * Validate sync data
     * 
     * @param array $data Sync data
     * @return true|WP_Error
     */
    private static function validate_sync_data($data)
    {
        $required_fields = ['post_data', 'source_site', 'source_post_id'];

        foreach ($required_fields as $field) {
            if (!isset($data[$field])) {
                return new WP_Error('missing_field', "Missing required field: {$field}", ['status' => 400]);
            }
        }

        if (empty($data['post_data']['post_title'])) {
            return new WP_Error('invalid_data', 'Post title is required', ['status' => 400]);
        }

        if (!is_string($data['source_site']) || !filter_var($data['source_site'], FILTER_VALIDATE_URL)) {
            return new WP_Error('invalid_data', 'source_site must be a valid URL', ['status' => 400]);
        }

        return true;
    }

    /**
     * Get server's public key (for testing)
     * 
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public static function get_public_key(WP_REST_Request $request)
    {
        // This endpoint can return server's public key if needed
        // For now, just return success (client uses its own keys)
        return new WP_REST_Response([
            'success' => true,
            'message' => 'This endpoint is for connection testing. Client uses its own RSA key pair.'
        ], 200);
    }
}
