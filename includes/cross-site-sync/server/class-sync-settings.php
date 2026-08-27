<?php

/**
 * Sync Settings
 * Admin settings page for cross-site sync (Web B)
 */

namespace PLGT\CrossSiteSync\Server;

use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

class Sync_Settings
{
    /**
     * Register settings
     */
    public static function register_settings()
    {
        // Register settings section
        add_settings_section(
            'plgt_sync_settings_section',
            'Cross-Site Sync Settings',
            [__CLASS__, 'render_section_description'],
            'plgt_settings'
        );

        // IP Whitelist
        add_settings_field(
            'plgt_sync_ip_whitelist',
            'IP Whitelist',
            [__CLASS__, 'render_ip_whitelist_field'],
            'plgt_settings',
            'plgt_sync_settings_section'
        );
        register_setting('plgt_settings', 'plgt_sync_ip_whitelist', [
            'sanitize_callback' => [__CLASS__, 'sanitize_ip_whitelist']
        ]);

        // Web A Public Key (pre-configure)
        add_settings_field(
            'plgt_sync_web_a_public_key',
            'Web A Public Key',
            [__CLASS__, 'render_web_a_public_key_field'],
            'plgt_settings',
            'plgt_sync_settings_section'
        );
        register_setting('plgt_settings', 'plgt_sync_web_a_public_key', [
            'sanitize_callback' => [__CLASS__, 'sanitize_public_key']
        ]);

        // Store Client Keys (optional)
        add_settings_field(
            'plgt_sync_store_client_keys',
            'Store Client Public Keys',
            [__CLASS__, 'render_store_client_keys_field'],
            'plgt_settings',
            'plgt_sync_settings_section'
        );
        register_setting('plgt_settings', 'plgt_sync_store_client_keys', [
            'sanitize_callback' => [__CLASS__, 'sanitize_checkbox']
        ]);

        // Sync Logging
        add_settings_field(
            'plgt_sync_enable_logging',
            'Enable Sync Logging',
            [__CLASS__, 'render_enable_logging_field'],
            'plgt_settings',
            'plgt_sync_settings_section'
        );
        register_setting('plgt_settings', 'plgt_sync_enable_logging', [
            'sanitize_callback' => [__CLASS__, 'sanitize_checkbox']
        ]);

        // Handle key management actions
        add_action('admin_init', [__CLASS__, 'handle_key_actions']);
    }

    /**
     * Render section description
     */
    public static function render_section_description()
    {
        echo '<p>Configure cross-site sync settings for receiving sync requests from Web A.</p>';
        echo '<p><strong>Note:</strong> Incoming requests are verified against the Web A public key configured below. The <code>X-Public-Key</code> request header is ignored for authentication.</p>';
    }

    /**
     * Render Web A Public Key field
     */
    public static function render_web_a_public_key_field()
    {
        $value = get_option('plgt_sync_web_a_public_key', '');
?>
        <textarea
            name="plgt_sync_web_a_public_key"
            id="plgt_sync_web_a_public_key"
            rows="8"
            cols="80"
            class="large-text code"
            placeholder="-----BEGIN PUBLIC KEY-----&#10;...&#10;-----END PUBLIC KEY-----"><?php echo esc_textarea($value); ?></textarea>
        <p class="description">
            <strong>Required:</strong> Only requests signed with the matching private key are accepted.<br>
            <strong>Warning:</strong> If left empty, ALL incoming sync requests are rejected with 403. The <code>X-Public-Key</code> request header is no longer trusted for authentication.<br>
            <strong>How to get:</strong> Copy the public key from Web A's settings page (Cross-Site Sync Client plugin).
        </p>
    <?php
    }

    /**
     * Render IP whitelist field
     */
    public static function render_ip_whitelist_field()
    {
        $value = get_option('plgt_sync_ip_whitelist', '');
        $ip_whitelist = !empty($value) ? explode("\n", $value) : [];
    ?>
        <textarea name="plgt_sync_ip_whitelist" id="plgt_sync_ip_whitelist" rows="5" cols="50" class="large-text code"
            placeholder="192.168.1.1&#10;10.0.0.1"><?php echo esc_textarea($value); ?></textarea>
        <p class="description">
            Enter IP addresses (one per line) that are allowed to sync. Leave empty to allow all IPs.<br>
            Current IP: <code><?php echo esc_html($_SERVER['REMOTE_ADDR'] ?? 'Unknown'); ?></code>
        </p>
    <?php
    }

    /**
     * Render store client keys field
     */
    public static function render_store_client_keys_field()
    {
        $value = get_option('plgt_sync_store_client_keys', '0');
    ?>
        <label>
            <input type="checkbox" name="plgt_sync_store_client_keys" value="1" <?php checked($value, '1'); ?> />
            Automatically store client public keys when sync requests are received
        </label>
        <p class="description">
            When enabled, public keys from Web A will be stored for future reference.
        </p>
    <?php
    }

    /**
     * Render enable logging field
     */
    public static function render_enable_logging_field()
    {
        $value = get_option('plgt_sync_enable_logging', '1');
    ?>
        <label>
            <input type="checkbox" name="plgt_sync_enable_logging" value="1" <?php checked($value, '1'); ?> />
            Enable detailed logging for sync operations
        </label>
        <p class="description">
            When enabled, all sync operations will be logged to the cross_site_sync log channel.
        </p>
    <?php
    }

