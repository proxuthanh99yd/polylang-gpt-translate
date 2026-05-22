# Cross-Site Sync Client Plugin - Plugin Mới cho Web A

## Tổng quan

Plugin mới, nhẹ, chỉ dành cho **Web A** (Source site - Nhật) để sync content sang **Web B** (Target site - Đa ngôn ngữ).

---

## Plugin Name Suggestions

1. **Cross-Site Sync Client** (`cross-site-sync-client`)
2. **Content Sync Pro** (`content-sync-pro`)
3. **Multi-Site Sync Client** (`multi-site-sync-client`)
4. **Remote Content Sync** (`remote-content-sync`)

**Đề xuất:** `cross-site-sync-client` hoặc `content-sync-client`

---

## Plugin Structure

```
cross-site-sync-client/
├── cross-site-sync-client.php          # Main plugin file
├── readme.txt                          # WordPress readme
├── README.md                           # Documentation
├── composer.json                       # Dependencies (if any)
│
├── includes/
│   ├── class-loader.php                # Autoloader
│   ├── class-sync-client.php           # Main client class
│   │
│   ├── client/
│   │   ├── class-rsa-signer.php        # RSA signature
│   │   ├── class-data-exporter.php     # Export post + ACF
│   │   ├── class-media-handler.php     # Handle media files
│   │   └── class-sync-client-core.php  # Core sync logic
│   │
│   ├── admin/
│   │   ├── class-admin.php             # Admin initialization
│   │   ├── class-settings.php          # Settings page
│   │   ├── class-ui-button.php         # Sync button in editor
│   │   └── views/
│   │       └── settings-page.php       # Settings UI
│   │
│   ├── utils/
│   │   ├── class-logger.php            # Simple logger
│   │   └── class-rsa-helper.php        # RSA key utilities
│   │
│   └── ajax/
│       └── class-ajax-handler.php      # AJAX handlers
│
├── assets/
│   ├── css/
│   │   └── admin.css                   # Admin styles
│   └── js/
│       └── admin.js                    # Admin scripts
│
└── languages/                          # Translations (if needed)
    └── cross-site-sync-client.pot
```

---

## Plugin Features

### Core Features

1. ✅ **Sync Post Content**
   - Title, content, excerpt
   - Post status, date, type
   - Featured image

2. ✅ **Sync ACF Fields**
   - All field types (text, textarea, wysiwyg, repeater, group, etc.)
   - Nested fields
   - Media fields (image, gallery, file)

3. ✅ **RSA Authentication**
   - Generate client key pair
   - Sign requests with private key
   - Secure communication

4. ✅ **UI Integration**
   - Button in post editor
   - Sync status indicator
   - Progress feedback

5. ✅ **Settings Page**
   - Target site URL
   - RSA key management
   - Sync options
   - Logs viewer

### Optional Features

6. ⚠️ **Bulk Sync**
   - Sync multiple posts
   - Batch processing

7. ⚠️ **Auto Sync**
   - Auto sync on publish/update
   - Scheduled sync

8. ⚠️ **Sync History**
   - Track sync history
   - View sync status
   - Re-sync option

---

## Main Plugin File

### File: `cross-site-sync-client.php`

```php
<?php
/**
 * Plugin Name: Cross-Site Sync Client
 * Plugin URI: https://example.com/cross-site-sync-client
 * Description: Sync content from this site to a remote WordPress site with translation support.
 * Version: 1.0.0
 * Author: Your Name
 * Author URI: https://example.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cross-site-sync-client
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('CSS_CLIENT_VERSION', '1.0.0');
define('CSS_CLIENT_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CSS_CLIENT_PLUGIN_URL', plugin_dir_url(__FILE__));
define('CSS_CLIENT_PLUGIN_FILE', __FILE__);
define('CSS_CLIENT_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Autoloader
require_once CSS_CLIENT_PLUGIN_DIR . 'includes/class-loader.php';

// Initialize plugin
function css_client_init() {
    // Check dependencies
    if (!function_exists('acf')) {
        add_action('admin_notices', function() {
            echo '<div class="notice notice-error"><p>';
            echo 'Cross-Site Sync Client requires Advanced Custom Fields plugin.';
            echo '</p></div>';
        });
        return;
    }
    
    // Initialize main classes
    if (is_admin()) {
        new CSS_Client_Admin();
    }
    
    new CSS_Client_Sync_Client();
}

add_action('plugins_loaded', 'css_client_init', 10);

// Activation hook
register_activation_hook(__FILE__, function() {
    // Create necessary database tables
    // Set default options
    update_option('css_client_version', CSS_CLIENT_VERSION);
});

// Deactivation hook
register_deactivation_hook(__FILE__, function() {
    // Clean up temporary data
    // Clear transients
});
```

