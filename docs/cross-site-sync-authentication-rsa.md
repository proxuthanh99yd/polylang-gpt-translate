# Cross-Site Sync - RSA-Based Authentication

## Tổng quan

Sử dụng **RSA Signature** cho authentication giữa Web A và Web B. Đây là phương pháp an toàn nhất vì:
- **Asymmetric encryption**: Không cần share secret key
- **Digital signature**: Verify data integrity
- **Non-repudiation**: Không thể từ chối đã gửi request
- **Industry standard**: Được sử dụng rộng rãi

---

## Cách hoạt động

### Flow

1. **Web B** tạo RSA key pair (Private + Public key)
2. **Web B** lưu Private key (bí mật)
3. **Web B** share Public key cho **Web A**
4. **Web A** dùng Public key để tạo signature
5. **Web B** dùng Private key để verify signature

### Lưu ý

- **Web B** (Server): Giữ Private key
- **Web A** (Client): Nhận Public key từ Web B
- Signature được tạo từ: `timestamp + nonce + request_body`
- Signature được verify bằng Public key

---

## Implementation

### Phase 1: Key Generation (Web B)

#### File: `includes/cross-site-sync/server/class-rsa-key-manager.php`

```php
<?php
namespace PLGT\CrossSiteSync\Server;

use PLGT\PLGT_Logger;

class RSA_Key_Manager {
    /**
     * Generate RSA key pair
     * 
     * @return array ['private_key', 'public_key']
     */
    public static function generate_key_pair() {
        $config = [
            "digest_alg" => "sha256",
            "private_key_bits" => 2048,
            "private_key_type" => OPENSSL_KEYTYPE_RSA,
        ];
        
        $resource = openssl_pkey_new($config);
        if (!$resource) {
            throw new \Exception('Failed to generate RSA key pair');
        }
        
        // Export private key
        openssl_pkey_export($resource, $private_key);
        
        // Get public key
        $public_key_details = openssl_pkey_get_details($resource);
        $public_key = $public_key_details["key"];
        
        return [
            'private_key' => $private_key,
            'public_key' => $public_key
        ];
    }
    
    /**
     * Save keys to database
     */
    public static function save_keys($private_key, $public_key) {
        // Encrypt private key before storing
        $encrypted_private = self::encrypt_private_key($private_key);
        
        update_option('plgt_sync_rsa_private_key', $encrypted_private);
        update_option('plgt_sync_rsa_public_key', $public_key);
        
        PLGT_Logger::general('RSA keys generated and saved', [], 'info');
    }
    
    /**
     * Get public key (for sharing with Web A)
     */
    public static function get_public_key() {
        return get_option('plgt_sync_rsa_public_key', '');
    }
    
    /**
     * Get private key (decrypted)
     */
    public static function get_private_key() {
        $encrypted = get_option('plgt_sync_rsa_private_key', '');
        if (empty($encrypted)) {
            return '';
        }
        return self::decrypt_private_key($encrypted);
    }
    
    /**
     * Encrypt private key before storing
     */
    private static function encrypt_private_key($private_key) {
        // Use WordPress salt for encryption
        $key = wp_salt('auth');
        $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length('aes-256-cbc'));
        $encrypted = openssl_encrypt($private_key, 'aes-256-cbc', $key, 0, $iv);
        return base64_encode($iv . $encrypted);
    }
    
    /**
     * Decrypt private key
     */
    private static function decrypt_private_key($encrypted) {
        $key = wp_salt('auth');
        $data = base64_decode($encrypted);
        $iv_length = openssl_cipher_iv_length('aes-256-cbc');
        $iv = substr($data, 0, $iv_length);
        $encrypted_data = substr($data, $iv_length);
        return openssl_decrypt($encrypted_data, 'aes-256-cbc', $key, 0, $iv);
    }
    
    /**
     * Verify signature using client's public key
     * 
     * @param string $data Original data
     * @param string $signature Base64 encoded signature
     * @param string $public_key Client's public key (from header)
     * @return bool
     */
    public static function verify_signature($data, $signature, $public_key) {
        if (empty($public_key)) {
            return false;
        }
        
        // Decode signature from base64
        $signature_binary = base64_decode($signature);
        
        // Verify signature with client's public key
        $result = openssl_verify($data, $signature_binary, $public_key, OPENSSL_ALGO_SHA256);
        
        return $result === 1; // 1 = valid, 0 = invalid, -1 = error
    }
    
    /**
     * Get server's private key (for other purposes, not signature verification)
     */
    public static function get_private_key() {
        $encrypted = get_option('plgt_sync_rsa_private_key', '');
        if (empty($encrypted)) {
            return '';
        }
        return self::decrypt_private_key($encrypted);
    }
}
```

