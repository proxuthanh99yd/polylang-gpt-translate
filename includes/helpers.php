<?php
if (!defined('ABSPATH')) exit;

/**
 * Get OpenAI API key from WordPress options
 * 
 * @return string|false API key or false if not set
 */
function plgt_get_openai_api_key()
{
    return get_option('plgt_openai_api_key', false);
}

/**
 * Check if OpenAI API key is configured
 * 
 * @return bool True if API key is set and valid
 */
function plgt_is_api_key_configured()
{
    $api_key = plgt_get_openai_api_key();
    return !empty($api_key) && preg_match('/^sk-[a-zA-Z0-9]{32,}$/', $api_key);
}

/**
 * Validate OpenAI API key format
 * 
 * @param string $api_key The API key to validate
 * @return bool True if valid format
 */
function plgt_validate_api_key_format($api_key)
{
    return !empty($api_key) && preg_match('/^sk-[a-zA-Z0-9]{32,}$/', $api_key);
}

/**
 * Get plugin settings URL
 * 
 * @return string Settings page URL
 */
function plgt_get_settings_url()
{
    return admin_url('admin.php?page=plgt-settings');
}

/**
 * Get translation tool URL
 * 
 * @return string Translation tool page URL
 */
function plgt_get_translate_url()
{
    return admin_url('admin.php?page=plgt-translate');
}

/**
 * Format usage data for display
 * 
 * @param array $usage_data Usage data from OpenAI API
 * @return array Formatted usage information
 */
function plgt_format_usage_data($usage_data)
{
    $formatted = [
        'total_usage' => 0,
        'daily_breakdown' => [],
        'model_breakdown' => []
    ];

    if (isset($usage_data['daily_costs'])) {
        foreach ($usage_data['daily_costs'] as $daily_cost) {
            $date = $daily_cost['timestamp'];
            $cost = 0;
            $models = [];

            foreach ($daily_cost['line_items'] as $item) {
                $cost += $item['cost'] ?? 0;
                $model = $item['name'] ?? 'Unknown';
                if (!isset($models[$model])) {
                    $models[$model] = 0;
                }
                $models[$model] += $item['cost'] ?? 0;
            }

            $formatted['total_usage'] += $cost;
            $formatted['daily_breakdown'][$date] = [
                'cost' => $cost,
                'models' => $models
            ];
        }
    }

    return $formatted;
}

/**
 * Get cached quota information
 * 
 * @return array|false Cached quota data or false if not available
 */
function plgt_get_cached_quota()
{
    $cached = get_transient('plgt_quota_cache');
    if ($cached && isset($cached['timestamp'])) {
        // Cache valid for 1 hour
        if (time() - $cached['timestamp'] < 3600) {
            return $cached['data'];
        }
    }
    return false;
}

/**
 * Cache quota information
 * 
 * @param array $quota_data Quota data to cache
 * @return void
 */
function plgt_cache_quota($quota_data)
{
    $cache_data = [
        'timestamp' => time(),
        'data' => $quota_data
    ];
    set_transient('plgt_quota_cache', $cache_data, 3600); // Cache for 1 hour
}

function plgt_is_safe_remote_media_url($url, $allowed_host = '', $require_host = false)
{
    $url = esc_url_raw(trim((string)$url));
    if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }

    $parts = wp_parse_url($url);
    if (empty($parts['scheme']) || empty($parts['host'])) {
        return false;
    }

    $scheme = strtolower($parts['scheme']);
    if (!in_array($scheme, ['http', 'https'], true)) {
        return false;
    }

    $host = strtolower($parts['host']);
    $allowed_host = strtolower((string) $allowed_host);
    if (empty($allowed_host)) {
        // Fail closed only when the caller declared a source host is mandatory
        // (cross-site sync). Ordinary in-editor media translation has no source
        // site and must stay lenient.
        if ($require_host) {
            return false;
        }
    } elseif ($host !== $allowed_host) {
        return false;
    }

    $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : gethostbynamel($host);
    if (empty($ips) || !is_array($ips)) {
        return false;
    }

    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
    }

    return $url;
}

function plgt_get_url_host($url)
{
    $parts = wp_parse_url((string)$url);
    return !empty($parts['host']) ? strtolower($parts['host']) : '';
}