---

## Core Classes

### 1. Loader (`includes/class-loader.php`)

```php
<?php
if (!defined('ABSPATH')) exit;

class CSS_Client_Loader {
    public function __construct() {
        $this->load_files();
    }
    
    private function load_files() {
        // Core
        require_once CSS_CLIENT_PLUGIN_DIR . 'includes/class-sync-client.php';
        
        // Client
        require_once CSS_CLIENT_PLUGIN_DIR . 'includes/client/class-rsa-signer.php';
        require_once CSS_CLIENT_PLUGIN_DIR . 'includes/client/class-data-exporter.php';
        require_once CSS_CLIENT_PLUGIN_DIR . 'includes/client/class-media-handler.php';
        require_once CSS_CLIENT_PLUGIN_DIR . 'includes/client/class-sync-client-core.php';
        
        // Admin
        if (is_admin()) {
            require_once CSS_CLIENT_PLUGIN_DIR . 'includes/admin/class-admin.php';
            require_once CSS_CLIENT_PLUGIN_DIR . 'includes/admin/class-settings.php';
            require_once CSS_CLIENT_PLUGIN_DIR . 'includes/admin/class-ui-button.php';
        }
        
        // Utils
        require_once CSS_CLIENT_PLUGIN_DIR . 'includes/utils/class-logger.php';
        require_once CSS_CLIENT_PLUGIN_DIR . 'includes/utils/class-rsa-helper.php';
        
        // AJAX
        require_once CSS_CLIENT_PLUGIN_DIR . 'includes/ajax/class-ajax-handler.php';
    }
}

new CSS_Client_Loader();
```

### 2. Main Sync Client (`includes/class-sync-client.php`)

```php
<?php
if (!defined('ABSPATH')) exit;

class CSS_Client_Sync_Client {
    public function __construct() {
        // Hook into WordPress
        add_action('init', [$this, 'init']);
    }
    
    public function init() {
        // Initialize AJAX handlers if needed
        if (defined('DOING_AJAX') && DOING_AJAX) {
            new CSS_Client_Ajax_Handler();
        }
    }
}
```

---

## Settings Page Structure

### Settings Fields

1. **Target Site Configuration**
   - Target Site URL
   - API Endpoint (auto-generated)
   - Connection Test

2. **RSA Key Management**
   - Generate Client Key Pair
   - View Public Key (to share with Web B)
   - Regenerate Keys

3. **Sync Options**
   - Default Post Status (draft/publish)
   - Sync Featured Image
   - Sync ACF Fields
   - Sync Taxonomies
   - Auto Sync on Publish

4. **Advanced**
   - Debug Mode
   - Log Level
   - View Logs

---

## Dependencies

### Required

- **WordPress:** 5.8+
- **PHP:** 7.4+
- **Advanced Custom Fields:** Pro or Free

### Optional

- **OpenSSL Extension:** For RSA (usually available)

---

## Configuration Options

### Options được lưu trong database

```php
// Settings
css_client_target_url          // Target site URL
css_client_public_key          // Client's public key
css_client_private_key         // Client's private key (encrypted)
css_client_default_status      // Default post status
css_client_sync_featured_image // Sync featured image
css_client_sync_acf_fields     // Sync ACF fields
css_client_sync_taxonomies     // Sync taxonomies
css_client_auto_sync           // Auto sync on publish
css_client_debug_mode          // Debug mode

// Sync History (post meta)
_post_synced_to                // Target site URL
_post_sync_target_post_id      // Post ID on target site
_post_sync_last_sync           // Last sync timestamp
_post_sync_status              // sync_status: success/failed/pending
```

---

## Admin UI Mockup

### Settings Page