### Phase 2: Web A - Client với RSA Signature

#### File: `includes/cross-site-sync/client/class-rsa-signer.php`

```php
<?php
namespace PLGT\CrossSiteSync\Client;

use PLGT\PLGT_Logger;

class RSA_Signer {
    /**
     * Get public key from Web B
     */
    public static function get_public_key_from_server($target_url) {
        // Try to get from cache first
        $cached_key = get_transient('plgt_sync_rsa_public_key');
        if ($cached_key) {
            return $cached_key;
        }
        
        // Fetch from Web B
        $response = wp_remote_get($target_url . '/wp-json/plgt/v1/sync/public-key', [
            'timeout' => 10
        ]);
        
        if (is_wp_error($response)) {
            PLGT_Logger::general('Failed to fetch public key', [
                'error' => $response->get_error_message()
            ], 'error');
            return false;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (empty($data['public_key'])) {
            return false;
        }
        
        // Cache for 24 hours
        set_transient('plgt_sync_rsa_public_key', $data['public_key'], DAY_IN_SECONDS);
        
        return $data['public_key'];
    }
    
    /**
     * Create RSA signature using client's private key
     * 
     * @param string $data Data to sign (timestamp + nonce + body)
     * @param string $private_key Client's private key
     * @return string|false Base64 encoded signature
     */
    public static function create_signature($data, $private_key) {
        $signature = '';
        if (!openssl_sign($data, $signature, $private_key, OPENSSL_ALGO_SHA256)) {
            return false;
        }
        return base64_encode($signature);
    }
    
    /**
     * Get client's private key (stored in Web A)
     */
    public static function get_client_private_key() {
        // Get from options (should be encrypted)
        $encrypted = get_option('plgt_sync_client_private_key', '');
        if (empty($encrypted)) {
            return false;
        }
        return self::decrypt_private_key($encrypted);
    }
    
    /**
     * Decrypt private key
     */
    private static function decrypt_private_key($encrypted) {
        $key = wp_salt('auth');
        $data = base64_decode($encrypted);
        $iv_length = openssl_cipher_iv_length('aes-256-cbc');
        $iv = substr($data, 0, $iv_length);
        $encrypted_data = substr($data, $iv_length);
        return openssl_decrypt($encrypted_data, 'aes-256-cbc', $key, 0, $iv);
    }
}
```

### Phase 3: Web A - Sync Client với RSA

#### File: `includes/cross-site-sync/client/class-sync-client-rsa.php`

