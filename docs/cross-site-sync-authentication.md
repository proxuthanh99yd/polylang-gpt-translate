# Cross-Site Sync - Authentication Methods

## Tổng quan

Có nhiều phương pháp authentication giữa Web A và Web B. Dưới đây là các phương pháp phổ biến và đề xuất:

---

## Phương pháp 1: API Key/Secret (Đề xuất) ⭐

**Ưu điểm:**
- Đơn giản, dễ implement
- Đủ an toàn cho use case này (2 website cùng organization)
- Dễ quản lý và rotate key
- Không cần database phức tạp

**Nhược điểm:**
- Key phải được share giữa 2 website (cần bảo mật)
- Nếu key bị lộ, cần thay đổi ngay

### Implementation

#### Web A (Client) - Gửi API Key

```php
// includes/cross-site-sync/client/class-sync-client.php
public function sync_post($post_id) {
    $api_key = Sync_Config::get_api_key();
    $target_url = Sync_Config::get_target_site_url();
    
    $response = wp_remote_post($target_url . '/wp-json/plgt/v1/sync', [
        'headers' => [
            'Authorization' => 'Bearer ' . $api_key,
            'Content-Type' => 'application/json',
            'X-Source-Site' => home_url() // Optional: identify source
        ],
        'body' => json_encode($data),
        'timeout' => 60
    ]);
}
```

#### Web B (Server) - Validate API Key

```php
// includes/cross-site-sync/server/class-sync-api.php
public function check_permission($request) {
    // Get API key from Authorization header
    $auth_header = $request->get_header('Authorization');
    
    if (empty($auth_header)) {
        return false;
    }
    
    // Remove "Bearer " prefix
    $api_key = str_replace('Bearer ', '', $auth_header);
    
    // Validate against stored key
    $stored_key = get_option('plgt_sync_api_key', '');
    
    // Use hash_equals to prevent timing attacks
    return !empty($stored_key) && hash_equals($stored_key, $api_key);
}
```

### Settings Configuration

**Web A Settings:**
```php
// Target Site URL
plgt_sync_target_url = "https://web-b.com"

// API Key (same as Web B)
plgt_sync_api_key = "your-secret-key-here-12345"
```

**Web B Settings:**
```php
// API Key (same as Web A)
plgt_sync_api_key = "your-secret-key-here-12345"

// Optional: Allowed source sites
plgt_sync_allowed_sources = ["https://web-a.com"]
```

---

## Phương pháp 2: API Key + HMAC Signature (Nâng cao)

**Ưu điểm:**
- An toàn hơn, không gửi key trực tiếp
- Chống replay attacks
- Verify data integrity

**Nhược điểm:**
- Phức tạp hơn
- Cần sync timestamp

### Implementation

#### Web A - Tạo HMAC Signature

```php
public function sync_post($post_id) {
    $api_key = Sync_Config::get_api_key();
    $data = $exporter->export_post($post_id);
    $timestamp = time();
    $nonce = wp_generate_password(32, false);
    
    // Create signature
    $message = $timestamp . $nonce . json_encode($data);
    $signature = hash_hmac('sha256', $message, $api_key);
    
    $response = wp_remote_post($target_url . '/wp-json/plgt/v1/sync', [
        'headers' => [
            'X-API-Key' => $api_key,
            'X-Timestamp' => $timestamp,
            'X-Nonce' => $nonce,
            'X-Signature' => $signature,
            'Content-Type' => 'application/json'
        ],
        'body' => json_encode($data),
        'timeout' => 60
    ]);
}
```

#### Web B - Validate HMAC Signature

