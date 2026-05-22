# Cross-Site Sync - Implementation Guide

## Quick Start

### 1. Tạo cấu trúc thư mục

```bash
mkdir -p includes/cross-site-sync/{client,server,shared,config}
```

### 2. Implementation Order

**Bước 1: Configuration** (Cả 2 web)
**Bước 2: Web B - REST API** (Target)
**Bước 3: Web B - Data Importer** (Target)
**Bước 4: Web B - Translation Service** (Target)
**Bước 5: Web A - Data Exporter** (Source)
**Bước 6: Web A - Sync Client** (Source)
**Bước 7: Web A - UI Button** (Source)

---

## Phase 1: Configuration

### File: `includes/cross-site-sync/config/class-sync-config.php`

```php
<?php
namespace PLGT\CrossSiteSync;

class Sync_Config {
    // Web A Settings
    public static function get_target_site_url() {
        return get_option('plgt_sync_target_url', '');
    }
    
    public static function get_api_key() {
        return get_option('plgt_sync_api_key', '');
    }
    
    public static function get_default_target_lang() {
        return get_option('plgt_sync_target_lang', 'vi');
    }
    
    // Web B Settings
    public static function get_main_language() {
        return function_exists('pll_default_language') 
            ? pll_default_language() 
            : 'vi';
    }
    
    public static function validate_api_key($key) {
        $stored_key = get_option('plgt_sync_api_key', '');
        return !empty($stored_key) && hash_equals($stored_key, $key);
    }
}
```

### Admin Settings Page

Thêm vào existing settings page hoặc tạo mới:

```php
// Web A: Settings để config target site
add_settings_field(
    'plgt_sync_target_url',
    'Target Site URL',
    function() {
        $value = get_option('plgt_sync_target_url', '');
        echo '<input type="url" name="plgt_sync_target_url" value="' . esc_attr($value) . '" />';
    },
    'plgt_settings'
);

// Web B: Settings để config API key
add_settings_field(
    'plgt_sync_api_key',
    'Sync API Key',
    function() {
        $value = get_option('plgt_sync_api_key', '');
        echo '<input type="password" name="plgt_sync_api_key" value="' . esc_attr($value) . '" />';
    },
    'plgt_settings'
);
```

---

## Phase 2: Web B - REST API Endpoint

### File: `includes/cross-site-sync/server/class-sync-api.php`

```php
<?php
namespace PLGT\CrossSiteSync\Server;

use PLGT\CrossSiteSync\Sync_Config;
use PLGT\CrossSiteSync\Server\Data_Importer;
use PLGT\CrossSiteSync\Server\Translation_Service;
use PLGT\PLGT_Logger;

class Sync_API {
    public function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
    }
    
    public function register_routes() {
        register_rest_route('plgt/v1', '/sync', [
            'methods' => 'POST',
            'callback' => [$this, 'handle_sync'],
            'permission_callback' => [$this, 'check_permission'],
        ]);
    }
    
    public function check_permission($request) {
        $api_key = $request->get_header('Authorization');
        if (empty($api_key)) {
            return false;
        }
        
        // Remove "Bearer " prefix
        $api_key = str_replace('Bearer ', '', $api_key);
        
        return Sync_Config::validate_api_key($api_key);
    }
    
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

---

## Phase 3: Web B - Data Importer

### File: `includes/cross-site-sync/server/class-data-importer.php`

```php
<?php
namespace PLGT\CrossSiteSync\Server;

use PLGT\CrossSiteSync\Shared\Data_Serializer;
use PLGT\PLGT_Logger;

class Data_Importer {
    public function import($data) {
        $post_data = $data['post_data'];
        $acf_fields = $data['acf_fields'] ?? [];
        $featured_image = $data['featured_image'] ?? null;
        $taxonomies = $data['taxonomies'] ?? [];
        
        // Check if post already exists (by source_post_id meta)
        $existing_post_id = $this->find_existing_post($data['source_post_id'], $data['source_site']);
        
        if ($existing_post_id) {
            $post_data['ID'] = $existing_post_id;
            $post_id = wp_update_post($post_data);
        } else {
            $post_id = wp_insert_post($post_data);
            
            // Store source info
            update_post_meta($post_id, '_plgt_sync_source_site', $data['source_site']);
            update_post_meta($post_id, '_plgt_sync_source_post_id', $data['source_post_id']);
        }
        
        if (is_wp_error($post_id)) {
            return $post_id;
        }
        
        // Set language to main language
        if (function_exists('pll_set_post_language')) {
            pll_set_post_language($post_id, Sync_Config::get_main_language());
        }
        
        // Import ACF fields
        if (!empty($acf_fields)) {
            $this->import_acf_fields($post_id, $acf_fields);
        }
        
        // Import featured image
        if ($featured_image) {
            $this->import_featured_image($post_id, $featured_image);
        }
        
        // Import taxonomies
        if (!empty($taxonomies)) {
            $this->import_taxonomies($post_id, $taxonomies);
        }
        
        return $post_id;
    }
    