```php
<?php
namespace PLGT\CrossSiteSync\Client;

use PLGT\CrossSiteSync\Sync_Config;
use PLGT\CrossSiteSync\Client\RSA_Signer;
use PLGT\PLGT_Logger;

class Sync_Client_RSA {
    public function sync_post($post_id) {
        $exporter = new Data_Exporter();
        $data = $exporter->export_post($post_id);
        
        if (!$data) {
            return new \WP_Error('export_failed', 'Failed to export post data');
        }
        
        $target_url = Sync_Config::get_target_site_url();
        if (empty($target_url)) {
            return new \WP_Error('config_missing', 'Target site URL is not configured');
        }
        
        // Get client's private key (Web A signs with its own private key)
        $private_key = RSA_Signer::get_client_private_key();
        if (!$private_key) {
            return new \WP_Error('no_private_key', 'Client private key not found. Please generate key pair first.');
        }
        
        // Prepare request data
        $timestamp = time();
        $nonce = wp_generate_password(32, false);
        $body = json_encode($data);
        
        // Create signature data
        $signature_data = $timestamp . $nonce . $body;
        
        // Create signature with client's private key
        $signature = RSA_Signer::create_signature($signature_data, $private_key);
        if (!$signature) {
            return new \WP_Error('signature_failed', 'Failed to create signature');
        }
        
        // Get client's public key to send to server (for verification)
        $client_public_key = get_option('plgt_sync_client_public_key', '');
        
        // Send request
        $endpoint = trailingslashit($target_url) . 'wp-json/plgt/v1/sync';
        
        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Content-Type' => 'application/json',
                'X-Timestamp' => $timestamp,
                'X-Nonce' => $nonce,
                'X-Signature' => $signature,
                'X-Public-Key' => base64_encode($client_public_key), // Send public key for verification
                'X-Source-Site' => home_url()
            ],
            'body' => $body,
            'timeout' => 60
        ]);
        
        if (is_wp_error($response)) {
            PLGT_Logger::general('Cross-site sync: Network error', [
                'post_id' => $post_id,
                'error' => $response->get_error_message()
            ], 'error');
            return $response;
        }
        
        $response_body = wp_remote_retrieve_body($response);
        $result = json_decode($response_body, true);
        
        if (!empty($result['success'])) {
            PLGT_Logger::general('Cross-site sync: Success', [
                'post_id' => $post_id,
                'target_post_id' => $result['data']['post_id'] ?? 0
            ], 'info');
            
            // Store sync info
            update_post_meta($post_id, '_plgt_synced_to', $target_url);
            update_post_meta($post_id, '_plgt_sync_target_post_id', $result['data']['post_id'] ?? 0);
            update_post_meta($post_id, '_plgt_sync_last_sync', current_time('mysql'));
            
            return $result;
        } else {
            return new \WP_Error('sync_failed', $result['message'] ?? 'Sync failed');
        }
    }
}
```

### Phase 4: Web B - REST API với RSA Verification

#### File: `includes/cross-site-sync/server/class-sync-api-rsa.php`