```php
public function check_permission($request) {
    $api_key = $request->get_header('X-API-Key');
    $timestamp = $request->get_header('X-Timestamp');
    $nonce = $request->get_header('X-Nonce');
    $signature = $request->get_header('X-Signature');
    $body = $request->get_body();
    
    // Validate timestamp (prevent replay attacks)
    $current_time = time();
    if (abs($current_time - (int)$timestamp) > 300) { // 5 minutes
        return false;
    }
    
    // Check nonce (prevent replay)
    $used_nonces = get_transient('plgt_sync_nonces_' . $nonce);
    if ($used_nonces) {
        return false; // Nonce already used
    }
    set_transient('plgt_sync_nonces_' . $nonce, true, 600); // 10 minutes
    
    // Verify signature
    $stored_key = get_option('plgt_sync_api_key', '');
    $message = $timestamp . $nonce . $body;
    $expected_signature = hash_hmac('sha256', $message, $stored_key);
    
    return hash_equals($expected_signature, $signature);
}
```

---

## Phương pháp 3: JWT Token (Enterprise)

**Ưu điểm:**
- Standard, widely used
- Stateless
- Có thể set expiration

**Nhược điểm:**
- Cần thư viện JWT
- Phức tạp hơn
- Overkill cho use case này

### Implementation (nếu cần)

```php
// Web A: Generate JWT
use Firebase\JWT\JWT;

$payload = [
    'iss' => home_url(),
    'iat' => time(),
    'exp' => time() + 3600, // 1 hour
    'post_id' => $post_id
];

$token = JWT::encode($payload, $api_key, 'HS256');

// Web B: Validate JWT
try {
    $decoded = JWT::decode($token, $api_key, ['HS256']);
    return true;
} catch (Exception $e) {
    return false;
}
```

---

## Phương pháp 4: IP Whitelist + API Key (Kết hợp)

**Ưu điểm:**
- Bảo mật cao
- Chỉ cho phép IP cụ thể

**Nhược điểm:**
- IP có thể thay đổi
- Khó quản lý nếu có nhiều IP

### Implementation

```php
public function check_permission($request) {
    // Check API key first
    $api_key = $request->get_header('Authorization');
    if (!Sync_Config::validate_api_key($api_key)) {
        return false;
    }
    
    // Check IP whitelist
    $allowed_ips = get_option('plgt_sync_allowed_ips', []);
    $client_ip = $request->get_header('X-Forwarded-For') 
        ?: $request->get_header('X-Real-IP') 
        ?: $_SERVER['REMOTE_ADDR'];
    
    if (!empty($allowed_ips) && !in_array($client_ip, $allowed_ips)) {
        return false;
    }
    
    return true;
}
```

---

## Đề xuất: API Key + Nonce (Cân bằng)

Kết hợp API Key đơn giản với nonce để chống replay attacks:

### Complete Implementation

#### File: `includes/cross-site-sync/shared/class-security.php`

```php
<?php
namespace PLGT\CrossSiteSync\Shared;

class Security {
    /**
     * Generate nonce for request
     */
    public static function generate_nonce() {
        return wp_create_nonce('plgt_sync_' . time());
    }
    
    /**
     * Validate nonce
     */
    public static function validate_nonce($nonce) {
        // Extract timestamp from nonce
        $parts = explode('_', $nonce);
        if (count($parts) < 2) {
            return false;
        }
        
        $timestamp = (int)end($parts);
        $current_time = time();
        
        // Nonce valid for 10 minutes
        if (abs($current_time - $timestamp) > 600) {
            return false;
        }
        
        // Check if nonce was already used
        $used = get_transient('plgt_sync_nonce_' . md5($nonce));
        if ($used) {
            return false;
        }
        
        // Mark as used
        set_transient('plgt_sync_nonce_' . md5($nonce), true, 600);
        
        return wp_verify_nonce($nonce, 'plgt_sync_' . $timestamp);
    }
    
    /**
     * Validate API key
     */
    public static function validate_api_key($key) {
        $stored_key = get_option('plgt_sync_api_key', '');
        return !empty($stored_key) && hash_equals($stored_key, $key);
    }
    
    /**
     * Get client IP
     */
    public static function get_client_ip() {
        $ip_keys = [
            'HTTP_CF_CONNECTING_IP', // Cloudflare
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'REMOTE_ADDR'
        ];
        
        foreach ($ip_keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                // Handle comma-separated IPs
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                return filter_var($ip, FILTER_VALIDATE_IP);
            }
        }
        
        return '';
    }
    
    /**
     * Check if IP is whitelisted
     */
    public static function is_ip_allowed($ip = null) {
        if ($ip === null) {
            $ip = self::get_client_ip();
        }
        
        $allowed_ips = get_option('plgt_sync_allowed_ips', []);
        
        // If no whitelist, allow all
        if (empty($allowed_ips)) {
            return true;
        }
        
        return in_array($ip, $allowed_ips);
    }
}
```