    /**
     * Sanitize public key
     * 
     * @param string $input Raw input
     * @return string Sanitized input
     */
    public static function sanitize_public_key($input)
    {
        if (empty($input)) {
            return '';
        }

        // Remove any extra whitespace
        $input = trim($input);

        // Basic validation - check if it looks like a public key
        if (strpos($input, 'BEGIN PUBLIC KEY') === false && strpos($input, 'BEGIN RSA PUBLIC KEY') === false) {
            // Not a valid public key format, but allow it (might be in different format)
            return $input;
        }

        return $input;
    }

    /**
     * Sanitize IP whitelist
     * 
     * @param string $input Raw input
     * @return string Sanitized input
     */
    public static function sanitize_ip_whitelist($input)
    {
        if (empty($input)) {
            return '';
        }

        $ips = explode("\n", $input);
        $sanitized_ips = [];

        foreach ($ips as $ip) {
            $ip = trim($ip);
            if (!empty($ip) && filter_var($ip, FILTER_VALIDATE_IP)) {
                $sanitized_ips[] = $ip;
            }
        }

        return implode("\n", $sanitized_ips);
    }

    /**
     * Sanitize checkbox setting
     *
     * @param mixed $input Raw input
     * @return string Sanitized checkbox value
     */
    public static function sanitize_checkbox($input)
    {
        return $input === '1' || $input === 1 || $input === true ? '1' : '0';
    }

    /**
     * Handle key management actions
     */
    public static function handle_key_actions()
    {
        // View stored client keys
        if (isset($_GET['plgt_action']) && $_GET['plgt_action'] === 'view_client_keys' && current_user_can('manage_options')) {
            self::render_client_keys_page();
        }

        // Delete client key
        if (isset($_POST['plgt_delete_client_key']) && current_user_can('manage_options') && check_admin_referer('plgt_delete_client_key')) {
            $source_site = sanitize_text_field(wp_unslash($_POST['source_site'] ?? ''));
            if (!empty($source_site)) {
                $key = 'plgt_sync_client_key_' . md5($source_site);
                delete_option($key);
                PLGT_Logger::cross_site_sync('Client public key deleted', [
                    'source_site' => $source_site
                ], 'info');
                add_action('admin_notices', function () {
                    echo '<div class="notice notice-success"><p>Client public key deleted successfully.</p></div>';
                });
            }
        }
    }

    /**
     * Render client keys management page
     */
    public static function render_client_keys_page()
    {
        // Get all stored client keys
        global $wpdb;
        $keys = $wpdb->get_results(
            "SELECT option_name, option_value 
             FROM {$wpdb->options} 
             WHERE option_name LIKE 'plgt_sync_client_key_%'",
            OBJECT
        );

    ?>
        <div class="wrap">
            <h1>Stored Client Public Keys</h1>
            <p>These are public keys from Web A sites that have synced to this site.</p>

            <?php if (empty($keys)): ?>
                <p><em>No client keys stored yet.</em></p>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th>Source Site</th>
                            <th>Public Key</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($keys as $key_option): ?>
                            <?php
                            // Extract source site from option name
                            $hash = str_replace('plgt_sync_client_key_', '', $key_option->option_name);
                            // We can't reverse the hash, but we can show the hash
                            $source_site = 'Site (hash: ' . substr($hash, 0, 8) . '...)';
                            ?>
                            <tr>
                                <td><?php echo esc_html($source_site); ?></td>
                                <td>
                                    <textarea readonly style="width: 100%; height: 80px; font-family: monospace; font-size: 11px;">
<?php echo esc_textarea($key_option->option_value); ?>
                                    </textarea>
                                </td>
                                <td>
                                    <form method="post" style="display: inline;">
                                        <?php wp_nonce_field('plgt_delete_client_key'); ?>
                                        <input type="hidden" name="source_site" value="<?php echo esc_attr($hash); ?>">
                                        <button type="submit" name="plgt_delete_client_key" class="button button-small"
                                            onclick="return confirm('Are you sure you want to delete this key?');">
                                            Delete
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <p>
                <a href="<?php echo admin_url('admin.php?page=plgt_settings'); ?>" class="button">
                    Back to Settings
                </a>
            </p>
        </div>
<?php
        exit; // Prevent default settings page from loading
    }

    /**
     * Get IP whitelist as array
     * 
     * @return array
     */
    public static function get_ip_whitelist()
    {
        $value = get_option('plgt_sync_ip_whitelist', '');
        if (empty($value)) {
            return [];
        }

        $ips = explode("\n", $value);
        $sanitized_ips = [];

        foreach ($ips as $ip) {
            $ip = trim($ip);
            if (!empty($ip) && filter_var($ip, FILTER_VALIDATE_IP)) {
                $sanitized_ips[] = $ip;
            }
        }

        return $sanitized_ips;
    }

    /**
     * Check if logging is enabled
     * 
     * @return bool
     */
    public static function is_logging_enabled()
    {
        return get_option('plgt_sync_enable_logging', '1') === '1';
    }

    /**
     * Check if client keys should be stored
     * 
     * @return bool
     */
    public static function should_store_client_keys()
    {
        return get_option('plgt_sync_store_client_keys', '0') === '1';
    }

    /**
     * Get pre-configured Web A public key
     * 
     * @return string|false Public key or false
     */
    public static function get_web_a_public_key()
    {
        $key = get_option('plgt_sync_web_a_public_key', '');
        return !empty($key) ? $key : false;
    }
}