```php
<?php
namespace PLGT\CrossSiteSync\Server;

use PLGT\CrossSiteSync\Server\RSA_Key_Manager;
use PLGT\CrossSiteSync\Server\Data_Importer;
use PLGT\CrossSiteSync\Server\Translation_Service;
use PLGT\PLGT_Logger;

class Sync_API_RSA {
    public function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
    }
    
    public function register_routes() {
        // Public key endpoint (no auth required)
        register_rest_route('plgt/v1', '/sync/public-key', [
            'methods' => 'GET',
            'callback' => [$this, 'get_public_key'],
            'permission_callback' => '__return_true',
        ]);
        
        // Sync endpoint (requires RSA signature)
        register_rest_route('plgt/v1', '/sync', [
            'methods' => 'POST',
            'callback' => [$this, 'handle_sync'],
            'permission_callback' => [$this, 'check_permission'],
        ]);
    }
    
    /**
     * Return public key to clients
     */
    public function get_public_key($request) {
        $public_key = RSA_Key_Manager::get_public_key();
        
        if (empty($public_key)) {
            return new \WP_Error('no_key', 'Public key not available', ['status' => 500]);
        }
        
        return [
            'public_key' => $public_key,
            'algorithm' => 'RSA-SHA256'
        ];
    }
    
    /**
     * Verify RSA signature
     */
    public function check_permission($request) {
        $timestamp = $request->get_header('X-Timestamp');
        $nonce = $request->get_header('X-Nonce');
        $signature = $request->get_header('X-Signature');
        $body = $request->get_body();
        
        // Validate required headers
        if (empty($timestamp) || empty($nonce) || empty($signature)) {
            PLGT_Logger::general('Cross-site sync: Missing headers', [], 'warning');
            return false;
        }
        
        // Validate timestamp (prevent replay attacks)
        $current_time = time();
        $time_diff = abs($current_time - (int)$timestamp);
        if ($time_diff > 300) { // 5 minutes
            PLGT_Logger::general('Cross-site sync: Timestamp expired', [
                'timestamp' => $timestamp,
                'current_time' => $current_time,
                'diff' => $time_diff
            ], 'warning');
            return false;
        }
        
        // Check nonce (prevent replay)
        $nonce_key = 'plgt_sync_nonce_' . md5($nonce);
        if (get_transient($nonce_key)) {
            PLGT_Logger::general('Cross-site sync: Nonce already used', [
                'nonce' => substr($nonce, 0, 10) . '...'
            ], 'warning');
            return false;
        }
        set_transient($nonce_key, true, 600); // 10 minutes
        
        // Get client's public key from header
        $client_public_key_encoded = $request->get_header('X-Public-Key');
        if (empty($client_public_key_encoded)) {
            PLGT_Logger::general('Cross-site sync: Missing public key', [], 'warning');
            return false;
        }
        
        $client_public_key = base64_decode($client_public_key_encoded);
        if (!$client_public_key) {
            PLGT_Logger::general('Cross-site sync: Invalid public key format', [], 'warning');
            return false;
        }
        
        // Verify signature with client's public key
        $signature_data = $timestamp . $nonce . $body;
        $is_valid = RSA_Key_Manager::verify_signature($signature_data, $signature, $client_public_key);
        
        if (!$is_valid) {
            PLGT_Logger::general('Cross-site sync: Invalid signature', [
                'source' => $request->get_header('X-Source-Site')
            ], 'warning');
            return false;
        }
        
        // Optional: Validate source site
        $source_site = $request->get_header('X-Source-Site');
        $allowed_sources = get_option('plgt_sync_allowed_sources', []);
        if (!empty($allowed_sources) && !in_array($source_site, $allowed_sources)) {
            PLGT_Logger::general('Cross-site sync: Source not allowed', [
                'source' => $source_site
            ], 'warning');
            return false;
        }
        
        PLGT_Logger::general('Cross-site sync: Authentication successful', [
            'source' => $source_site,
            'timestamp' => $timestamp
        ], 'info');
        
        return true;
    }
    
    /**
     * Handle sync request
     */
    public function handle_sync($request) {
        try {
            $data = $request->get_json_params();
            
            // Validate required fields
            if (empty($data['post_data']) || empty($data['source_lang'])) {
                return new \WP_Error('invalid_data', 'Missing required fields', ['status' => 400]);
            }
            
            PLGT_Logger::general('Cross-site sync: Received data', [
                'source_site' => $data['source_site'] ?? 'unknown',
                'source_post_id' => $data['source_post_id'] ?? 0,
                'source_lang' => $data['source_lang']
            ], 'info');
            
            // Import data
            $importer = new Data_Importer();
            $post_id = $importer->import($data);
            
            if (is_wp_error($post_id)) {
                return $post_id;
            }
            
            // Translate to main language
            $translation_service = new Translation_Service();
            $translated = $translation_service->translate_post(
                $post_id,
                $data['source_lang'],
                Sync_Config::get_main_language()
            );
            
            return [
                'success' => true,
                'data' => [
                    'post_id' => $post_id,
                    'post_url' => get_permalink($post_id),
                    'translated' => $translated
                ]
            ];
            
        } catch (\Exception $e) {
            PLGT_Logger::general('Cross-site sync: Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], 'error');
            
            return new \WP_Error('sync_error', $e->getMessage(), ['status' => 500]);
        }
    }
}
```

### Phase 5: Admin UI để Generate Keys

#### File: `includes/admin/settings/class-rsa-key-settings.php`