    private function find_existing_post($source_post_id, $source_site) {
        $posts = get_posts([
            'meta_query' => [
                [
                    'key' => '_plgt_sync_source_post_id',
                    'value' => $source_post_id
                ],
                [
                    'key' => '_plgt_sync_source_site',
                    'value' => $source_site
                ]
            ],
            'posts_per_page' => 1,
            'post_type' => 'any'
        ]);
        
        return !empty($posts) ? $posts[0]->ID : null;
    }
    
    private function import_acf_fields($post_id, $acf_fields) {
        foreach ($acf_fields as $field_key => $field_value) {
            // Use ACF update_value function
            $field = acf_get_field($field_key);
            if ($field) {
                acf_update_value($field_value, $post_id, $field);
            } else {
                // Fallback to direct meta update
                update_post_meta($post_id, $field_key, $field_value);
                update_post_meta($post_id, '_' . $field_key, $field_key);
            }
        }
    }
    
    private function import_featured_image($post_id, $image_data) {
        // Download and import image
        $media_handler = new Media_Handler();
        $attachment_id = $media_handler->import_image($image_data['url'], $post_id, $image_data['alt'] ?? '');
        
        if ($attachment_id) {
            set_post_thumbnail($post_id, $attachment_id);
        }
    }
    
    private function import_taxonomies($post_id, $taxonomies) {
        foreach ($taxonomies as $taxonomy => $term_ids) {
            // Map or create terms
            $mapped_term_ids = $this->map_terms($taxonomy, $term_ids);
            wp_set_post_terms($post_id, $mapped_term_ids, $taxonomy);
        }
    }
    
    private function map_terms($taxonomy, $term_ids) {
        // Simple implementation: try to find by name or create new
        $mapped = [];
        foreach ($term_ids as $term_id) {
            // Get term name from source (would need to be in data)
            // For now, just create placeholder
            $mapped[] = $term_id; // Simplified
        }
        return $mapped;
    }
}
```

---

## Phase 4: Web B - Translation Service

### File: `includes/cross-site-sync/server/class-translation-service.php`

```php
<?php
namespace PLGT\CrossSiteSync\Server;

use PLGT\AutoTranslate\ACF\Integration\ACF_Integration;
use PLGT\PLGT_Logger;

class Translation_Service {
    public function translate_post($post_id, $source_lang, $target_lang) {
        $post = get_post($post_id);
        if (!$post) {
            return false;
        }
        
        // Translate post content
        $translated_title = PLGT_GPT_API_Handler::gpt_translate(
            $post->post_title,
            $source_lang,
            $target_lang
        );
        
        $translated_content = PLGT_GPT_API_Handler::translate_editor(
            $post->post_content,
            $source_lang,
            $target_lang
        );
        
        $translated_excerpt = '';
        if (!empty($post->post_excerpt)) {
            $translated_excerpt = PLGT_GPT_API_Handler::gpt_translate(
                $post->post_excerpt,
                $source_lang,
                $target_lang
            );
        }
        
        // Update post
        wp_update_post([
            'ID' => $post_id,
            'post_title' => $translated_title,
            'post_content' => $translated_content,
            'post_excerpt' => $translated_excerpt
        ]);
        
        // Translate ACF fields
        ACF_Integration::translate_acf_fields_for_post(
            $post_id,
            $post_id, // Same post (already translated content)
            $source_lang,
            $target_lang
        );
        
        PLGT_Logger::general('Cross-site sync: Post translated', [
            'post_id' => $post_id,
            'source_lang' => $source_lang,
            'target_lang' => $target_lang
        ], 'info');
        
        return true;
    }
}
```

---

## Phase 5: Web A - Data Exporter

### File: `includes/cross-site-sync/client/class-data-exporter.php`

```php
<?php
namespace PLGT\CrossSiteSync\Client;