```
┌─────────────────────────────────────────┐
│ Cross-Site Sync Client Settings        │
├─────────────────────────────────────────┤
│                                         │
│ Target Site                             │
│ ┌─────────────────────────────────────┐ │
│ │ Target Site URL:                    │ │
│ │ [https://web-b.com            ]     │ │
│ │                                     │ │
│ │ [Test Connection]                  │ │
│ └─────────────────────────────────────┘ │
│                                         │
│ RSA Key Management                      │
│ ┌─────────────────────────────────────┐ │
│ │ Status: ✓ Keys Generated            │ │
│ │                                     │ │
│ │ Public Key:                         │ │
│ │ ┌─────────────────────────────────┐ │ │
│ │ │ -----BEGIN PUBLIC KEY-----      │ │ │
│ │ │ ...                             │ │ │
│ │ │ -----END PUBLIC KEY-----        │ │ │
│ │ └─────────────────────────────────┘ │ │
│ │ [Copy] [Regenerate]                │ │
│ │                                     │ │
│ │ ℹ️ Share this public key with Web B│ │
│ └─────────────────────────────────────┘ │
│                                         │
│ Sync Options                            │
│ ☑ Sync Featured Image                  │
│ ☑ Sync ACF Fields                      │
│ ☑ Sync Taxonomies                      │
│ ☐ Auto Sync on Publish                 │
│                                         │
│ Default Post Status: [Draft ▼]         │
│                                         │
│ [Save Settings]                        │
└─────────────────────────────────────────┘
```

### Post Editor Button

```
┌─────────────────────────────────────────┐
│ [Publish] [Sync to Web B] [Preview]    │
└─────────────────────────────────────────┘
```

---

## Implementation Order

1. **Setup Plugin Structure**
   - Main plugin file
   - Autoloader
   - Constants

2. **Settings Page**
   - Basic settings
   - RSA key generation
   - Connection test

3. **RSA Implementation**
   - Key generation
   - Key storage (encrypted)
   - Signature creation

4. **Data Exporter**
   - Post data export
   - ACF fields export
   - Media handling

5. **Sync Client**
   - HTTP client
   - Request building
   - Response handling

6. **UI Button**
   - Editor button
   - AJAX handler
   - Status feedback

7. **Error Handling**
   - Logging
   - Error messages
   - Retry logic

8. **Testing**
   - Unit tests
   - Integration tests
   - Manual testing

---

## File Naming Convention

- **Classes:** `class-{name}.php`
- **Functions:** `{name}.php`
- **Namespaces:** `CSS_Client\` hoặc không dùng namespace (WordPress style)

---

## Code Style

- **WordPress Coding Standards**
- **PSR-4** (optional, nếu dùng namespace)
- **Documentation:** PHPDoc

---

## Security Considerations

1. ✅ **Sanitize all inputs**
2. ✅ **Nonce verification**
3. ✅ **Capability checks**
4. ✅ **Encrypt private key**
5. ✅ **HTTPS only**
6. ✅ **Validate URLs**

---

## Next Steps

1. Tạo plugin structure
2. Implement settings page
3. Implement RSA key generation
4. Implement data exporter
5. Implement sync client
6. Add UI button
7. Testing

---

## Plugin URL Structure

- **Settings:** `wp-admin/admin.php?page=css-client-settings`
- **AJAX:** `wp-admin/admin-ajax.php?action=css_client_sync_post`
- **REST API:** (if needed) `/wp-json/css-client/v1/...`

---

## Database Schema

### Options Table

```sql
option_name                          | option_value
-------------------------------------|--------------
css_client_version                   | 1.0.0
css_client_target_url                | https://web-b.com
css_client_public_key                | -----BEGIN PUBLIC KEY-----...
css_client_private_key               | (encrypted)
css_client_default_status            | draft
css_client_sync_featured_image       | 1
css_client_sync_acf_fields           | 1
css_client_sync_taxonomies           | 1
css_client_auto_sync                 | 0
css_client_debug_mode                | 0
```

### Post Meta

```sql
meta_key                      | meta_value
------------------------------|-----------
_post_synced_to               | https://web-b.com
_post_sync_target_post_id     | 456
_post_sync_last_sync          | 2026-01-11 10:00:00
_post_sync_status             | success
```

---

## Testing Checklist

- [ ] Plugin activates without errors
- [ ] Settings page loads
- [ ] RSA keys generate correctly
- [ ] Public key can be copied
- [ ] Connection test works
- [ ] Data export works
- [ ] Sync button appears in editor
- [ ] Sync completes successfully
- [ ] Error handling works
- [ ] Logging works
- [ ] Private key is encrypted
- [ ] Nonce verification works
- [ ] Capability checks work