```php
<?php
namespace PLGT\Admin\Settings;

use PLGT\CrossSiteSync\Server\RSA_Key_Manager;
use PLGT\PLGT_Logger;

class RSA_Key_Settings {
    public function __construct() {
        add_action('admin_init', [$this, 'handle_key_generation']);
        add_action('admin_notices', [$this, 'show_key_status']);
    }
    
    public function handle_key_generation() {
        if (!isset($_POST['plgt_generate_rsa_keys']) || !current_user_can('manage_options')) {
            return;
        }
        
        check_admin_referer('plgt_generate_rsa_keys');
        
        try {
            $keys = RSA_Key_Manager::generate_key_pair();
            RSA_Key_Manager::save_keys($keys['private_key'], $keys['public_key']);
            
            add_settings_error(
                'plgt_rsa_keys',
                'keys_generated',
                'RSA keys generated successfully! Share the public key with Web A.',
                'success'
            );
        } catch (\Exception $e) {
            add_settings_error(
                'plgt_rsa_keys',
                'keys_error',
                'Failed to generate keys: ' . $e->getMessage(),
                'error'
            );
        }
    }
    
    public function show_key_status() {
        $public_key = RSA_Key_Manager::get_public_key();
        $private_key = RSA_Key_Manager::get_private_key();
        
        if (empty($public_key) || empty($private_key)) {
            ?>
            <div class="notice notice-warning">
                <p><strong>RSA Keys Not Generated</strong></p>
                <p>You need to generate RSA key pair before using cross-site sync.</p>
                <form method="post" style="margin-top: 10px;">
                    <?php wp_nonce_field('plgt_generate_rsa_keys'); ?>
                    <button type="submit" name="plgt_generate_rsa_keys" class="button button-primary">
                        Generate RSA Keys
                    </button>
                </form>
            </div>
            <?php
        } else {
            ?>
            <div class="notice notice-info">
                <p><strong>RSA Keys Generated</strong></p>
                <p>Public key is ready. Share this with Web A:</p>
                <textarea readonly style="width: 100%; height: 150px; font-family: monospace; font-size: 11px;">
<?php echo esc_textarea($public_key); ?>
                </textarea>
                <p>
                    <button type="button" class="button" onclick="copyPublicKey()">Copy Public Key</button>
                    <form method="post" style="display: inline;">
                        <?php wp_nonce_field('plgt_generate_rsa_keys'); ?>
                        <button type="submit" name="plgt_generate_rsa_keys" class="button" 
                                onclick="return confirm('Are you sure? This will invalidate existing connections.')">
                            Regenerate Keys
                        </button>
                    </form>
                </p>
            </div>
            <script>
            function copyPublicKey() {
                const textarea = document.querySelector('textarea');
                textarea.select();
                document.execCommand('copy');
                alert('Public key copied to clipboard!');
            }
            </script>
            <?php
        }
    }
}
```

---

## Implementation Approach: Client Key Pair (Recommended)

**Cách hoạt động:**
1. **Web A** (Client) tạo RSA key pair riêng
2. **Web A** lưu private key (bí mật)
3. **Web A** share public key cho **Web B** (qua settings hoặc manual)
4. **Web A** signs request với private key
5. **Web B** verifies với Web A's public key

**Ưu điểm:**
- ✅ Đúng chuẩn RSA signature
- ✅ Non-repudiation (không thể từ chối đã gửi)
- ✅ Mỗi client có key riêng (scalable)
- ✅ Không cần share secret key

### Web A - Generate Client Key Pair

Thêm vào admin settings:

```php
// Generate client key pair for Web A
if (isset($_POST['plgt_generate_client_keys'])) {
    $keys = RSA_Key_Manager::generate_key_pair();
    
    // Encrypt and save private key
    $encrypted_private = self::encrypt_key($keys['private_key']);
    update_option('plgt_sync_client_private_key', $encrypted_private);
    
    // Save public key (plain text, will be shared with Web B)
    update_option('plgt_sync_client_public_key', $keys['public_key']);
    
    // Show public key to user for copying
    add_settings_error('plgt_client_keys', 'keys_generated', 
        'Client keys generated! Copy the public key to Web B settings.', 'success');
}
```

### Web B - Store Client's Public Key

Web B cần lưu public key của Web A để verify:

```php
// In Web B admin settings
register_setting('plgt_sync_settings', 'plgt_sync_client_public_keys');

// Store as array: ['web-a.com' => 'public_key_string']
$allowed_clients = get_option('plgt_sync_client_public_keys', []);
$allowed_clients['web-a.com'] = $client_public_key;
update_option('plgt_sync_client_public_keys', $allowed_clients);
```

### Alternative: Auto-register Public Key

Web B có thể tự động lưu public key từ lần đầu sync:

```php
// In check_permission, after successful verification
$source_site = $request->get_header('X-Source-Site');
$client_public_key = base64_decode($request->get_header('X-Public-Key'));

// Store for future use
$allowed_clients = get_option('plgt_sync_client_public_keys', []);
$allowed_clients[$source_site] = $client_public_key;
update_option('plgt_sync_client_public_keys', $allowed_clients);
```

---

## Summary

**Implementation này sử dụng:**
- ✅ RSA Signature (đúng chuẩn)
- ✅ Client có key pair riêng
- ✅ Server verifies với client's public key
- ✅ Timestamp + Nonce để chống replay
- ✅ Source site validation

**Flow:**
1. Web A generates key pair → saves private key → shares public key
2. Web B stores Web A's public key
3. Web A signs request với private key
4. Web B verifies với Web A's public key
5. ✅ Authenticated!