use PLGT\PLGT_Logger;

class Data_Exporter {
    public function export_post($post_id) {
        $post = get_post($post_id);
        if (!$post) {
            return null;
        }
        
        // Export post data
        $post_data = [
            'post_title' => $post->post_title,
            'post_content' => $post->post_content,
            'post_excerpt' => $post->post_excerpt,
            'post_status' => $post->post_status,
            'post_type' => $post->post_type,
            'post_date' => $post->post_date
        ];
        
        // Export ACF fields
        $acf_fields = $this->export_acf_fields($post_id);
        
        // Export featured image
        $featured_image = $this->export_featured_image($post_id);
        
        // Export taxonomies
        $taxonomies = $this->export_taxonomies($post_id);
        
        return [
            'source_site' => home_url(),
            'source_post_id' => $post_id,
            'post_data' => $post_data,
            'acf_fields' => $acf_fields,
            'featured_image' => $featured_image,
            'taxonomies' => $taxonomies,
            'source_lang' => 'ja', // Japanese
            'target_main_lang' => Sync_Config::get_default_target_lang(),
            'timestamp' => current_time('c')
        ];
    }
    
    private function export_acf_fields($post_id) {
        $fields = [];
        
        // Get all ACF field groups for this post
        $field_groups = acf_get_field_groups(['post_id' => $post_id]);
        
        foreach ($field_groups as $field_group) {
            $group_fields = acf_get_fields($field_group);
            foreach ($group_fields as $field) {
                $value = get_field($field['name'], $post_id);
                if ($value !== false && $value !== null) {
                    $fields[$field['key']] = $this->serialize_field_value($value, $field);
                }
            }
        }
        
        return $fields;
    }
    
    private function serialize_field_value($value, $field) {
        // Handle different field types
        switch ($field['type']) {
            case 'repeater':
            case 'group':
                return $this->serialize_complex_field($value, $field);
            case 'image':
            case 'file':
                return $this->serialize_media_field($value);
            case 'gallery':
                return $this->serialize_gallery_field($value);
            default:
                return $value;
        }
    }
    
    private function export_featured_image($post_id) {
        $thumbnail_id = get_post_thumbnail_id($post_id);
        if (!$thumbnail_id) {
            return null;
        }
        
        $image_url = wp_get_attachment_image_url($thumbnail_id, 'full');
        $alt = get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true);
        
        return [
            'url' => $image_url,
            'alt' => $alt
        ];
    }
    
    private function export_taxonomies($post_id) {
        $taxonomies = [];
        $post_type = get_post_type($post_id);
        $object_taxonomies = get_object_taxonomies($post_type);
        
        foreach ($object_taxonomies as $taxonomy) {
            $terms = wp_get_post_terms($post_id, $taxonomy, ['fields' => 'ids']);
            if (!empty($terms)) {
                $taxonomies[$taxonomy] = $terms;
            }
        }
        
        return $taxonomies;
    }
}
```

---

## Phase 6: Web A - Sync Client

### File: `includes/cross-site-sync/client/class-sync-client.php`

```php
<?php
namespace PLGT\CrossSiteSync\Client;

use PLGT\CrossSiteSync\Sync_Config;
use PLGT\PLGT_Logger;

class Sync_Client {
    public function sync_post($post_id) {
        $exporter = new Data_Exporter();
        $data = $exporter->export_post($post_id);
        
        if (!$data) {
            return new \WP_Error('export_failed', 'Failed to export post data');
        }
        
        $target_url = Sync_Config::get_target_site_url();
        $api_key = Sync_Config::get_api_key();
        
        if (empty($target_url) || empty($api_key)) {
            return new \WP_Error('config_missing', 'Sync configuration is missing');
        }
        
        $endpoint = trailingslashit($target_url) . 'wp-json/plgt/v1/sync';
        
        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($data),
            'timeout' => 60
        ]);
        
        if (is_wp_error($response)) {
            PLGT_Logger::general('Cross-site sync: Network error', [
                'post_id' => $post_id,
                'error' => $response->get_error_message()
            ], 'error');
            return $response;
        }
        
        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);
        
        if ($result['success']) {
            PLGT_Logger::general('Cross-site sync: Success', [
                'post_id' => $post_id,
                'target_post_id' => $result['data']['post_id']
            ], 'info');
            
            // Store sync info
            update_post_meta($post_id, '_plgt_synced_to', $target_url);
            update_post_meta($post_id, '_plgt_sync_target_post_id', $result['data']['post_id']);
            update_post_meta($post_id, '_plgt_sync_last_sync', current_time('mysql'));
            
            return $result;
        } else {
            return new \WP_Error('sync_failed', $result['message'] ?? 'Sync failed');
        }
    }
}
```

---

## Phase 7: Web A - UI Button

### File: `includes/cross-site-sync/client/class-ui-button.php`

```php
<?php
namespace PLGT\CrossSiteSync\Client;