#### Web A - Client với Nonce

```php
use PLGT\CrossSiteSync\Shared\Security;

public function sync_post($post_id) {
    $api_key = Sync_Config::get_api_key();
    $nonce = Security::generate_nonce();
    
    $response = wp_remote_post($target_url . '/wp-json/plgt/v1/sync', [
        'headers' => [
            'Authorization' => 'Bearer ' . $api_key,
            'X-Nonce' => $nonce,
            'X-Source-Site' => home_url(),
            'Content-Type' => 'application/json'
        ],
        'body' => json_encode($data),
        'timeout' => 60
    ]);
}
```

#### Web B - Server với Validation

```php
use PLGT\CrossSiteSync\Shared\Security;

public function check_permission($request) {
    // 1. Validate API Key
    $auth_header = $request->get_header('Authorization');
    if (empty($auth_header)) {
        return false;
    }
    
    $api_key = str_replace('Bearer ', '', $auth_header);
    if (!Security::validate_api_key($api_key)) {
        return false;
    }
    
    // 2. Validate Nonce (optional but recommended)
    $nonce = $request->get_header('X-Nonce');
    if (!empty($nonce) && !Security::validate_nonce($nonce)) {
        return false;
    }
    
    // 3. Check IP whitelist (optional)
    if (!Security::is_ip_allowed()) {
        return false;
    }
    
    // 4. Validate source site (optional)
    $source_site = $request->get_header('X-Source-Site');
    $allowed_sources = get_option('plgt_sync_allowed_sources', []);
    if (!empty($allowed_sources) && !in_array($source_site, $allowed_sources)) {
        return false;
    }
    
    return true;
}
```

---

## Admin Settings UI

### File: `includes/admin/settings/class-sync-settings.php`