class UI_Button {
    public function __construct() {
        add_action('admin_footer-post.php', [$this, 'add_sync_button']);
        add_action('admin_footer-post-new.php', [$this, 'add_sync_button']);
        add_action('wp_ajax_plgt_sync_to_target', [$this, 'handle_ajax_sync']);
    }
    
    public function add_sync_button() {
        global $post;
        if (!$post || $post->post_status === 'auto-draft') {
            return;
        }
        ?>
        <script>
        jQuery(document).ready(function($) {
            // Add button after publish button
            var syncButton = $('<a>', {
                class: 'button plgt-sync-button',
                text: 'Sync to Web B',
                style: 'margin-left: 10px;'
            });
            
            $('.editor-post-publish-button').after(syncButton);
            
            syncButton.on('click', function(e) {
                e.preventDefault();
                
                if (!confirm('Are you sure you want to sync this post to Web B?')) {
                    return;
                }
                
                syncButton.prop('disabled', true).text('Syncing...');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'plgt_sync_to_target',
                        post_id: <?php echo $post->ID; ?>,
                        nonce: '<?php echo wp_create_nonce('plgt_sync'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            alert('Post synced successfully! Post ID: ' + response.data.post_id);
                            syncButton.text('Synced ✓');
                        } else {
                            alert('Error: ' + (response.data || 'Unknown error'));
                            syncButton.prop('disabled', false).text('Sync to Web B');
                        }
                    },
                    error: function() {
                        alert('Network error occurred');
                        syncButton.prop('disabled', false).text('Sync to Web B');
                    }
                });
            });
        });
        </script>
        <?php
    }
    
    public function handle_ajax_sync() {
        check_ajax_referer('plgt_sync', 'nonce');
        
        $post_id = intval($_POST['post_id'] ?? 0);
        if (!$post_id) {
            wp_send_json_error('Invalid post ID');
        }
        
        $client = new Sync_Client();
        $result = $client->sync_post($post_id);
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        } else {
            wp_send_json_success($result['data']);
        }
    }
}
```

---

## Integration vào Plugin

### File: `includes/class-loader.php` (thêm vào)

```php
// Cross-site sync
if (file_exists(PLGT_PLUGIN_DIR . 'includes/cross-site-sync/config/class-sync-config.php')) {
    require_once PLGT_PLUGIN_DIR . 'includes/cross-site-sync/config/class-sync-config.php';
}

// Web B - Server side
if (file_exists(PLGT_PLUGIN_DIR . 'includes/cross-site-sync/server/class-sync-api.php')) {
    require_once PLGT_PLUGIN_DIR . 'includes/cross-site-sync/server/class-sync-api.php';
    new \PLGT\CrossSiteSync\Server\Sync_API();
}

// Web A - Client side
if (file_exists(PLGT_PLUGIN_DIR . 'includes/cross-site-sync/client/class-ui-button.php')) {
    require_once PLGT_PLUGIN_DIR . 'includes/cross-site-sync/client/class-ui-button.php';
    new \PLGT\CrossSiteSync\Client\UI_Button();
}
```

---

## Testing Checklist

- [ ] Configuration saved correctly
- [ ] REST API endpoint accessible
- [ ] Authentication works
- [ ] Post data exported correctly
- [ ] ACF fields exported correctly
- [ ] Media files handled correctly
- [ ] Data imported correctly
- [ ] Translation works
- [ ] UI button appears
- [ ] Sync completes successfully
- [ ] Error handling works
- [ ] Logging works

---

## Next Steps

1. Implement từng phase một
2. Test kỹ từng phase
3. Add error handling
4. Add logging
5. Optimize performance
6. Add retry logic
7. Add batch sync (optional)