```php
<?php
namespace PLGT\Admin\Settings;

class Sync_Settings {
    public function __construct() {
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_menu', [$this, 'add_settings_page']);
    }
    
    public function register_settings() {
        // Web A & B: API Key
        register_setting('plgt_sync_settings', 'plgt_sync_api_key');
        
        // Web A: Target URL
        register_setting('plgt_sync_settings', 'plgt_sync_target_url');
        
        // Web B: Allowed sources
        register_setting('plgt_sync_settings', 'plgt_sync_allowed_sources');
        
        // Web B: Allowed IPs
        register_setting('plgt_sync_settings', 'plgt_sync_allowed_ips');
    }
    
    public function add_settings_page() {
        add_submenu_page(
            'polylang-gpt-translate',
            'Cross-Site Sync Settings',
            'Sync Settings',
            'manage_options',
            'plgt-sync-settings',
            [$this, 'render_settings_page']
        );
    }
    
    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1>Cross-Site Sync Settings</h1>
            
            <form method="post" action="options.php">
                <?php settings_fields('plgt_sync_settings'); ?>
                
                <table class="form-table">
                    <tr>
                        <th><label for="plgt_sync_api_key">API Key</label></th>
                        <td>
                            <input 
                                type="password" 
                                id="plgt_sync_api_key" 
                                name="plgt_sync_api_key" 
                                value="<?php echo esc_attr(get_option('plgt_sync_api_key', '')); ?>" 
                                class="regular-text"
                            />
                            <p class="description">
                                Shared secret key between Web A and Web B. 
                                <button type="button" class="button" onclick="generateApiKey()">Generate New Key</button>
                            </p>
                        </td>
                    </tr>
                    
                    <!-- Web A only -->
                    <tr>
                        <th><label for="plgt_sync_target_url">Target Site URL</label></th>
                        <td>
                            <input 
                                type="url" 
                                id="plgt_sync_target_url" 
                                name="plgt_sync_target_url" 
                                value="<?php echo esc_attr(get_option('plgt_sync_target_url', '')); ?>" 
                                class="regular-text"
                                placeholder="https://web-b.com"
                            />
                            <p class="description">URL of the target website (Web B)</p>
                        </td>
                    </tr>
                    
                    <!-- Web B only -->
                    <tr>
                        <th><label for="plgt_sync_allowed_sources">Allowed Source Sites</label></th>
                        <td>
                            <textarea 
                                id="plgt_sync_allowed_sources" 
                                name="plgt_sync_allowed_sources" 
                                rows="3" 
                                class="large-text"
                                placeholder="https://web-a.com&#10;https://web-a-staging.com"
                            ><?php echo esc_textarea(get_option('plgt_sync_allowed_sources', '')); ?></textarea>
                            <p class="description">One URL per line. Leave empty to allow all sources.</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th><label for="plgt_sync_allowed_ips">Allowed IP Addresses</label></th>
                        <td>
                            <textarea 
                                id="plgt_sync_allowed_ips" 
                                name="plgt_sync_allowed_ips" 
                                rows="3" 
                                class="large-text"
                                placeholder="192.168.1.1&#10;10.0.0.1"
                            ><?php echo esc_textarea(implode("\n", get_option('plgt_sync_allowed_ips', []))); ?></textarea>
                            <p class="description">One IP per line. Leave empty to allow all IPs.</p>
                        </td>
                    </tr>
                </table>
                
                <?php submit_button(); ?>
            </form>
        </div>
        
        <script>
        function generateApiKey() {
            const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
            let key = '';
            for (let i = 0; i < 64; i++) {
                key += chars.charAt(Math.floor(Math.random() * chars.length));
            }
            document.getElementById('plgt_sync_api_key').value = key;
        }
        </script>
        <?php
    }
}
```

---

## So sánh các phương pháp

| Phương pháp | Độ phức tạp | Bảo mật | Performance | Đề xuất |
|------------|-------------|---------|-------------|---------|
| API Key | ⭐ | ⭐⭐⭐ | ⭐⭐⭐ | ✅ Cho use case này |
| API Key + Nonce | ⭐⭐ | ⭐⭐⭐⭐ | ⭐⭐⭐ | ✅✅ Đề xuất |
| HMAC Signature | ⭐⭐⭐ | ⭐⭐⭐⭐⭐ | ⭐⭐ | Cho production cao |
| JWT Token | ⭐⭐⭐⭐ | ⭐⭐⭐⭐ | ⭐⭐ | Overkill |
| IP Whitelist | ⭐ | ⭐⭐ | ⭐⭐⭐ | Kết hợp với API Key |

---

## Khuyến nghị

**Cho use case của bạn (2 website cùng organization):**

1. **Bắt đầu với: API Key + Nonce** (Phương pháp đề xuất)
   - Đủ an toàn
   - Dễ implement
   - Có thể nâng cấp sau

2. **Nếu cần bảo mật cao hơn:**
   - Thêm IP Whitelist
   - Thêm Source Site validation
   - Thêm Rate Limiting

3. **Production Enterprise:**
   - HMAC Signature
   - JWT Token
   - OAuth 2.0

---

## Security Best Practices

1. **API Key:**
   - Tối thiểu 32 ký tự
   - Random, không dự đoán được
   - Lưu trong database, không hardcode
   - Rotate định kỳ

2. **HTTPS:**
   - Bắt buộc dùng HTTPS
   - Validate SSL certificate

3. **Rate Limiting:**
   - Giới hạn số request/phút
   - Chống DDoS

4. **Logging:**
   - Log tất cả requests
   - Log failed attempts
   - Monitor suspicious activity

5. **Error Messages:**
   - Không leak thông tin
   - Generic error messages
