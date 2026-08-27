<?php

/**
 * Data Importer
 * Import post data, ACF fields, media, and taxonomies from Web A
 */

namespace PLGT\CrossSiteSync\Server;

use PLGT\PLGT_Logger;
use WP_Error;

if (!defined('ABSPATH')) {
    exit;
}

class Data_Importer
{
    /**
     * Import post from sync data
     * 
     * @param array $data Sync data from Web A
     * @return array|WP_Error ['post_id' => int] or WP_Error
     */
    public function import_post($data)
    {
        $post_data = $data['post_data'] ?? [];
        $acf_fields = $data['acf_fields'] ?? [];
        $yoast_fields = $data['yoast_fields'] ?? [];
        $featured_image = $data['featured_image'] ?? null;
        $taxonomies = $data['taxonomies'] ?? [];
        $source_post_id = $data['source_post_id'] ?? 0;
        $source_site = esc_url_raw((string) ($data['source_site'] ?? ''));
        $target_post_id = isset($data['target_post_id']) && $data['target_post_id'] > 0 ? intval($data['target_post_id']) : null;

        PLGT_Logger::cross_site_sync('Starting import', [
            'source_post_id' => $source_post_id,
            'source_site' => $source_site,
            'target_post_id' => $target_post_id,
            'post_title_length' => isset($post_data['post_title']) ? strlen((string) $post_data['post_title']) : 0
        ], 'info');

        // 1. Determine which post to update/create
        $existing_post_id = null;

        // Priority 1: Use target_post_id if provided
        if ($target_post_id) {
            // Verify the post exists
            $post = get_post($target_post_id);
            if ($post) {
                // Only allow overwriting a post this same source site created.
                // NOTE: $requested_host must be checked for emptiness explicitly - an
                // ordinary never-synced post also returns '' for the owner meta, so
                // '' === '' would hand over arbitrary posts.
                $requested_host = \plgt_get_url_host($source_site);
                $owner_host = \plgt_get_url_host(get_post_meta($target_post_id, '_plgt_sync_source_site', true));

                if (empty($requested_host) || $owner_host !== $requested_host) {
                    PLGT_Logger::cross_site_sync('Rejected target_post_id: source_site ownership mismatch', [
                        'target_post_id' => $target_post_id,
                        'requested_host' => $requested_host,
                        'owner_host' => $owner_host
                    ], 'warning');
                    return new WP_Error(
                        'target_post_ownership_mismatch',
                        'target_post_id does not belong to the requesting source_site'
                    );
                }

                $existing_post_id = $target_post_id;
                PLGT_Logger::cross_site_sync('Using provided target_post_id', [
                    'target_post_id' => $target_post_id
                ], 'info');
            } else {
                PLGT_Logger::cross_site_sync('Provided target_post_id does not exist, will create new post', [
                    'target_post_id' => $target_post_id
                ], 'warning');
            }
        }

        // Priority 2: Find existing post by source ID (if target_post_id not provided or invalid)
        if (!$existing_post_id) {
            $existing_post_id = $this->find_existing_post($source_site, $source_post_id);
        }

        // 2. Prepare post data
        $wp_post_data = [
            'post_title' => sanitize_text_field($post_data['post_title'] ?? ''),
            'post_content' => wp_kses_post($post_data['post_content'] ?? ''),
            'post_excerpt' => wp_kses_post($post_data['post_excerpt'] ?? ''),
            'post_status' => sanitize_text_field($post_data['post_status'] ?? 'draft'),
            'post_type' => sanitize_text_field($post_data['post_type'] ?? 'post'),
            'post_date' => $post_data['post_date'] ?? current_time('mysql'),
            'post_author' => get_current_user_id(), // Use current user as author
        ];

        // 3. Create or update post
        if ($existing_post_id) {
            $wp_post_data['ID'] = $existing_post_id;
            $post_id = wp_update_post($wp_post_data, true);
            PLGT_Logger::cross_site_sync('Updating existing post', [
                'post_id' => $post_id,
                'existing_post_id' => $existing_post_id
            ], 'info');
        } else {
            $post_id = wp_insert_post($wp_post_data, true);
            PLGT_Logger::cross_site_sync('Creating new post', [
                'post_id' => $post_id
            ], 'info');
        }

        if (is_wp_error($post_id)) {
            return $post_id;
        }

        // 4. Store source information
        update_post_meta($post_id, '_plgt_sync_source_site', $source_site);
        update_post_meta($post_id, '_plgt_sync_source_post_id', $source_post_id);
        update_post_meta($post_id, '_plgt_sync_last_import', current_time('mysql'));
        update_post_meta($post_id, '_plgt_acf_entity_sync_policy', $data['acf_entity_sync_policy'] ?? (($data['skip_acf_entity_fields'] ?? true) ? 'skip' : 'import'));

        // 5. Import featured image
        if (!empty($featured_image)) {
            $this->import_featured_image($post_id, $featured_image);
        }

        // 6. Import ACF fields
        if (!empty($acf_fields) && function_exists('acf_get_field_groups')) {
            $acf_entity_sync_policy = $data['acf_entity_sync_policy'] ?? (($data['skip_acf_entity_fields'] ?? true) ? 'skip' : 'import');
            $this->import_acf_fields($post_id, $acf_fields, $acf_entity_sync_policy);
        }

        // 7. Import Yoast SEO fields
        if (!empty($yoast_fields)) {
            $this->import_yoast_fields($post_id, $yoast_fields);
        }

        // 8. Import taxonomies according to request policy
        $taxonomy_sync_policy = $data['taxonomy_sync_policy'] ?? (($data['skip_taxonomies'] ?? true) ? 'skip' : 'import');
        if ($taxonomy_sync_policy === 'import' && !empty($taxonomies)) {
            $this->import_taxonomies($post_id, $taxonomies);
        } else {
            PLGT_Logger::cross_site_sync('Skipping taxonomy import during cross-site sync', [
                'post_id' => $post_id,
                'taxonomy_sync_policy' => $taxonomy_sync_policy,
                'taxonomies_count' => count($taxonomies),
                'taxonomies' => array_keys($taxonomies)
            ], 'info');
        }

        PLGT_Logger::cross_site_sync('Import completed', [
            'post_id' => $post_id,
            'acf_fields_count' => count($acf_fields),
            'yoast_fields_count' => count($yoast_fields),
            'has_featured_image' => !empty($featured_image),
            'taxonomies_count' => count($taxonomies)
        ], 'info');

        return [
            'post_id' => $post_id
        ];
    }

    /**
     * Find existing post by source site and post ID
     * 
     * @param string $source_site Source site URL
     * @param int $source_post_id Source post ID
     * @return int|false Post ID or false
     */
    private function find_existing_post($source_site, $source_post_id)
    {
        $args = [
            'post_type' => 'any',
            'post_status' => 'any',
            'meta_query' => [
                'relation' => 'AND',
                [
                    'key' => '_plgt_sync_source_site',
                    'value' => $source_site,
                    'compare' => '='
                ],
                [
                    'key' => '_plgt_sync_source_post_id',
                    'value' => $source_post_id,
                    'compare' => '='
                ]
            ],
            'posts_per_page' => 1,
            'fields' => 'ids'
        ];

        $posts = get_posts($args);
        return !empty($posts) ? $posts[0] : false;
    }

    /**
     * Import featured image
     * 
     * @param int $post_id Post ID
     * @param array $image_data Image data from Web A
     * @return int|false Attachment ID or false
     */
    private function import_featured_image($post_id, $image_data)
    {
        if (empty($image_data['url'])) {
            return false;
        }

        // Check if image already exists on Site B
        $existing_attachment_id = $this->find_existing_attachment($image_data['url']);
        if ($existing_attachment_id) {
            set_post_thumbnail($post_id, $existing_attachment_id);
            PLGT_Logger::cross_site_sync('Featured image already exists, using existing', [
                'post_id' => $post_id,
                'url_host' => \plgt_get_url_host($image_data['url']),
                'url_length' => strlen((string) $image_data['url']),
                'existing_attachment_id' => $existing_attachment_id
            ], 'info');
            return $existing_attachment_id;
        }

        // Download and import image from Site A
        $attachment_id = $this->download_and_import_media($image_data['url'], $post_id);

        if (!$attachment_id) {
            PLGT_Logger::cross_site_sync('Failed to import featured image', [
                'post_id' => $post_id,
                'url_host' => \plgt_get_url_host($image_data['url']),
                'url_length' => strlen((string) $image_data['url'])
            ], 'warning');
            return false;
        }

        // Set alt text if provided
        if (!empty($image_data['alt']) && $attachment_id) {
            update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image_data['alt']));
        }

        set_post_thumbnail($post_id, $attachment_id);

        PLGT_Logger::cross_site_sync('Featured image imported', [
            'post_id' => $post_id,
            'attachment_id' => $attachment_id
        ], 'info');

        return $attachment_id;
    }

    /**
     * Find existing attachment by URL
     * 
     * @param string $url Image URL from Site A
     * @return int|false Attachment ID or false
     */
    private function find_existing_attachment($url)
    {
        if (empty($url)) {
            return false;
        }

        // Priority 1: Check by source URL meta (most reliable - tracks exact source URL)
        $args_by_source_url = [
            'post_type' => 'attachment',
            'post_status' => 'any',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'meta_query' => [
                [
                    'key' => '_plgt_sync_source_url',
                    'value' => $url,
                    'compare' => '='
                ]
            ]
        ];

        $attachments = get_posts($args_by_source_url);
        if (!empty($attachments)) {
            PLGT_Logger::cross_site_sync('Found existing attachment by source URL', [
                'url_host' => \plgt_get_url_host($url),
                'url_length' => strlen((string) $url),
                'attachment_id' => $attachments[0]
            ], 'debug');
            return $attachments[0];
        }

        // Priority 2: Check by filename (fallback for attachments imported before this meta was added)
        $parsed_url = parse_url($url);
        if (empty($parsed_url['path'])) {
            return false;
        }

        $filename = basename($parsed_url['path']);
        if (empty($filename)) {
            return false;
        }

        $args_by_filename = [
            'post_type' => 'attachment',
            'post_status' => 'any',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'meta_query' => [
                [
                    'key' => '_wp_attached_file',
                    'value' => $filename,
                    'compare' => 'LIKE'
                ]
            ]
        ];

        $attachments = get_posts($args_by_filename);
        if (!empty($attachments)) {
            // Store source URL for future lookups
            update_post_meta($attachments[0], '_plgt_sync_source_url', $url);
            PLGT_Logger::cross_site_sync('Found existing attachment by filename', [
                'url_host' => \plgt_get_url_host($url),
                'url_length' => strlen((string) $url),
                'filename_length' => strlen((string) $filename),
                'attachment_id' => $attachments[0]
            ], 'debug');
            return $attachments[0];
        }

        return false;
    }

    /**
     * Import ACF fields
     * 
     * @param int $post_id Post ID
     * @param array $acf_fields ACF fields data
     */
    private function import_acf_fields($post_id, $acf_fields, $acf_entity_sync_policy = 'skip')
    {
        $acf_entity_sync_policy = sanitize_key($acf_entity_sync_policy);
        if (!in_array($acf_entity_sync_policy, ['skip', 'import'], true)) {
            $acf_entity_sync_policy = 'skip';
        }

        $skip_acf_entity_fields = $acf_entity_sync_policy === 'skip';

        PLGT_Logger::cross_site_sync('Importing ACF fields with entity sync policy', [
            'post_id' => $post_id,
            'fields_count' => count($acf_fields),
            'field_keys' => implode(',', array_keys($acf_fields)),
            'acf_entity_sync_policy' => $acf_entity_sync_policy,
            'skip_acf_entity_fields' => $skip_acf_entity_fields
        ], 'info');

        // BLOCK: Add ACF hooks to prevent auto-linking during import
        if ($skip_acf_entity_fields) {
            add_filter('acf/update_value', [$this, 'block_acf_entity_field_updates_during_import'], 1, 4);
            PLGT_Logger::cross_site_sync('ENABLED ACF entity field blocking during import phase', [
                'post_id' => $post_id
            ], 'warning');
        }

        try {
            if (!function_exists('update_field')) {
                return;
            }

            foreach ($acf_fields as $field_key => $field_value) {
                PLGT_Logger::cross_site_sync('Processing ACF field', [
                    'field_key' => $field_key,
                    'value_type' => gettype($field_value),
                    'value_keys' => is_array($field_value) ? implode(',', array_keys($field_value)) : 'not_array',
                    'skip_acf_entity_fields' => $skip_acf_entity_fields
                ], 'debug');

                // Get field object to determine type
                $field = acf_get_field($field_key);
                PLGT_Logger::cross_site_sync('acf_get_field result', [
                    'field_key' => $field_key,
                    'result' => $field ? 'found' : 'NOT FOUND',
                    'field_type' => $field['type'] ?? 'no_type'
                ], 'debug');

                // Special handling for clone fields that may not be found by acf_get_field
                $is_clone_field = strpos($field_key, '_field_') !== false && !$field;

                if (!$field && !$is_clone_field) {
                    // Try to find by name if key not found
                    PLGT_Logger::cross_site_sync('Field not found and not a clone field, skipping', [
                        'field_key' => $field_key
                    ], 'debug');
                    continue;
                }

                if ($is_clone_field) {
                    PLGT_Logger::cross_site_sync('Detected clone field, importing via meta keys', [
                        'field_key' => $field_key
                    ], 'debug');
                    $this->import_clone_field($post_id, ['key' => $field_key, 'name' => $this->extract_clone_field_name($field_key)], $field_value);
                    continue;
                }

                // Import field value based on type
                $this->import_acf_field_value($post_id, $field, $field_value, $skip_acf_entity_fields);
            }

            PLGT_Logger::cross_site_sync('ACF fields imported', [
                'post_id' => $post_id,
                'fields_count' => count($acf_fields)
            ], 'info');
        } finally {
            // Remove ACF blocking hooks after import
            if ($skip_acf_entity_fields) {
                remove_filter('acf/update_value', [$this, 'block_acf_entity_field_updates_during_import'], 1);
                PLGT_Logger::cross_site_sync('REMOVED ACF entity field blocking after import', [
                    'post_id' => $post_id
                ], 'info');
            }
        }
    }

    /**
     * Block ACF entity field updates during import to prevent auto-linking
     */
    public function block_acf_entity_field_updates_during_import($value, $post_id, $field, $original)
    {
        $entity_types = ['post_object', 'relationship', 'page_link', 'taxonomy'];
        if (isset($field['type']) && in_array($field['type'], $entity_types)) {
            PLGT_Logger::cross_site_sync('BLOCKED ACF entity field update during import phase', [
                'post_id' => $post_id,
                'field_key' => $field['key'],
                'field_type' => $field['type'],
                'field_name' => $field['name'] ?? 'unnamed',
                'value_count' => is_array($value) ? count($value) : 1
            ], 'warning');
            return $original; // Return original value without updating
        }
        return $value;
    }

    /**
     * Import ACF field value
     *
     * @param int $post_id Post ID
     * @param array $field Field configuration
     * @param mixed $value Field value
     */
    private function import_acf_field_value($post_id, $field, $value, $skip_acf_entity_fields = false)
    {
        // DEBUG: Log entity field processing
        $entity_types = ['post_object', 'relationship', 'page_link', 'taxonomy'];
        if (in_array($field['type'], $entity_types)) {
            PLGT_Logger::cross_site_sync('DEBUG: Processing ACF entity field', [
                'post_id' => $post_id,
                'field_key' => $field['key'],
                'field_type' => $field['type'],
                'field_name' => $field['name'] ?? 'unnamed',
                'skip_acf_entity_fields' => $skip_acf_entity_fields,
                'value_count' => is_array($value) ? count($value) : 1,
                'has_value' => !empty($value)
            ], 'debug');
        }
        switch ($field['type']) {
            case 'repeater':
                $this->import_repeater_field($post_id, $field, $value);
                break;

            case 'group':
                $this->import_group_field($post_id, $field, $value, $skip_acf_entity_fields);
                break;

            case 'clone':
                // Clone fields behave like group fields but may have different structure
                $this->import_clone_field($post_id, $field, $value, $skip_acf_entity_fields);
                break;

            case 'flexible_content':
                $this->import_flexible_content_field($post_id, $field, $value);
                break;

            case 'image':
                $this->import_image_field($post_id, $field, $value);
                break;

            case 'gallery':
                $this->import_gallery_field($post_id, $field, $value);
                break;

            case 'file':
                $this->import_file_field($post_id, $field, $value);
                break;

            case 'link':
                $this->import_link_field($post_id, $field, $value);
                break;

            case 'post_object':
            case 'relationship':
            case 'page_link':
                if ($skip_acf_entity_fields) {
                    // PRESERVE: Skip updating entity fields to preserve existing target data
                    PLGT_Logger::cross_site_sync('PRESERVING ACF relationship field - skipping update to maintain target data', [
                        'post_id' => $post_id,
                        'field_key' => $field['key'],
                        'field_type' => $field['type'],
                        'field_name' => $field['name'] ?? 'unnamed',
                        'value_count' => is_array($value) ? count($value) : 1
                    ], 'warning');
                    // Do NOT update - preserve existing target data
                } else {
                    // These reference other posts - skip for now or map IDs
                    PLGT_Logger::cross_site_sync('SKIPPED ACF relationship/post reference field import (normal import)', [
                        'post_id' => $post_id,
                        'field_key' => $field['key'],
                        'field_type' => $field['type'],
                        'field_name' => $field['name'] ?? 'unnamed'
                    ], 'debug');
                }
                break;

            case 'taxonomy':
                if ($skip_acf_entity_fields) {
                    // UPDATE: Always update taxonomy fields during resync, but block auto-linking
                    PLGT_Logger::cross_site_sync('UPDATING ACF taxonomy field during resync with auto-linking blocked', [
                        'post_id' => $post_id,
                        'field_key' => $field['key'],
                        'field_type' => $field['type'],
                        'field_name' => $field['name'] ?? 'unnamed',
                        'value_count' => is_array($value) ? count($value) : 1
                    ], 'info');
                    // Always update during resync - linking will be blocked by translation phase hooks
                    update_field($field['key'], $value, $post_id);
                } else {
                    // Taxonomy terms are handled separately
                    PLGT_Logger::cross_site_sync('SKIPPED ACF taxonomy field import (normal import)', [
                        'post_id' => $post_id,
                        'field_key' => $field['key'],
                        'field_type' => $field['type'],
                        'field_name' => $field['name'] ?? 'unnamed'
                    ], 'debug');
                }
                break;

            default:
                // Simple fields: text, textarea, wysiwyg, etc.
                PLGT_Logger::cross_site_sync('UPDATING simple ACF field during resync', [
                    'post_id' => $post_id,
                    'field_key' => $field['key'],
                    'field_type' => $field['type'],
                    'field_name' => $field['name'] ?? 'unnamed',
                    'value_type' => gettype($value),
                    'value_length' => is_string($value) ? strlen($value) : null
                ], 'info');
                update_field($field['key'], $value, $post_id);
                break;
        }
    }

    /**
     * Import repeater field
     * 
     * @param int $post_id Post ID
     * @param array $field Field configuration
     * @param array $value Repeater rows
     */
    private function import_repeater_field($post_id, $field, $value)
    {
        if (!is_array($value)) {
            return;
        }

        $rows = [];

        foreach ($value as $row) {
            $row_data = [];

            // Get sub_fields if not available
            $sub_fields = $field['sub_fields'] ?? [];
            if (empty($sub_fields) && function_exists('acf_get_field')) {
                $full_field = acf_get_field($field['key']);
                if ($full_field && !empty($full_field['sub_fields'])) {
                    $sub_fields = $full_field['sub_fields'];
                }
            }

            foreach ($sub_fields as $sub_field) {
                $sub_field_key = $sub_field['key'];
                $sub_field_name = $sub_field['name'] ?? '';

                // Try to get value by subfield name first (cross-site sync compatibility)
                // Then fallback to field key for backward compatibility
                $sub_value = null;
                if (!empty($sub_field_name) && isset($row[$sub_field_name])) {
                    $sub_value = $row[$sub_field_name];
                } elseif (isset($row[$sub_field_key])) {
                    $sub_value = $row[$sub_field_key];
                }

                if ($sub_value === null) {
                    continue;
                }

                // Handle image/file/gallery subfields - download and convert to attachment ID
                if (in_array($sub_field['type'], ['image', 'file'])) {
                    if (is_array($sub_value) && !empty($sub_value['url'])) {
                        $attachment_id = $this->download_and_import_media($sub_value['url'], $post_id);
                        if ($attachment_id) {
                            $row_data[$sub_field['name']] = $attachment_id;

                            // Set alt text for images
                            if ($sub_field['type'] === 'image' && !empty($sub_value['alt'])) {
                                update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($sub_value['alt']));
                            }
                        }
                    }
                } elseif ($sub_field['type'] === 'gallery') {
                    if (is_array($sub_value) && !empty($sub_value)) {
                        $attachment_ids = [];
                        foreach ($sub_value as $image) {
                            if (is_array($image) && !empty($image['url'])) {
                                $attachment_id = $this->download_and_import_media($image['url'], $post_id);
                                if ($attachment_id) {
                                    $attachment_ids[] = $attachment_id;

                                    // Set alt text
                                    if (!empty($image['alt'])) {
                                        update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image['alt']));
                                    }
                                }
                            }
                        }
                        if (!empty($attachment_ids)) {
                            $row_data[$sub_field['name']] = $attachment_ids;
                        }
                    }
                } elseif ($sub_field['type'] === 'group') {
                    // Recursively import nested group fields
                    $row_data[$sub_field['name']] = $this->import_nested_group_field($post_id, $sub_field, $sub_value);
                } elseif ($sub_field['type'] === 'repeater') {
                    // Recursively import nested repeater fields
                    $row_data[$sub_field['name']] = $this->import_nested_repeater_field($post_id, $sub_field, $sub_value);
                } else {
                    // Simple fields: text, textarea, wysiwyg, etc.
                    $row_data[$sub_field['name']] = $sub_value;
                }
            }

            $rows[] = $row_data;
        }

        update_field($field['key'], $rows, $post_id);
    }

    /**
     * Import group field
     * 
     * @param int $post_id Post ID
     * @param array $field Field configuration
     * @param array $value Group field value
     */
    private function import_group_field($post_id, $field, $value, $skip_acf_entity_fields = true)
    {
        $skip_acf_entity_fields = (bool)$skip_acf_entity_fields;

        if (!is_array($value)) {
            PLGT_Logger::cross_site_sync('Skipped non-array ACF group field import', [
                'post_id' => $post_id,
                'field_key' => $field['key'] ?? 'no_key',
                'field_name' => $field['name'] ?? 'no_name',
                'value_type' => gettype($value),
                'value_length' => is_string($value) ? strlen($value) : null,
                'skip_acf_entity_fields' => $skip_acf_entity_fields
            ], 'warning');
            return;
        }

        PLGT_Logger::cross_site_sync('Importing ACF group field', [
            'post_id' => $post_id,
            'field_key' => $field['key'] ?? 'no_key',
            'field_name' => $field['name'] ?? 'no_name',
            'value_keys' => implode(',', array_keys($value)),
            'skip_acf_entity_fields' => $skip_acf_entity_fields
        ], 'info');

        $group_data = [];

        // Get sub_fields if not available
        $sub_fields = $field['sub_fields'] ?? [];
        PLGT_Logger::cross_site_sync('import_group_field sub_fields from config', [
            'sub_fields_count' => count($sub_fields)
        ], 'debug');

        if (empty($sub_fields) && function_exists('acf_get_field')) {
            $full_field = acf_get_field($field['key']);
            PLGT_Logger::cross_site_sync('acf_get_field result', [
                'result' => $full_field ? 'found' : 'not_found'
            ], 'debug');
            if ($full_field && !empty($full_field['sub_fields'])) {
                $sub_fields = $full_field['sub_fields'];
                PLGT_Logger::cross_site_sync('sub_fields from acf_get_field', [
                    'sub_fields_count' => count($sub_fields)
                ], 'debug');
            }
        }

        foreach ($sub_fields as $sub_field) {
            $sub_field_key = $sub_field['key'];
            $sub_field_name = $sub_field['name'] ?? '';

            // Try to get value by subfield name first (cross-site sync compatibility)
            // Then fallback to field key for backward compatibility
            $sub_value = null;
            if (!empty($sub_field_name) && isset($value[$sub_field_name])) {
                $sub_value = $value[$sub_field_name];
            } elseif (isset($value[$sub_field_key])) {
                $sub_value = $value[$sub_field_key];
            }

            // DEBUG: Log sub field processing in group
            PLGT_Logger::cross_site_sync('DEBUG: Processing sub field in group', [
                'group_field' => $field['name'] ?? 'unknown',
                'sub_field_key' => $sub_field_key,
                'sub_field_name' => $sub_field_name,
                'sub_field_type' => $sub_field['type'] ?? 'unknown',
                'has_sub_value' => $sub_value !== null,
                'sub_value_type' => gettype($sub_value),
                'skip_acf_entity_fields' => $skip_acf_entity_fields
            ], 'debug');

            if ($sub_value === null) {
                PLGT_Logger::cross_site_sync('DEBUG: Skipping sub field - no value', [
                    'sub_field_name' => $sub_field_name,
                    'group_field' => $field['name'] ?? 'unknown'
                ], 'debug');
                continue;
            }

            // Handle image/file/gallery subfields - download and convert to attachment ID
            if (in_array($sub_field['type'], ['image', 'file'])) {
                if (is_array($sub_value) && !empty($sub_value['url'])) {
                    $attachment_id = $this->download_and_import_media($sub_value['url'], $post_id);
                    if ($attachment_id) {
                        $group_data[$sub_field['name']] = $attachment_id;

                        // Set alt text for images
                        if ($sub_field['type'] === 'image' && !empty($sub_value['alt'])) {
                            update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($sub_value['alt']));
                        }
                    }
                }
            } elseif ($sub_field['type'] === 'gallery') {
                if (is_array($sub_value) && !empty($sub_value)) {
                    $attachment_ids = [];
                    foreach ($sub_value as $image) {
                        if (is_array($image) && !empty($image['url'])) {
                            $attachment_id = $this->download_and_import_media($image['url'], $post_id);
                            if ($attachment_id) {
                                $attachment_ids[] = $attachment_id;

                                // Set alt text
                                if (!empty($image['alt'])) {
                                    update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image['alt']));
                                }
                            }
                        }
                    }
                    if (!empty($attachment_ids)) {
                        $group_data[$sub_field['name']] = $attachment_ids;
                    }
                }
            } elseif ($sub_field['type'] === 'group') {
                // Recursively import nested group fields
                $group_data[$sub_field['name']] = $this->import_nested_group_field($post_id, $sub_field, $sub_value);
            } elseif ($sub_field['type'] === 'repeater') {
                // For repeater in group, save count to group data and save row data separately
                PLGT_Logger::cross_site_sync('PROCESSING REPEATER SUBFIELD VERSION 2', [
                    'sub_field_name' => $sub_field['name'],
                    'sub_value_type' => gettype($sub_value),
                    'sub_value_count' => is_array($sub_value) ? count($sub_value) : null,
                    'sub_value_length' => is_scalar($sub_value) ? strlen((string) $sub_value) : null
                ], 'debug');

                if (is_array($sub_value)) {
                    $group_data[$sub_field['name']] = count($sub_value);
                    $this->save_repeater_data($post_id, $sub_field, $sub_value, $field['name'] . '_' . $sub_field['name']);
                    PLGT_Logger::cross_site_sync('Called save_repeater_data', [
                        'sub_field_name' => $sub_field['name']
                    ], 'debug');
                } else {
                    $group_data[$sub_field['name']] = 0;
                    PLGT_Logger::cross_site_sync('Repeater subfield not array, skipping save_repeater_data', [], 'debug');
                }
            } elseif (in_array($sub_field['type'], ['post_object', 'relationship', 'page_link', 'taxonomy']) && $skip_acf_entity_fields) {
                // PRESERVE: Skip updating entity sub-fields in group to preserve existing target data
                PLGT_Logger::cross_site_sync('PRESERVING ACF entity sub-field in group - skipping update to maintain target data', [
                    'group_field' => $field['name'] ?? 'unknown',
                    'sub_field_name' => $sub_field_name,
                    'sub_field_type' => $sub_field['type'],
                    'post_id' => $post_id
                ], 'warning');
                // Do NOT add to group_data - preserve existing target data
            } else {
                // Simple fields: text, textarea, wysiwyg, etc.
                $group_data[$sub_field['name']] = $sub_value;
            }
        }

        // For clone fields, use field name instead of key
        $field_identifier = ($field['type'] === 'clone') ? $field['name'] : $field['key'];
        PLGT_Logger::cross_site_sync('Saving group field', [
            'identifier' => $field_identifier,
            'data_keys' => implode(',', array_keys($group_data))
        ], 'debug');
        update_field($field_identifier, $group_data, $post_id);
    }

    /**
     * Extract clone field name from key
     *
     * @param string $field_key Clone field key (e.g., field_6780965997493_field_678092abfb76e)
     * @return string Clone field name (e.g., clone_banner)
     */
    private function extract_clone_field_name($field_key)
    {
        // Extract the part after the last '_field_'
        $parts = explode('_field_', $field_key);
        if (count($parts) >= 2) {
            $name_part = $parts[count($parts) - 1];
            // Remove any trailing field key parts
            $name_part = preg_replace('/_field_[a-f0-9]+$/', '', $name_part);
            return $name_part;
        }
        return $field_key;
    }

    /**
     * Import clone field
     *
     * @param int $post_id Post ID
     * @param array $field Field configuration
     * @param array $value Clone field value
     */
    private function import_clone_field($post_id, $field, $value, $skip_acf_entity_fields = true)
    {
        PLGT_Logger::cross_site_sync('import_clone_field called', [
            'post_id' => $post_id,
            'field_key' => $field['key'] ?? 'no_key',
            'field_name' => $field['name'] ?? 'no_name',
            'value_type' => gettype($value),
            'value_keys' => is_array($value) ? implode(',', array_keys($value)) : 'not_array'
        ], 'debug');

        if (!is_array($value)) {
            PLGT_Logger::cross_site_sync('import_clone_field: value is not array, skipping', [], 'debug');
            return;
        }

        // Clone fields are stored as individual meta keys with field name prefix
        // e.g., clone_banner_title_line_1, clone_banner_title_line_2, etc.
        $field_name = $field['name'] ?? '';
        if (empty($field_name)) {
            PLGT_Logger::cross_site_sync('import_clone_field: field name is empty, skipping', [], 'debug');
            return;
        }

        foreach ($value as $sub_field_name => $sub_value) {
            $meta_key = $field_name . '_' . $sub_field_name;
            PLGT_Logger::cross_site_sync('Saving clone subfield', [
                'meta_key' => $meta_key,
                'value_type' => gettype($sub_value)
            ], 'debug');

            // Handle image/file/gallery subfields - download and convert to attachment ID
            if (is_array($sub_value) && isset($sub_value['url'])) {
                // This is an image/file field
                $attachment_id = $this->download_and_import_media($sub_value['url'], $post_id);
                if ($attachment_id) {
                    update_post_meta($post_id, $meta_key, $attachment_id);

                    // Set alt text for images
                    if (isset($sub_value['alt'])) {
                        update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($sub_value['alt']));
                    }
                }
            } elseif (is_array($sub_value)) {
                // Serialize arrays (for repeater/gallery fields within clone)
                update_post_meta($post_id, $meta_key, maybe_serialize($sub_value));
            } else {
                // Simple values
                update_post_meta($post_id, $meta_key, $sub_value);
            }
        }

        // Also try to save using update_field as backup
        // For clone fields, use field name instead of key
        PLGT_Logger::cross_site_sync('Also trying update_field with field_name', [
            'field_name' => $field_name
        ], 'debug');
        update_field($field_name, $value, $post_id);
    }

    /**
     * Import flexible content field
     * 
     * @param int $post_id Post ID
     * @param array $field Field configuration
     * @param array $value Flexible content layouts
     */
    private function import_flexible_content_field($post_id, $field, $value)
    {
        if (!is_array($value)) {
            return;
        }

        $layouts = [];

        foreach ($value as $layout) {
            if (!isset($layout['acf_fc_layout'])) {
                continue;
            }

            $layout_name = $layout['acf_fc_layout'];
            $layout_data = [
                'acf_fc_layout' => $layout_name
            ];

            // Get layout config
            $layout_config = $field['layouts'][$layout_name] ?? null;
            if (!$layout_config) {
                continue;
            }

            // Import layout sub fields
            foreach ($layout_config['sub_fields'] as $sub_field) {
                $sub_field_key = $sub_field['key'];
                $sub_field_name = $sub_field['name'] ?? '';

                // Try to get value by subfield name first (cross-site sync compatibility)
                // Then fallback to field key for backward compatibility
                $sub_value = null;
                if (!empty($sub_field_name) && isset($layout[$sub_field_name])) {
                    $sub_value = $layout[$sub_field_name];
                } elseif (isset($layout[$sub_field_key])) {
                    $sub_value = $layout[$sub_field_key];
                }

                if ($sub_value === null) {
                    continue;
                }

                // Handle image/file/gallery subfields
                if (in_array($sub_field['type'], ['image', 'file'])) {
                    if (is_array($sub_value) && !empty($sub_value['url'])) {
                        $attachment_id = $this->download_and_import_media($sub_value['url'], $post_id);
                        if ($attachment_id) {
                            $layout_data[$sub_field['name']] = $attachment_id;
                            if ($sub_field['type'] === 'image' && !empty($sub_value['alt'])) {
                                update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($sub_value['alt']));
                            }
                        }
                    }
                } elseif ($sub_field['type'] === 'gallery') {
                    if (is_array($sub_value) && !empty($sub_value)) {
                        $attachment_ids = [];
                        foreach ($sub_value as $image) {
                            if (is_array($image) && !empty($image['url'])) {
                                $attachment_id = $this->download_and_import_media($image['url'], $post_id);
                                if ($attachment_id) {
                                    $attachment_ids[] = $attachment_id;
                                    if (!empty($image['alt'])) {
                                        update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image['alt']));
                                    }
                                }
                            }
                        }
                        if (!empty($attachment_ids)) {
                            $layout_data[$sub_field['name']] = $attachment_ids;
                        }
                    }
                } elseif ($sub_field['type'] === 'group') {
                    $layout_data[$sub_field['name']] = $this->import_nested_group_field($post_id, $sub_field, $sub_value);
                } elseif ($sub_field['type'] === 'repeater') {
                    $layout_data[$sub_field['name']] = $this->import_nested_repeater_field($post_id, $sub_field, $sub_value);
                } else {
                    $layout_data[$sub_field['name']] = $sub_value;
                }
            }

            $layouts[] = $layout_data;
        }

        update_field($field['key'], $layouts, $post_id);
    }

    /**
     * Import image field
     * 
     * @param int $post_id Post ID
     * @param array $field Field configuration
     * @param array|null $value Image data
     */
    private function import_image_field($post_id, $field, $value)
    {
        if (empty($value) || !is_array($value) || empty($value['url'])) {
            return;
        }

        $attachment_id = $this->download_and_import_media($value['url'], $post_id);
        if ($attachment_id) {
            update_field($field['key'], $attachment_id, $post_id);

            if (!empty($value['alt'])) {
                update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($value['alt']));
            }
        }
    }

    /**
     * Import gallery field
     * 
     * @param int $post_id Post ID
     * @param array $field Field configuration
     * @param array $value Gallery images
     */
    private function import_gallery_field($post_id, $field, $value)
    {
        // Handle serialized string format (from raw meta)
        if (is_string($value) && !empty($value)) {
            $value = maybe_unserialize($value);
            PLGT_Logger::cross_site_sync('Unserialized gallery field value for post', [
                'post_id' => $post_id,
                'field_name' => $field['name'],
                'original_type' => 'string',
                'unserialized_type' => gettype($value),
                'unserialized_count' => is_array($value) ? count($value) : 0
            ], 'debug');
        }

        if (!is_array($value) || empty($value)) {
            PLGT_Logger::cross_site_sync('Gallery field value is not valid array for post', [
                'post_id' => $post_id,
                'field_name' => $field['name'],
                'value_type' => gettype($value),
                'value_length' => is_scalar($value) ? strlen((string) $value) : null
            ], 'warning');
            return;
        }

        $attachment_ids = [];

        foreach ($value as $image) {
            $image_url = '';
            $image_alt = '';

            // Handle different input formats
            if (is_array($image) && isset($image['url'])) {
                // Structured format: {'id': 123, 'url': '...', 'alt': '...'}
                $image_url = $image['url'];
                $image_alt = $image['alt'] ?? '';
            } elseif (is_numeric($image)) {
                // Raw ID format: just ID number, need to get URL
                $image_url = wp_get_attachment_image_url($image, 'full');
                $image_alt = get_post_meta($image, '_wp_attachment_image_alt', true) ?: '';
            } elseif (is_string($image) && is_numeric($image)) {
                // Raw ID format as string: "123"
                $image_id = (int) $image;
                $image_url = wp_get_attachment_image_url($image_id, 'full');
                $image_alt = get_post_meta($image_id, '_wp_attachment_image_alt', true) ?: '';
            }

            if (empty($image_url)) {
                PLGT_Logger::cross_site_sync('Skipping gallery image for post - no URL', [
                    'post_id' => $post_id,
                    'field_name' => $field['name'],
                    'image_type' => gettype($image),
                    'image_keys' => is_array($image) ? array_keys($image) : 'not_array'
                ], 'warning');
                continue;
            }

            $attachment_id = $this->download_and_import_media($image_url, $post_id);
            if ($attachment_id) {
                $attachment_ids[] = $attachment_id;

                if (!empty($image_alt)) {
                    update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image_alt));
                }

                PLGT_Logger::cross_site_sync('Gallery image processed for post', [
                    'post_id' => $post_id,
                    'field_name' => $field['name'],
                    'image_type' => gettype($image),
                    'image_keys' => is_array($image) ? array_keys($image) : 'not_array',
                    'image_url_host' => \plgt_get_url_host($image_url),
                    'image_url_length' => strlen((string) $image_url),
                    'attachment_id' => $attachment_id
                ], 'debug');
            } else {
                PLGT_Logger::cross_site_sync('Failed to process gallery image for post', [
                    'post_id' => $post_id,
                    'field_name' => $field['name'],
                    'image_type' => gettype($image),
                    'image_keys' => is_array($image) ? array_keys($image) : 'not_array',
                    'image_url_host' => \plgt_get_url_host($image_url),
                    'image_url_length' => strlen((string) $image_url)
                ], 'error');
            }
        }

        if (!empty($attachment_ids)) {
            update_field($field['key'], $attachment_ids, $post_id);

            PLGT_Logger::cross_site_sync('Gallery field imported for post', [
                'post_id' => $post_id,
                'field_name' => $field['name'],
                'attachment_count' => count($attachment_ids)
            ], 'debug');
        }
    }

    /**
     * Import file field
     * 
     * @param int $post_id Post ID
     * @param array $field Field configuration
     * @param array|null $value File data
     */
    private function import_file_field($post_id, $field, $value)
    {
        if (empty($value) || !is_array($value) || empty($value['url'])) {
            return;
        }

        $attachment_id = $this->download_and_import_media($value['url'], $post_id);
        if ($attachment_id) {
            update_field($field['key'], $attachment_id, $post_id);
        }
    }

    /**
     * Import link field
     *
     * @param int $post_id Post ID
     * @param array $field Field configuration
     * @param mixed $value Link data
     */
    private function import_link_field($post_id, $field, $value)
    {
        // Handle serialized string format (from raw meta)
        if (is_string($value) && !empty($value)) {
            $value = maybe_unserialize($value);
            PLGT_Logger::cross_site_sync('Unserialized link field value for post', [
                'post_id' => $post_id,
                'field_name' => $field['name'],
                'original_type' => 'string',
                'unserialized_type' => gettype($value),
                'unserialized_keys' => is_array($value) ? array_keys($value) : 'not_array'
            ], 'debug');
        }

        if (!is_array($value) || empty($value)) {
            PLGT_Logger::cross_site_sync('Link field value is not valid array for post', [
                'post_id' => $post_id,
                'field_name' => $field['name'],
                'value_type' => gettype($value),
                'value_length' => is_scalar($value) ? strlen((string) $value) : null
            ], 'warning');
            return;
        }

        // Ensure the link has required structure
        $link_data = [
            'url' => $value['url'] ?? '',
            'title' => $value['title'] ?? '',
            'target' => $value['target'] ?? ''
        ];

        // Update the field
        update_field($field['key'], $link_data, $post_id);

        PLGT_Logger::cross_site_sync('Link field imported for post', [
            'post_id' => $post_id,
            'field_name' => $field['name'],
            'link_url_host' => \plgt_get_url_host($link_data['url']),
            'link_url_length' => strlen((string) $link_data['url']),
            'link_title_length' => strlen((string) $link_data['title'])
        ], 'debug');
    }

    /**
     * Download and import media file
     * 
     * @param string $url Media URL from Site A
     * @param int $post_id Post ID
     * @return int|false Attachment ID or false
     */
    private function download_and_import_media($url, $post_id, $allowed_host = null)
    {
        if (empty($url)) {
            return false;
        }

        // null = caller did not supply one, derive from the post. An explicitly
        // supplied empty host still fails closed below (term callers pass $post_id = 0).
        if ($allowed_host === null) {
            $allowed_host = \plgt_get_url_host(get_post_meta($post_id, '_plgt_sync_source_site', true));
        }
        $url = \plgt_is_safe_remote_media_url($url, $allowed_host, true);
        if (!$url) {
            PLGT_Logger::cross_site_sync('Blocked unsafe media URL', [
                'post_id' => $post_id,
                'allowed_host' => $allowed_host
            ], 'warning');
            return false;
        }

        require_once(ABSPATH . 'wp-admin/includes/media.php');
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');

        // Check if already exists on Site B
        $existing_id = $this->find_existing_attachment($url);
        if ($existing_id) {
            PLGT_Logger::cross_site_sync('Skipping download - attachment already exists', [
                'url_host' => \plgt_get_url_host($url),
                'url_length' => strlen((string) $url),
                'existing_attachment_id' => $existing_id,
                'post_id' => $post_id
            ], 'info');
            return $existing_id;
        }

        // Download and import from Site A
        PLGT_Logger::cross_site_sync('Downloading media from Site A', [
            'url_host' => \plgt_get_url_host($url),
            'url_length' => strlen((string) $url),
            'post_id' => $post_id
        ], 'info');

        // Extract filename from URL
        $url_path = parse_url($url, PHP_URL_PATH);
        $file_name = '';
        if (is_string($url_path) && '' !== $url_path) {
            $file_name = basename($url_path);
        }
        if (!$file_name) {
            $file_name = md5($url);
        }

        // Create temp file
        $tmp_file = wp_tempnam($file_name);
        if (!$tmp_file) {
            PLGT_Logger::cross_site_sync('Could not create temporary file', [
                'url_host' => \plgt_get_url_host($url),
                'url_length' => strlen((string) $url),
                'post_id' => $post_id
            ], 'warning');
            return false;
        }

        $response = wp_remote_get($url, [
            'timeout' => 300,
            'stream' => true,
            'filename' => $tmp_file,
            'headers' => [
                'Accept-Encoding' => 'identity',
            ],
        ]);

        if (is_wp_error($response)) {
            @unlink($tmp_file);
            PLGT_Logger::cross_site_sync('Failed to download media (wp_remote_get error)', [
                'url_host' => \plgt_get_url_host($url),
                'url_length' => strlen((string) $url),
                'post_id' => $post_id,
                'error_code' => $response->get_error_code(),
                'error_message' => $response->get_error_message()
            ], 'warning');
            return false;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if (200 !== $response_code) {
            @unlink($tmp_file);
            PLGT_Logger::cross_site_sync('Failed to download media (HTTP error)', [
                'url_host' => \plgt_get_url_host($url),
                'url_length' => strlen((string) $url),
                'post_id' => $post_id,
                'response_code' => $response_code
            ], 'warning');
            return false;
        }

        // Check if file was downloaded
        if (!file_exists($tmp_file) || filesize($tmp_file) === 0) {
            @unlink($tmp_file);
            PLGT_Logger::cross_site_sync('Downloaded file is empty or does not exist', [
                'url_host' => \plgt_get_url_host($url),
                'url_length' => strlen((string) $url),
                'post_id' => $post_id,
                'file_exists' => file_exists($tmp_file),
                'file_size' => file_exists($tmp_file) ? filesize($tmp_file) : 0
            ], 'warning');
            return false;
        }

        // Use media_handle_sideload for better control
        $file_array = [
            'name' => basename(parse_url($url, PHP_URL_PATH)),
            'tmp_name' => $tmp_file
        ];

        // Validate file extension
        $allowed_extensions = ['jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'zip'];
        $file_ext = strtolower(pathinfo($file_array['name'], PATHINFO_EXTENSION));

        if (!in_array($file_ext, $allowed_extensions)) {
            @unlink($tmp_file);
            PLGT_Logger::cross_site_sync('Invalid file extension', [
                'url_host' => \plgt_get_url_host($url),
                'url_length' => strlen((string) $url),
                'extension' => $file_ext,
                'post_id' => $post_id
            ], 'warning');
            return false;
        }

        $attachment_id = media_handle_sideload($file_array, $post_id);

        if (is_wp_error($attachment_id)) {
            @unlink($tmp_file);
            PLGT_Logger::cross_site_sync('Failed to import media (media_handle_sideload error)', [
                'url_host' => \plgt_get_url_host($url),
                'url_length' => strlen((string) $url),
                'post_id' => $post_id,
                'error_code' => $attachment_id->get_error_code(),
                'error_message' => $attachment_id->get_error_message()
            ], 'warning');
            return false;
        }

        // Store source URL for future lookups (to avoid re-downloading)
        if ($attachment_id) {
            update_post_meta($attachment_id, '_plgt_sync_source_url', $url);
            PLGT_Logger::cross_site_sync('Media downloaded and imported successfully', [
                'url_host' => \plgt_get_url_host($url),
                'url_length' => strlen((string) $url),
                'attachment_id' => $attachment_id,
                'post_id' => $post_id
            ], 'info');
        }

        return $attachment_id;
    }

    /**
     * Import nested group field (helper for nested groups)
     * 
     * @param int $post_id Post ID
     * @param array $field Group field configuration
     * @param array $value Group field value
     * @return array
     */
    private function import_nested_group_field($post_id, $field, $value)
    {
        if (!is_array($value)) {
            return [];
        }

        $group_data = [];

        // Get sub_fields if not available
        $sub_fields = $field['sub_fields'] ?? [];
        if (empty($sub_fields) && function_exists('acf_get_field')) {
            $full_field = acf_get_field($field['key']);
            if ($full_field && !empty($full_field['sub_fields'])) {
                $sub_fields = $full_field['sub_fields'];
            }
        }

        foreach ($sub_fields as $sub_field) {
            $sub_field_key = $sub_field['key'];
            $sub_field_name = $sub_field['name'] ?? '';

            // Try to get value by subfield name first (cross-site sync compatibility)
            // Then fallback to field key for backward compatibility
            $sub_value = null;
            if (!empty($sub_field_name) && isset($value[$sub_field_name])) {
                $sub_value = $value[$sub_field_name];
            } elseif (isset($value[$sub_field_key])) {
                $sub_value = $value[$sub_field_key];
            }

            if ($sub_value === null) {
                continue;
            }

            // Handle image/file/gallery subfields
            if (in_array($sub_field['type'], ['image', 'file'])) {
                if (is_array($sub_value) && !empty($sub_value['url'])) {
                    $attachment_id = $this->download_and_import_media($sub_value['url'], $post_id);
                    if ($attachment_id) {
                        $group_data[$sub_field['name']] = $attachment_id;
                        if ($sub_field['type'] === 'image' && !empty($sub_value['alt'])) {
                            update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($sub_value['alt']));
                        }
                    }
                }
            } elseif ($sub_field['type'] === 'gallery') {
                if (is_array($sub_value) && !empty($sub_value)) {
                    $attachment_ids = [];
                    foreach ($sub_value as $image) {
                        if (is_array($image) && !empty($image['url'])) {
                            $attachment_id = $this->download_and_import_media($image['url'], $post_id);
                            if ($attachment_id) {
                                $attachment_ids[] = $attachment_id;
                                if (!empty($image['alt'])) {
                                    update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image['alt']));
                                }
                            }
                        }
                    }
                    if (!empty($attachment_ids)) {
                        $group_data[$sub_field['name']] = $attachment_ids;
                    }
                }
            } elseif ($sub_field['type'] === 'group') {
                $group_data[$sub_field['name']] = $this->import_nested_group_field($post_id, $sub_field, $sub_value);
            } elseif ($sub_field['type'] === 'repeater') {
                $group_data[$sub_field['name']] = $this->import_nested_repeater_field($post_id, $sub_field, $sub_value);
            } else {
                $group_data[$sub_field['name']] = $sub_value;
            }
        }

        return $group_data;
    }

    /**
     * Import nested repeater field (helper for nested repeaters)
     * 
     * @param int $post_id Post ID
     * @param array $field Repeater field configuration
     * @param array $value Repeater rows
     * @return array
     */
    private function import_nested_repeater_field($post_id, $field, $value)
    {
        PLGT_Logger::cross_site_sync('import_nested_repeater_field called', [
            'post_id' => $post_id,
            'field_key' => $field['key'] ?? 'no_key',
            'value_type' => gettype($value),
            'value_count' => is_array($value) ? count($value) : 'N/A'
        ], 'debug');

        if (!is_array($value)) {
            PLGT_Logger::cross_site_sync('import_nested_repeater_field: value is not array, returning empty', [], 'debug');
            return [];
        }

        $rows = [];

        // Get sub_fields if not available
        $sub_fields = $field['sub_fields'] ?? [];
        if (empty($sub_fields) && function_exists('acf_get_field')) {
            $full_field = acf_get_field($field['key']);
            if ($full_field && !empty($full_field['sub_fields'])) {
                $sub_fields = $full_field['sub_fields'];
            }
        }

        foreach ($value as $row) {
            $row_data = [];

            foreach ($sub_fields as $sub_field) {
                $sub_field_key = $sub_field['key'];
                $sub_field_name = $sub_field['name'] ?? '';
                if (!isset($row[$sub_field_key])) {
                    continue;
                }

                $sub_value = $row[$sub_field_key];

                // Handle image/file/gallery subfields
                if (in_array($sub_field['type'], ['image', 'file'])) {
                    if (is_array($sub_value) && !empty($sub_value['url'])) {
                        $attachment_id = $this->download_and_import_media($sub_value['url'], $post_id);
                        if ($attachment_id) {
                            $row_data[$sub_field['name']] = $attachment_id;
                            if ($sub_field['type'] === 'image' && !empty($sub_value['alt'])) {
                                update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($sub_value['alt']));
                            }
                        }
                    }
                } elseif ($sub_field['type'] === 'gallery') {
                    if (is_array($sub_value) && !empty($sub_value)) {
                        $attachment_ids = [];
                        foreach ($sub_value as $image) {
                            if (is_array($image) && !empty($image['url'])) {
                                $attachment_id = $this->download_and_import_media($image['url'], $post_id);
                                if ($attachment_id) {
                                    $attachment_ids[] = $attachment_id;
                                    if (!empty($image['alt'])) {
                                        update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image['alt']));
                                    }
                                }
                            }
                        }
                        if (!empty($attachment_ids)) {
                            $row_data[$sub_field['name']] = $attachment_ids;
                        }
                    }
                } elseif ($sub_field['type'] === 'group') {
                    $row_data[$sub_field['name']] = $this->import_nested_group_field($post_id, $sub_field, $sub_value);
                } elseif ($sub_field['type'] === 'repeater') {
                    $row_data[$sub_field['name']] = $this->import_nested_repeater_field($post_id, $sub_field, $sub_value);
                } else {
                    $row_data[$sub_field['name']] = $sub_value;
                }
            }

            $rows[] = $row_data;
        }

        return $rows;
    }

    /**
     * Save repeater data to database
     *
     * @param int $post_id
     * @param array $field
     * @param array $rows
     * @param string $meta_key_prefix
     */
    private function save_repeater_data($post_id, $field, $rows, $meta_key_prefix)
    {
        // Force syntax check
        PLGT_Logger::cross_site_sync('save_repeater_data called - VERSION 2', [], 'info');
        PLGT_Logger::cross_site_sync('save_repeater_data details', [
            'post_id' => $post_id,
            'field_key' => $field['key'],
            'rows_count' => count($rows),
            'meta_key_prefix' => $meta_key_prefix
        ], 'debug');

        // Save repeater count
        update_post_meta($post_id, $meta_key_prefix, count($rows));
        update_post_meta($post_id, '_' . $meta_key_prefix, $field['key']);

        // BACKUP: Save repeater data in persistent storage to prevent ACF from deleting it
        // Use a custom prefix that ACF won't touch
        $backup_meta_key = '_plgt_repeater_backup_' . $meta_key_prefix;
        update_post_meta($post_id, $backup_meta_key, $rows);
        PLGT_Logger::cross_site_sync('Saved repeater backup', [
            'post_id' => $post_id,
            'backup_meta_key' => $backup_meta_key,
            'rows_count' => count($rows)
        ], 'debug');

        // Get sub_fields
        $sub_fields = $field['sub_fields'] ?? [];
        if (empty($sub_fields) && function_exists('acf_get_field')) {
            $full_field = acf_get_field($field['key']);
            if ($full_field && !empty($full_field['sub_fields'])) {
                $sub_fields = $full_field['sub_fields'];
            }
        }

        // Save each row
        foreach ($rows as $row_index => $row) {
            foreach ($sub_fields as $sub_field) {
                $sub_field_name = $sub_field['name'];
                $row_meta_key = $meta_key_prefix . '_' . $row_index . '_' . $sub_field_name;

                if (isset($row[$sub_field['key']])) {
                    $sub_value = $row[$sub_field['key']];

                    // Handle different field types
                    if (in_array($sub_field['type'], ['image', 'file']) && is_numeric($sub_value)) {
                        // Already attachment ID
                        update_post_meta($post_id, $row_meta_key, $sub_value);
                    } elseif ($sub_field['type'] === 'gallery' && is_array($sub_value)) {
                        // Array of attachment IDs
                        update_post_meta($post_id, $row_meta_key, $sub_value);
                    } else {
                        // Text, textarea, etc.
                        update_post_meta($post_id, $row_meta_key, $sub_value);
                    }

                    update_post_meta($post_id, '_' . $row_meta_key, $sub_field['key']);

                    PLGT_Logger::cross_site_sync('saved repeater row', [
                        'row_meta_key' => $row_meta_key,
                        'value_type' => gettype($sub_value),
                        'value_length' => is_scalar($sub_value) ? strlen((string) $sub_value) : null,
                        'value_count' => is_array($sub_value) ? count($sub_value) : null
                    ], 'debug');
                }
            }
        }
    }

    /**
     * Import taxonomies
     * 
     * @param int $post_id Post ID
     * @param array $taxonomies Taxonomy data
     */
    /**
     * Import Yoast SEO fields
     * 
     * @param int $post_id Post ID
     * @param array $yoast_fields Yoast SEO fields data
     */
    private function import_yoast_fields($post_id, $yoast_fields)
    {
        if (empty($yoast_fields)) {
            return;
        }

        PLGT_Logger::cross_site_sync('Importing Yoast SEO fields', [
            'post_id' => $post_id,
            'fields_count' => count($yoast_fields)
        ], 'info');

        foreach ($yoast_fields as $meta_key => $meta_value) {
            // Import Yoast SEO meta fields directly
            update_post_meta($post_id, $meta_key, $meta_value);
            PLGT_Logger::cross_site_sync('Imported Yoast SEO field', [
                'post_id' => $post_id,
                'meta_key' => $meta_key,
                'has_value' => !empty($meta_value)
            ], 'debug');
        }

        PLGT_Logger::cross_site_sync('Yoast SEO fields imported', [
            'post_id' => $post_id,
            'fields_count' => count($yoast_fields)
        ], 'info');
    }

    private function import_taxonomies($post_id, $taxonomies)
    {
        foreach ($taxonomies as $taxonomy => $terms) {
            if (!taxonomy_exists($taxonomy)) {
                continue;
            }

            $term_ids = [];

            foreach ($terms as $term_data) {
                $term_id = $term_data['term_id'] ?? 0;
                $term_name = $term_data['name'] ?? '';
                $term_slug = $term_data['slug'] ?? '';

                // Try to find existing term by slug
                $existing_term = get_term_by('slug', $term_slug, $taxonomy);

                if ($existing_term) {
                    $term_ids[] = $existing_term->term_id;
                } elseif (!empty($term_name)) {
                    // Create new term
                    $new_term = wp_insert_term($term_name, $taxonomy, [
                        'slug' => $term_slug
                    ]);

                    if (!is_wp_error($new_term)) {
                        $term_ids[] = $new_term['term_id'];
                    }
                }
            }

            if (!empty($term_ids)) {
                wp_set_object_terms($post_id, $term_ids, $taxonomy);
            }
        }

        PLGT_Logger::cross_site_sync('Taxonomies imported', [
            'post_id' => $post_id,
            'taxonomies' => array_keys($taxonomies)
        ], 'info');
    }

    /**
     * Import taxonomy term from sync data
     * 
     * @param array $data Sync data from Web A
     * @return array|WP_Error ['term_id' => int] or WP_Error
     */
    public function import_taxonomy_term($data)
    {
        $term_data = $data['term_data'] ?? [];
        $term_meta = $data['term_meta'] ?? [];
        $yoast_fields = $data['yoast_fields'] ?? [];
        $source_term_id = $data['source_term_id'] ?? 0;
        $source_site = esc_url_raw((string) ($data['source_site'] ?? ''));
        $target_term_id = isset($data['target_term_id']) && $data['target_term_id'] > 0 ? intval($data['target_term_id']) : null;

        PLGT_Logger::cross_site_sync('Starting taxonomy term import', [
            'source_term_id' => $source_term_id,
            'source_site' => $source_site,
            'target_term_id' => $target_term_id,
            'taxonomy' => $term_data['taxonomy'] ?? '',
            'term_name_length' => isset($term_data['name']) ? strlen((string) $term_data['name']) : 0
        ], 'info');

        // Validate taxonomy
        $taxonomy = $term_data['taxonomy'] ?? '';
        if (empty($taxonomy) || !taxonomy_exists($taxonomy)) {
            return new WP_Error('invalid_taxonomy', 'Invalid taxonomy: ' . $taxonomy);
        }

        // 1. Determine which term to update/create
        $existing_term_id = null;

        // Priority 1: Use target_term_id if provided
        if ($target_term_id) {
            $term = get_term($target_term_id, $taxonomy);
            if ($term && !is_wp_error($term)) {
                // Same ownership rule as the post branch - see note there.
                $requested_host = \plgt_get_url_host($source_site);
                $owner_host = \plgt_get_url_host(get_term_meta($target_term_id, '_plgt_sync_source_site', true));

                if (empty($requested_host) || $owner_host !== $requested_host) {
                    PLGT_Logger::cross_site_sync('Rejected target_term_id: source_site ownership mismatch', [
                        'target_term_id' => $target_term_id,
                        'requested_host' => $requested_host,
                        'owner_host' => $owner_host
                    ], 'warning');
                    return new WP_Error(
                        'target_term_ownership_mismatch',
                        'target_term_id does not belong to the requesting source_site'
                    );
                }

                $existing_term_id = $target_term_id;
                PLGT_Logger::cross_site_sync('Using provided target_term_id', [
                    'target_term_id' => $target_term_id
                ], 'info');
            } else {
                PLGT_Logger::cross_site_sync('Provided target_term_id does not exist, will create new term', [
                    'target_term_id' => $target_term_id
                ], 'warning');
            }
        }

        // Priority 2: Find existing term by source ID (if target_term_id not provided or invalid)
        if (!$existing_term_id && $source_site && $source_term_id) {
            $existing_term_id = $this->find_existing_term($source_site, $source_term_id, $taxonomy);
            if ($existing_term_id) {
                PLGT_Logger::cross_site_sync('Found existing term by source ID', [
                    'existing_term_id' => $existing_term_id,
                    'source_site' => $source_site,
                    'source_term_id' => $source_term_id
                ], 'info');
            }
        }

        // 2. Create or update term
        $term_name = $term_data['name'] ?? '';
        $term_slug = $term_data['slug'] ?? '';
        $term_description = $term_data['description'] ?? '';
        $term_parent = isset($term_data['parent']) && $term_data['parent'] > 0 ? intval($term_data['parent']) : 0;

        if ($existing_term_id) {
            // Update existing term
            $update_args = [
                'name' => $term_name,
                'description' => $term_description,
            ];

            // Only update slug if generating new one from translated name (will be done in translation service)
            // For now, keep existing slug

            $update_result = wp_update_term($existing_term_id, $taxonomy, $update_args);

            if (is_wp_error($update_result)) {
                PLGT_Logger::cross_site_sync('Failed to update term', [
                    'term_id' => $existing_term_id,
                    'error' => $update_result->get_error_message()
                ], 'error');
                return new WP_Error('update_failed', 'Failed to update term: ' . $update_result->get_error_message());
            }

            $term_id = $existing_term_id;

            PLGT_Logger::cross_site_sync('Updated existing term', [
                'term_id' => $term_id,
                'term_name_length' => strlen((string) $term_name)
            ], 'info');
        } else {
            // Create new term
            // Generate slug from name (will be regenerated from translated name later)
            $new_slug = sanitize_title($term_name);

            $insert_result = wp_insert_term($term_name, $taxonomy, [
                'slug' => $new_slug,
                'description' => $term_description,
                'parent' => $term_parent // Note: parent will be handled separately if needed
            ]);

            if (is_wp_error($insert_result)) {
                PLGT_Logger::cross_site_sync('Failed to create term', [
                    'term_name_length' => strlen((string) $term_name),
                    'taxonomy' => $taxonomy,
                    'error' => $insert_result->get_error_message()
                ], 'error');
                return new WP_Error('create_failed', 'Failed to create term: ' . $insert_result->get_error_message());
            }

            $term_id = $insert_result['term_id'];

            PLGT_Logger::cross_site_sync('Created new term', [
                'term_id' => $term_id,
                'term_name_length' => strlen((string) $term_name)
            ], 'info');
        }

        // 3. Store sync metadata
        if ($source_site && $source_term_id) {
            update_term_meta($term_id, '_plgt_sync_source_site', $source_site);
            update_term_meta($term_id, '_plgt_sync_source_term_id', $source_term_id);
            update_term_meta($term_id, '_plgt_sync_source_taxonomy', $taxonomy);
        }

        // Mirror of the post side: record the ACF entity-field policy so the
        // term translation pass knows whether to skip relationship/taxonomy fields.
        update_term_meta($term_id, '_plgt_acf_entity_sync_policy', $data['acf_entity_sync_policy'] ?? (($data['skip_acf_entity_fields'] ?? true) ? 'skip' : 'import'));

        // 4. Import term meta (ACF fields)
        if (!empty($term_meta)) {
            $this->import_term_meta($term_id, $term_meta, \plgt_get_url_host($source_site));
        }

        // 5. Import Yoast SEO fields
        if (!empty($yoast_fields)) {
            $this->import_yoast_term_fields($term_id, $yoast_fields, $taxonomy);
        }

        PLGT_Logger::cross_site_sync('Taxonomy term import completed', [
            'term_id' => $term_id,
            'term_meta_count' => count($term_meta),
            'yoast_fields_count' => count($yoast_fields)
        ], 'info');

        return [
            'term_id' => $term_id
        ];
    }

    /**
     * Find existing term by source site and term ID
     * 
     * @param string $source_site Source site URL
     * @param int $source_term_id Source term ID
     * @param string $taxonomy Taxonomy name
     * @return int|false Term ID or false
     */
    private function find_existing_term($source_site, $source_term_id, $taxonomy)
    {
        $args = [
            'taxonomy' => $taxonomy,
            'hide_empty' => false,
            'meta_query' => [
                'relation' => 'AND',
                [
                    'key' => '_plgt_sync_source_site',
                    'value' => $source_site,
                    'compare' => '='
                ],
                [
                    'key' => '_plgt_sync_source_term_id',
                    'value' => $source_term_id,
                    'compare' => '='
                ]
            ],
            'number' => 1,
            'fields' => 'ids'
        ];

        $terms = get_terms($args);
        return !empty($terms) && !is_wp_error($terms) ? $terms[0] : false;
    }

    /**
     * Import Yoast SEO fields for a term
     * 
     * @param int $term_id Term ID
     * @param array $yoast_fields Yoast SEO fields data
     * @param string $taxonomy Taxonomy name
     */
    private function import_yoast_term_fields($term_id, $yoast_fields, $taxonomy)
    {
        if (empty($yoast_fields)) {
            return;
        }

        if (!defined('WPSEO_VERSION') && !class_exists('WPSEO_Options')) {
            PLGT_Logger::cross_site_sync('Yoast SEO plugin not active, skipping Yoast SEO fields import for term', [], 'debug');
            return;
        }

        PLGT_Logger::cross_site_sync('Importing Yoast SEO fields for term', [
            'term_id' => $term_id,
            'taxonomy' => $taxonomy,
            'fields_count' => count($yoast_fields)
        ], 'info');

        // Get existing wpseo_taxonomy_meta option
        $taxonomy_meta = get_option('wpseo_taxonomy_meta', []);

        // Ensure structure exists
        if (!is_array($taxonomy_meta)) {
            $taxonomy_meta = [];
        }
        if (!isset($taxonomy_meta[$taxonomy]) || !is_array($taxonomy_meta[$taxonomy])) {
            $taxonomy_meta[$taxonomy] = [];
        }

        // Import Yoast SEO fields for this term
        $taxonomy_meta[$taxonomy][$term_id] = $yoast_fields;

        // Update option
        update_option('wpseo_taxonomy_meta', $taxonomy_meta);

        PLGT_Logger::cross_site_sync('Yoast SEO fields imported for term', [
            'term_id' => $term_id,
            'taxonomy' => $taxonomy,
            'fields_count' => count($yoast_fields)
        ], 'info');
    }

    /**
     * Import term meta (ACF fields)
     * 
     * @param int $term_id Term ID
     * @param array $term_meta Term meta data
     */
    private function import_term_meta($term_id, $term_meta, $allowed_host = null)
    {
        // TEMPORARILY DISABLE grouped processing to test regular import
        // $grouped_fields = $this->group_nested_repeater_fields($term_meta);

        // Process grouped fields first (nested repeaters within groups)
        // foreach ($grouped_fields as $group_key => $group_data) {
        //     PLGT_Logger::cross_site_sync('Processing grouped nested repeater fields', [
        //         'term_id' => $term_id,
        //         'group_key' => $group_key,
        //         'fields_count' => count($group_data['fields'])
        //     ], 'debug');

        //     $this->import_grouped_nested_repeater($term_id, $group_key, $group_data);
        // }

        // Process remaining individual fields
        foreach ($term_meta as $field_key => $field_data) {

            // Handle both structured data (old format) and raw meta (new format)
            if (is_array($field_data) && isset($field_data['name'])) {
                // Structured data format (old export)
                $field_name = $field_data['name'] ?? '';
                $field_value = $field_data['value'] ?? null;
                $field_type = $field_data['type'] ?? '';
            } else {
                // Raw meta format (new export) - field_data is the value directly
                $field_name = $field_key;
                $field_value = $field_data;
                $field_type = ''; // Will determine from field key pattern

                PLGT_Logger::cross_site_sync('Importing raw term meta', [
                    'term_id' => $term_id,
                    'field_key' => $field_key,
                    'field_value_type' => gettype($field_value),
                    'field_value_length' => is_scalar($field_value) ? strlen((string) $field_value) : null,
                    'field_value_count' => is_array($field_value) ? count($field_value) : null
                ], 'debug');
            }

            if (empty($field_name) || $field_value === null) {
                continue;
            }

            // For raw meta format, process special field types or set directly
            if (!is_array($field_data) || !isset($field_data['name'])) {
                // Check if this is a special field type that needs processing
                $is_gallery_field = strpos($field_key, 'gallery') !== false;
                $is_image_field = strpos($field_key, 'image') !== false && strpos($field_key, 'gallery') === false;
                $is_file_field = strpos($field_key, 'file') !== false && strpos($field_key, 'image') === false && strpos($field_key, 'gallery') === false;
                $is_link_field = strpos($field_key, 'link') !== false;

                // Additional check: detect field types by value structure
                if (!$is_gallery_field && !$is_link_field && is_string($field_value)) {
                    $unserialized = maybe_unserialize($field_value);

                    // Check if it's a gallery (array of IDs or image objects)
                    if (is_array($unserialized) && !empty($unserialized)) {
                        $first_item = reset($unserialized);
                        if (is_numeric($first_item) || (is_array($first_item) && isset($first_item['id']))) {
                            $is_gallery_field = true;
                            PLGT_Logger::cross_site_sync('Detected gallery field by value structure', [
                                'term_id' => $term_id,
                                'field_key' => $field_key,
                                'first_item_type' => gettype($first_item),
                                'first_item_keys' => is_array($first_item) ? array_keys($first_item) : 'not_array'
                            ], 'debug');
                        }
                        // Check if it's a link (has url/title/target keys)
                        elseif (isset($unserialized['url']) && (isset($unserialized['title']) || isset($unserialized['target']))) {
                            $is_link_field = true;
                            PLGT_Logger::cross_site_sync('Detected link field by value structure', [
                                'term_id' => $term_id,
                                'field_key' => $field_key,
                                'value_keys' => array_keys($unserialized)
                            ], 'debug');
                        }
                    }
                }

                if ($is_gallery_field || $is_image_field || $is_file_field || $is_link_field) {
                    // Create mock field object for processing
                    $field_type = $is_gallery_field ? 'gallery' : ($is_image_field ? 'image' : ($is_file_field ? 'file' : 'link'));
                    $mock_field = [
                        'key' => $field_key,
                        'name' => $field_key,
                        'type' => $field_type
                    ];

                    PLGT_Logger::cross_site_sync('Processing raw meta field', [
                        'term_id' => $term_id,
                        'field_key' => $field_key,
                        'field_type' => $field_type,
                        'value_type' => gettype($field_value)
                    ], 'debug');

                    // Process the field value
                    $this->import_term_field_value($term_id, $mock_field, $field_value, $allowed_host);
                } else {
                    // Regular fields - set directly to term meta
                    update_term_meta($term_id, $field_key, $field_value);

                    PLGT_Logger::cross_site_sync('Set raw term meta', [
                        'term_id' => $term_id,
                        'meta_key' => $field_key,
                        'value_type' => gettype($field_value)
                    ], 'debug');
                }

                continue;
            }

            // Structured data format - process normally
            // Get field object to determine type
            $field = acf_get_field($field_key);
            if (!$field) {
                // Try to find by name if key not found
                continue;
            }

            // Import field value based on type (download images/files)
            $this->import_term_field_value($term_id, $field, $field_value, $allowed_host);
        }

        PLGT_Logger::cross_site_sync('Term meta imported', [
            'term_id' => $term_id,
            'meta_count' => count($term_meta)
        ], 'info');
    }

    /**
     * Group fields that belong to nested structures within groups
     *
     * @param array $term_meta Raw term meta array
     * @return array Grouped fields by their parent structure
     */
    private function group_nested_repeater_fields($term_meta)
    {
        $grouped = [];

        foreach ($term_meta as $field_key => $field_value) {
            $parsed_structure = $this->parse_field_key_structure($field_key);
            if ($parsed_structure) {
                $this->add_to_grouped_structure($grouped, $parsed_structure, $field_value);
            }
        }

        return $grouped;
    }

    /**
     * Parse ACF field key structure recursively
     *
     * @param string $field_key Field key to parse
     * @return array|null Parsed structure or null if not a complex field
     */
    private function parse_field_key_structure($field_key)
    {
        $parts = explode('_', $field_key);
        if (count($parts) < 3) {
            return null; // Not a complex nested field
        }

        $structure = [];
        $current_path = [];

        for ($i = 0; $i < count($parts); $i++) {
            $part = $parts[$i];

            // Check if this part is a numeric index (repeater row)
            if (is_numeric($part)) {
                $row_index = (int)$part;

                // Look ahead to see if there are more parts
                if ($i + 1 < count($parts)) {
                    $remaining_parts = array_slice($parts, $i + 1);

                    // Try to find the next non-numeric part to determine structure
                    $next_non_numeric_index = -1;
                    for ($j = 0; $j < count($remaining_parts); $j++) {
                        if (!is_numeric($remaining_parts[$j])) {
                            $next_non_numeric_index = $j;
                            break;
                        }
                    }

                    if ($next_non_numeric_index >= 0) {
                        // This is a repeater row, followed by more structure
                        $structure[] = [
                            'type' => 'repeater_row',
                            'index' => $row_index,
                            'path' => $current_path
                        ];
                        $current_path[] = $row_index;
                        continue;
                    } else {
                        // This is the last numeric part, remaining parts are the field name
                        $field_name = implode('_', $remaining_parts);
                        $structure[] = [
                            'type' => 'field',
                            'name' => $field_name,
                            'path' => $current_path
                        ];
                        break;
                    }
                } else {
                    // No more parts, this shouldn't happen for valid fields
                    return null;
                }
            } else {
                // This is a field/group/repeater name
                if (empty($current_path)) {
                    // First level - this should be the root group name
                    $structure[] = [
                        'type' => 'group',
                        'name' => $part,
                        'path' => []
                    ];
                    $current_path[] = $part;
                } elseif (count($current_path) === 1) {
                    // Second level - this should be the repeater name within the group
                    $structure[] = [
                        'type' => 'repeater',
                        'name' => $part,
                        'path' => $current_path
                    ];
                    $current_path[] = $part;
                } else {
                    // Deeper levels - could be nested groups or repeaters
                    // For now, treat as field name (we'll handle nested structures later)
                    $remaining_parts = array_slice($parts, $i);
                    $field_name = implode('_', $remaining_parts);
                    $structure[] = [
                        'type' => 'field',
                        'name' => $field_name,
                        'path' => $current_path
                    ];
                    break;
                }
            }
        }

        return $structure;
    }

    /**
     * Add field value to grouped structure based on parsed structure
     *
     * @param array &$grouped Reference to grouped structure
     * @param array $structure Parsed field structure
     * @param mixed $field_value Field value
     */
    private function add_to_grouped_structure(&$grouped, $structure, $field_value)
    {
        if (empty($structure)) {
            return;
        }

        // Find the root group and top-level repeater
        $root_group = null;
        $top_repeater = null;

        foreach ($structure as $element) {
            if ($element['type'] === 'group' && empty($element['path'])) {
                $root_group = $element['name'];
            } elseif ($element['type'] === 'repeater' && count($element['path']) === 1) {
                $top_repeater = $element['name'];
            }
        }

        if (!$root_group || !$top_repeater) {
            return; // Not a valid nested repeater structure
        }

        $group_key = $root_group . '_' . $top_repeater;

        if (!isset($grouped[$group_key])) {
            $grouped[$group_key] = [
                'group_name' => $root_group,
                'repeater_name' => $top_repeater,
                'fields' => []
            ];
        }

        // Build the nested structure path
        $current = &$grouped[$group_key]['fields'];

        foreach ($structure as $element) {
            if ($element['type'] === 'repeater_row') {
                $row_index = $element['index'];
                if (!isset($current[$row_index])) {
                    $current[$row_index] = [];
                }
                $current = &$current[$row_index];
            } elseif ($element['type'] === 'field') {
                $field_name = $element['name'];
                $current[$field_name] = $field_value;
                break; // Field is the leaf node
            }
        }
    }

    /**
     * Import grouped nested repeater fields within a group
     *
     * @param int $term_id Term ID
     * @param string $group_key Group key (e.g., "province_province_info")
     * @param array $group_data Grouped data structure
     */
    private function import_grouped_nested_repeater($term_id, $group_key, $group_data)
    {
        $group_name = $group_data['group_name'];
        $repeater_name = $group_data['repeater_name'];

        // Get the group field
        $group_field = acf_get_field($group_name);
        if (!$group_field) {
            PLGT_Logger::cross_site_sync('Group field not found for nested repeater import', [
                'term_id' => $term_id,
                'group_name' => $group_name,
                'group_key' => $group_key
            ], 'warning');
            return;
        }

        // Find the repeater sub-field within the group
        $repeater_sub_field = null;
        if (!empty($group_field['sub_fields'])) {
            foreach ($group_field['sub_fields'] as $sub_field) {
                if ($sub_field['name'] === $repeater_name && $sub_field['type'] === 'repeater') {
                    $repeater_sub_field = $sub_field;
                    break;
                }
            }
        }

        if (!$repeater_sub_field) {
            PLGT_Logger::cross_site_sync('Repeater sub-field not found in group', [
                'term_id' => $term_id,
                'group_name' => $group_name,
                'repeater_name' => $repeater_name
            ], 'warning');
            return;
        }

        // Build the complete repeater data structure
        $repeater_data = $this->build_repeater_data_recursively($term_id, $group_data['fields'], $repeater_sub_field);

        if (!empty($repeater_data)) {
            PLGT_Logger::cross_site_sync('Importing grouped nested repeater data', [
                'term_id' => $term_id,
                'group_name' => $group_name,
                'repeater_name' => $repeater_name,
                'rows_count' => count($repeater_data)
            ], 'debug');

            // Use ACF update_field to save the repeater data directly to the term
            if (function_exists('update_field')) {
                update_field($repeater_sub_field['key'], $repeater_data, 'term_' . $term_id);
                PLGT_Logger::cross_site_sync('Successfully saved nested repeater data using update_field', [
                    'term_id' => $term_id,
                    'repeater_field_key' => $repeater_sub_field['key'],
                    'repeater_field_name' => $repeater_name,
                    'rows_count' => count($repeater_data)
                ], 'info');
            } else {
                PLGT_Logger::cross_site_sync('ACF update_field function not available, skipping nested repeater import', [
                    'term_id' => $term_id,
                    'repeater_field_name' => $repeater_name
                ], 'warning');
            }
        }
    }

    /**
     * Build repeater data structure recursively
     *
     * @param int $term_id Term ID
     * @param array $fields_data Raw fields data
     * @param array $repeater_field ACF repeater field configuration
     * @return array Processed repeater data
     */
    private function build_repeater_data_recursively($term_id, $fields_data, $repeater_field)
    {
        $repeater_data = [];
        ksort($fields_data); // Sort by row index

        foreach ($fields_data as $row_index => $row_fields) {
            $row_data = [];

            // Process each field in the row
            foreach ($row_fields as $sub_field_name => $field_value) {
                // Find the corresponding sub-field in the repeater
                $nested_sub_field = null;
                if (!empty($repeater_field['sub_fields'])) {
                    foreach ($repeater_field['sub_fields'] as $nested_field) {
                        if ($nested_field['name'] === $sub_field_name) {
                            $nested_sub_field = $nested_field;
                            break;
                        }
                    }
                }

                if ($nested_sub_field) {
                    // Handle different field types
                    if ($nested_sub_field['type'] === 'repeater' && is_array($field_value)) {
                        // Recursive handling for nested repeaters
                        $nested_repeater_data = $this->build_repeater_data_recursively($term_id, $field_value, $nested_sub_field);
                        if (!empty($nested_repeater_data)) {
                            $row_data[$sub_field_name] = $nested_repeater_data;
                        }
                    } elseif ($nested_sub_field['type'] === 'group' && is_array($field_value)) {
                        // Handle nested groups
                        $nested_group_data = $this->build_group_data_recursively($term_id, $field_value, $nested_sub_field);
                        if (!empty($nested_group_data)) {
                            $row_data[$sub_field_name] = $nested_group_data;
                        }
                    } else {
                        // Process regular field value
                        $processed_value = $this->process_nested_repeater_field_value($term_id, $nested_sub_field, $field_value);
                        if ($processed_value !== null) {
                            $row_data[$sub_field_name] = $processed_value;
                        }
                    }
                } else {
                    // Field not found in ACF structure, use raw value
                    $row_data[$sub_field_name] = $field_value;
                }
            }

            if (!empty($row_data)) {
                $repeater_data[] = $row_data;
            }
        }

        return $repeater_data;
    }

    /**
     * Build group data structure recursively
     *
     * @param int $term_id Term ID
     * @param array $fields_data Raw fields data
     * @param array $group_field ACF group field configuration
     * @return array Processed group data
     */
    private function build_group_data_recursively($term_id, $fields_data, $group_field)
    {
        $group_data = [];

        foreach ($fields_data as $sub_field_name => $field_value) {
            // Find the corresponding sub-field in the group
            $nested_sub_field = null;
            if (!empty($group_field['sub_fields'])) {
                foreach ($group_field['sub_fields'] as $nested_field) {
                    if ($nested_field['name'] === $sub_field_name) {
                        $nested_sub_field = $nested_field;
                        break;
                    }
                }
            }

            if ($nested_sub_field) {
                // Handle different field types
                if ($nested_sub_field['type'] === 'repeater' && is_array($field_value)) {
                    // Recursive handling for nested repeaters within groups
                    $nested_repeater_data = $this->build_repeater_data_recursively($term_id, $field_value, $nested_sub_field);
                    if (!empty($nested_repeater_data)) {
                        $group_data[$sub_field_name] = $nested_repeater_data;
                    }
                } elseif ($nested_sub_field['type'] === 'group' && is_array($field_value)) {
                    // Recursive handling for nested groups
                    $nested_group_data = $this->build_group_data_recursively($term_id, $field_value, $nested_sub_field);
                    if (!empty($nested_group_data)) {
                        $group_data[$sub_field_name] = $nested_group_data;
                    }
                } else {
                    // Process regular field value
                    $processed_value = $this->process_nested_repeater_field_value($term_id, $nested_sub_field, $field_value);
                    if ($processed_value !== null) {
                        $group_data[$sub_field_name] = $processed_value;
                    }
                }
            } else {
                // Field not found in ACF structure, use raw value
                $group_data[$sub_field_name] = $field_value;
            }
        }

        return $group_data;
    }

    /**
     * Process field value for nested repeater sub-fields
     *
     * @param int $term_id Term ID
     * @param array $field Field configuration
     * @param mixed $value Raw field value
     * @return mixed Processed field value
     */
    private function process_nested_repeater_field_value($term_id, $field, $value)
    {
        switch ($field['type']) {
            case 'image':
            case 'file':
                if (is_array($value) && !empty($value['url'])) {
                    $attachment_id = $this->download_and_import_media($value['url'], 0);
                    if ($attachment_id) {
                        if ($field['type'] === 'image' && !empty($value['alt'])) {
                            update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($value['alt']));
                        }
                        return $attachment_id;
                    }
                }
                return $value;

            case 'gallery':
                if (is_string($value)) {
                    $value = maybe_unserialize($value);
                }
                if (is_array($value) && !empty($value)) {
                    $attachment_ids = [];
                    foreach ($value as $image) {
                        if (is_array($image) && !empty($image['url'])) {
                            $attachment_id = $this->download_and_import_media($image['url'], 0);
                            if ($attachment_id) {
                                $attachment_ids[] = $attachment_id;
                                if (!empty($image['alt'])) {
                                    update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image['alt']));
                                }
                            }
                        }
                    }
                    return $attachment_ids;
                }
                return $value;

            case 'link':
                if (is_string($value)) {
                    $value = maybe_unserialize($value);
                }
                return $value;

            default:
                return $value;
        }
    }

    /**
     * Import term field value (download images/files if needed)
     * 
     * @param int $term_id Term ID
     * @param array $field Field configuration
     * @param mixed $value Field value
     */
    private function import_term_field_value($term_id, $field, $value, $allowed_host = null)
    {
        switch ($field['type']) {
            case 'image':
                $this->import_term_image_field($term_id, $field, $value, $allowed_host);
                break;

            case 'gallery':
                $this->import_term_gallery_field($term_id, $field, $value, $allowed_host);
                break;

            case 'file':
                $this->import_term_file_field($term_id, $field, $value, $allowed_host);
                break;

            case 'link':
                $this->import_term_link_field($term_id, $field, $value);
                break;

            case 'repeater':
                $this->import_term_repeater_field($term_id, $field, $value, $allowed_host);
                break;

            case 'group':
                $this->import_term_group_field($term_id, $field, $value, $allowed_host);
                break;

            default:
                // Simple fields: text, textarea, wysiwyg, number, etc.
                if (function_exists('update_field')) {
                    update_field($field['key'], $value, 'term_' . $term_id);
                } else {
                    update_term_meta($term_id, $field['name'], $value);
                }
                break;
        }
    }

    /**
     * Import image field for term
     * 
     * @param int $term_id Term ID
     * @param array $field Field configuration
     * @param array|null $value Image data
     */
    private function import_term_image_field($term_id, $field, $value, $allowed_host = null)
    {
        if (empty($value) || !is_array($value) || empty($value['url'])) {
            return;
        }

        // Download and import image (use term_id as context, but images are stored as post attachments)
        $attachment_id = $this->download_and_import_media($value['url'], 0, $allowed_host);
        if ($attachment_id) {
            if (function_exists('update_field')) {
                update_field($field['key'], $attachment_id, 'term_' . $term_id);
            } else {
                update_term_meta($term_id, $field['name'], $attachment_id);
            }

            if (!empty($value['alt'])) {
                update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($value['alt']));
            }

            PLGT_Logger::cross_site_sync('Term image field imported', [
                'term_id' => $term_id,
                'field_name' => $field['name'],
                'attachment_id' => $attachment_id
            ], 'debug');
        }
    }

    /**
     * Import gallery field for term
     * 
     * @param int $term_id Term ID
     * @param array $field Field configuration
     * @param array $value Gallery images
     */
    private function import_term_gallery_field($term_id, $field, $value, $allowed_host = null)
    {
        // Handle serialized string format (from raw term meta)
        if (is_string($value) && !empty($value)) {
            $value = maybe_unserialize($value);
            PLGT_Logger::cross_site_sync('Unserialized gallery field value', [
                'term_id' => $term_id,
                'field_name' => $field['name'],
                'original_type' => 'string',
                'unserialized_type' => gettype($value),
                'unserialized_count' => is_array($value) ? count($value) : 0
            ], 'debug');
        }

        if (!is_array($value) || empty($value)) {
            PLGT_Logger::cross_site_sync('Gallery field value is not valid array', [
                'term_id' => $term_id,
                'field_name' => $field['name'],
                'value_type' => gettype($value),
                'value_length' => is_scalar($value) ? strlen((string) $value) : null
            ], 'warning');
            return;
        }

        $attachment_ids = [];

        foreach ($value as $image) {
            $image_url = '';
            $image_alt = '';

            // Handle different input formats
            if (is_array($image) && isset($image['url'])) {
                // Structured format: {'id': 123, 'url': '...', 'alt': '...'}
                $image_url = $image['url'];
                $image_alt = $image['alt'] ?? '';
            } elseif (is_numeric($image)) {
                // Raw ID format: just ID number, need to get URL
                $image_url = wp_get_attachment_image_url($image, 'full');
                $image_alt = get_post_meta($image, '_wp_attachment_image_alt', true) ?: '';
            } elseif (is_string($image) && is_numeric($image)) {
                // Raw ID format as string: "123"
                $image_id = (int) $image;
                $image_url = wp_get_attachment_image_url($image_id, 'full');
                $image_alt = get_post_meta($image_id, '_wp_attachment_image_alt', true) ?: '';
            }

            if (empty($image_url)) {
                PLGT_Logger::cross_site_sync('Skipping gallery image - no URL', [
                    'term_id' => $term_id,
                    'field_name' => $field['name'],
                    'image_type' => gettype($image),
                    'image_keys' => is_array($image) ? array_keys($image) : 'not_array'
                ], 'warning');
                continue;
            }

            $attachment_id = $this->download_and_import_media($image_url, 0, $allowed_host);
            if ($attachment_id) {
                $attachment_ids[] = $attachment_id;

                if (!empty($image_alt)) {
                    update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image_alt));
                }

                PLGT_Logger::cross_site_sync('Gallery image processed', [
                    'term_id' => $term_id,
                    'field_name' => $field['name'],
                    'image_type' => gettype($image),
                    'image_keys' => is_array($image) ? array_keys($image) : 'not_array',
                    'image_url_host' => \plgt_get_url_host($image_url),
                    'image_url_length' => strlen((string) $image_url),
                    'attachment_id' => $attachment_id
                ], 'debug');
            } else {
                PLGT_Logger::cross_site_sync('Failed to process gallery image', [
                    'term_id' => $term_id,
                    'field_name' => $field['name'],
                    'image_type' => gettype($image),
                    'image_keys' => is_array($image) ? array_keys($image) : 'not_array',
                    'image_url_host' => \plgt_get_url_host($image_url),
                    'image_url_length' => strlen((string) $image_url)
                ], 'error');
            }
        }

        if (!empty($attachment_ids)) {
            if (function_exists('update_field')) {
                update_field($field['key'], $attachment_ids, 'term_' . $term_id);
            } else {
                update_term_meta($term_id, $field['name'], $attachment_ids);
            }

            PLGT_Logger::cross_site_sync('Term gallery field imported', [
                'term_id' => $term_id,
                'field_name' => $field['name'],
                'attachment_count' => count($attachment_ids)
            ], 'debug');
        }
    }

    /**
     * Import file field for term
     * 
     * @param int $term_id Term ID
     * @param array $field Field configuration
     * @param array|null $value File data
     */
    private function import_term_file_field($term_id, $field, $value, $allowed_host = null)
    {
        if (empty($value) || !is_array($value) || empty($value['url'])) {
            return;
        }

        $attachment_id = $this->download_and_import_media($value['url'], 0, $allowed_host);
        if ($attachment_id) {
            if (function_exists('update_field')) {
                update_field($field['key'], $attachment_id, 'term_' . $term_id);
            } else {
                update_term_meta($term_id, $field['name'], $attachment_id);
            }

            PLGT_Logger::cross_site_sync('Term file field imported', [
                'term_id' => $term_id,
                'field_name' => $field['name'],
                'attachment_id' => $attachment_id
            ], 'debug');
        }
    }

    /**
     * Import link field for term
     *
     * @param int $term_id Term ID
     * @param array $field Field configuration
     * @param mixed $value Link data
     */
    private function import_term_link_field($term_id, $field, $value)
    {
        // Handle serialized string format (from raw term meta)
        if (is_string($value) && !empty($value)) {
            $value = maybe_unserialize($value);
            PLGT_Logger::cross_site_sync('Unserialized link field value', [
                'term_id' => $term_id,
                'field_name' => $field['name'],
                'original_type' => 'string',
                'unserialized_type' => gettype($value),
                'unserialized_keys' => is_array($value) ? array_keys($value) : 'not_array'
            ], 'debug');
        }

        if (!is_array($value) || empty($value)) {
            PLGT_Logger::cross_site_sync('Link field value is not valid array', [
                'term_id' => $term_id,
                'field_name' => $field['name'],
                'value_type' => gettype($value),
                'value_length' => is_scalar($value) ? strlen((string) $value) : null
            ], 'warning');
            return;
        }

        // Ensure the link has required structure
        $link_data = [
            'url' => $value['url'] ?? '',
            'title' => $value['title'] ?? '',
            'target' => $value['target'] ?? ''
        ];

        // Update the field
        if (function_exists('update_field')) {
            update_field($field['key'], $link_data, 'term_' . $term_id);
        } else {
            update_term_meta($term_id, $field['name'], $link_data);
        }

        PLGT_Logger::cross_site_sync('Term link field imported', [
            'term_id' => $term_id,
            'field_name' => $field['name'],
            'link_url_host' => \plgt_get_url_host($link_data['url']),
            'link_url_length' => strlen((string) $link_data['url']),
            'link_title_length' => strlen((string) $link_data['title'])
        ], 'debug');
    }

    /**
     * Import repeater field for term
     * 
     * @param int $term_id Term ID
     * @param array $field Field configuration
     * @param array $value Repeater rows
     */
    private function import_term_repeater_field($term_id, $field, $value, $allowed_host = null)
    {
        if (!is_array($value)) {
            return;
        }

        $rows = [];

        foreach ($value as $row) {
            $row_data = [];

            // Get sub_fields if not available
            $sub_fields = $field['sub_fields'] ?? [];
            if (empty($sub_fields) && function_exists('acf_get_field')) {
                $full_field = acf_get_field($field['key']);
                if ($full_field && !empty($full_field['sub_fields'])) {
                    $sub_fields = $full_field['sub_fields'];
                }
            }

            foreach ($sub_fields as $sub_field) {
                $sub_field_key = $sub_field['key'];
                $sub_field_name = $sub_field['name'] ?? '';
                if (!isset($row[$sub_field_key])) {
                    continue;
                }

                $sub_value = $row[$sub_field_key];

                // Handle image/file/gallery subfields - download and convert to attachment ID
                if (in_array($sub_field['type'], ['image', 'file'])) {
                    if (is_array($sub_value) && !empty($sub_value['url'])) {
                        $attachment_id = $this->download_and_import_media($sub_value['url'], 0, $allowed_host);
                        if ($attachment_id) {
                            $row_data[$sub_field['name']] = $attachment_id;

                            // Set alt text for images
                            if ($sub_field['type'] === 'image' && !empty($sub_value['alt'])) {
                                update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($sub_value['alt']));
                            }
                        }
                    }
                } elseif ($sub_field['type'] === 'gallery') {
                    if (is_array($sub_value) && !empty($sub_value)) {
                        $attachment_ids = [];
                        foreach ($sub_value as $image) {
                            if (is_array($image) && !empty($image['url'])) {
                                $attachment_id = $this->download_and_import_media($image['url'], 0, $allowed_host);
                                if ($attachment_id) {
                                    $attachment_ids[] = $attachment_id;
                                    if (!empty($image['alt'])) {
                                        update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image['alt']));
                                    }
                                }
                            }
                        }
                        if (!empty($attachment_ids)) {
                            $row_data[$sub_field['name']] = $attachment_ids;
                        }
                    }
                } elseif ($sub_field['type'] === 'group') {
                    // Handle nested group field - recursively process subfields
                    $nested_group_data = [];
                    $nested_sub_fields = $sub_field['sub_fields'] ?? [];
                    if (empty($nested_sub_fields) && function_exists('acf_get_field')) {
                        $full_nested_field = acf_get_field($sub_field['key']);
                        if ($full_nested_field && !empty($full_nested_field['sub_fields'])) {
                            $nested_sub_fields = $full_nested_field['sub_fields'];
                        }
                    }

                    if (is_array($sub_value) && !empty($nested_sub_fields)) {
                        foreach ($nested_sub_fields as $nested_sub_field) {
                            $nested_sub_field_key = $nested_sub_field['key'];
                            $nested_sub_field_name = $nested_sub_field['name'] ?? '';

                            // Try both field key and field name
                            // Use array_key_exists to handle null values
                            $nested_sub_value = null;
                            if (array_key_exists($nested_sub_field_key, $sub_value)) {
                                $nested_sub_value = $sub_value[$nested_sub_field_key];
                            } elseif (array_key_exists($nested_sub_field_name, $sub_value)) {
                                $nested_sub_value = $sub_value[$nested_sub_field_name];
                            }

                            // For non-media fields, allow null/empty values to pass through
                            // For media fields, skip if value is null/empty
                            if ($nested_sub_value === null && !in_array($nested_sub_field['type'], ['image', 'file', 'gallery'])) {
                                PLGT_Logger::cross_site_sync('Nested group subfield not found in value (non-media field)', [
                                    'term_id' => $term_id,
                                    'field_name' => $field['name'] ?? '',
                                    'sub_field_name' => $sub_field_name,
                                    'nested_sub_field_name' => $nested_sub_field_name,
                                    'nested_sub_field_key' => $nested_sub_field_key,
                                    'nested_sub_field_type' => $nested_sub_field['type'] ?? '',
                                    'value_keys' => array_keys($sub_value)
                                ], 'debug');
                                continue;
                            } elseif ($nested_sub_value === null && in_array($nested_sub_field['type'], ['image', 'file', 'gallery'])) {
                                PLGT_Logger::cross_site_sync('Nested group media subfield not found or null in value', [
                                    'term_id' => $term_id,
                                    'field_name' => $field['name'] ?? '',
                                    'sub_field_name' => $sub_field_name,
                                    'nested_sub_field_name' => $nested_sub_field_name,
                                    'nested_sub_field_key' => $nested_sub_field_key,
                                    'nested_sub_field_type' => $nested_sub_field['type'] ?? '',
                                    'value_keys' => array_keys($sub_value),
                                    'value_has_key_by_key' => array_key_exists($nested_sub_field_key, $sub_value),
                                    'value_has_key_by_name' => array_key_exists($nested_sub_field_name, $sub_value)
                                ], 'debug');
                                // Skip media fields that are null/empty
                                continue;
                            }

                            // Handle images/files in nested group
                            if (in_array($nested_sub_field['type'], ['image', 'file'])) {
                                // Handle case where 'id' is a URL string (export issue from Site A)
                                $image_url = null;
                                if (is_array($nested_sub_value) && !empty($nested_sub_value['url'])) {
                                    $image_url = $nested_sub_value['url'];
                                } elseif (is_array($nested_sub_value) && !empty($nested_sub_value['id']) && filter_var($nested_sub_value['id'], FILTER_VALIDATE_URL)) {
                                    // Fallback: if 'id' is a URL string, use it
                                    $image_url = $nested_sub_value['id'];
                                    PLGT_Logger::cross_site_sync('Using id as URL for nested group image/file subfield', [
                                        'term_id' => $term_id,
                                        'field_name' => $field['name'] ?? '',
                                        'sub_field_name' => $sub_field_name,
                                        'nested_sub_field_name' => $nested_sub_field_name,
                                        'url_host' => \plgt_get_url_host($image_url),
                                            'url_length' => strlen((string) $image_url)
                                    ], 'debug');
                                }

                                if ($image_url) {
                                    $attachment_id = $this->download_and_import_media($image_url, 0, $allowed_host);
                                    if ($attachment_id) {
                                        $nested_group_data[$nested_sub_field['name']] = $attachment_id;
                                        if ($nested_sub_field['type'] === 'image' && !empty($nested_sub_value['alt'])) {
                                            update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($nested_sub_value['alt']));
                                        }

                                        PLGT_Logger::cross_site_sync('Nested group image/file subfield imported', [
                                            'term_id' => $term_id,
                                            'field_name' => $field['name'] ?? '',
                                            'sub_field_name' => $sub_field_name,
                                            'nested_sub_field_name' => $nested_sub_field_name,
                                            'attachment_id' => $attachment_id
                                        ], 'debug');
                                    } else {
                                        PLGT_Logger::cross_site_sync('Failed to download/import nested group image/file subfield', [
                                            'term_id' => $term_id,
                                            'field_name' => $field['name'] ?? '',
                                            'sub_field_name' => $sub_field_name,
                                            'nested_sub_field_name' => $nested_sub_field_name,
                                            'url_host' => \plgt_get_url_host($image_url),
                                            'url_length' => strlen((string) $image_url)
                                        ], 'warning');
                                    }
                                } else {
                                    PLGT_Logger::cross_site_sync('Nested group image/file subfield has no URL', [
                                        'term_id' => $term_id,
                                        'field_name' => $field['name'] ?? '',
                                        'sub_field_name' => $sub_field_name,
                                        'nested_sub_field_name' => $nested_sub_field_name,
                                        'nested_sub_value' => $nested_sub_value
                                    ], 'debug');
                                }
                            } elseif ($nested_sub_field['type'] === 'gallery') {
                                PLGT_Logger::cross_site_sync('Processing nested group gallery subfield', [
                                    'term_id' => $term_id,
                                    'field_name' => $field['name'] ?? '',
                                    'sub_field_name' => $sub_field_name,
                                    'nested_sub_field_name' => $nested_sub_field_name,
                                    'nested_sub_value_type' => gettype($nested_sub_value),
                                    'nested_sub_value_is_array' => is_array($nested_sub_value),
                                    'nested_sub_value_count' => is_array($nested_sub_value) ? count($nested_sub_value) : 0
                                ], 'debug');

                                if (is_array($nested_sub_value) && !empty($nested_sub_value)) {
                                    $attachment_ids = [];
                                    foreach ($nested_sub_value as $image) {
                                        if (is_array($image) && !empty($image['url'])) {
                                            $attachment_id = $this->download_and_import_media($image['url'], 0, $allowed_host);
                                            if ($attachment_id) {
                                                $attachment_ids[] = $attachment_id;
                                                if (!empty($image['alt'])) {
                                                    update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image['alt']));
                                                }
                                            }
                                        }
                                    }
                                    if (!empty($attachment_ids)) {
                                        $nested_group_data[$nested_sub_field['name']] = $attachment_ids;

                                        PLGT_Logger::cross_site_sync('Nested group gallery subfield imported', [
                                            'term_id' => $term_id,
                                            'field_name' => $field['name'] ?? '',
                                            'sub_field_name' => $sub_field_name,
                                            'nested_sub_field_name' => $nested_sub_field_name,
                                            'attachment_ids_count' => count($attachment_ids)
                                        ], 'debug');
                                    } else {
                                        PLGT_Logger::cross_site_sync('Nested group gallery subfield has no valid images', [
                                            'term_id' => $term_id,
                                            'field_name' => $field['name'] ?? '',
                                            'sub_field_name' => $sub_field_name,
                                            'nested_sub_field_name' => $nested_sub_field_name,
                                            'nested_sub_value' => $nested_sub_value
                                        ], 'debug');
                                    }
                                } else {
                                    PLGT_Logger::cross_site_sync('Nested group gallery subfield value is not array or empty', [
                                        'term_id' => $term_id,
                                        'field_name' => $field['name'] ?? '',
                                        'sub_field_name' => $sub_field_name,
                                        'nested_sub_field_name' => $nested_sub_field_name,
                                        'nested_sub_value' => $nested_sub_value
                                    ], 'debug');
                                }
                            } else {
                                // Other nested subfield types
                                $nested_group_data[$nested_sub_field['name']] = $nested_sub_value;
                            }
                        }
                    }

                    if (!empty($nested_group_data)) {
                        $row_data[$sub_field['name']] = $nested_group_data;
                    }
                } elseif ($sub_field['type'] === 'repeater') {
                    // Handle nested repeater field - recursively process rows
                    if (is_array($sub_value) && !empty($sub_value)) {
                        $nested_rows = [];
                        $nested_sub_fields = $sub_field['sub_fields'] ?? [];
                        if (empty($nested_sub_fields) && function_exists('acf_get_field')) {
                            $full_nested_field = acf_get_field($sub_field['key']);
                            if ($full_nested_field && !empty($full_nested_field['sub_fields'])) {
                                $nested_sub_fields = $full_nested_field['sub_fields'];
                            }
                        }

                        foreach ($sub_value as $nested_row) {
                            if (!is_array($nested_row)) {
                                continue;
                            }

                            $nested_row_data = [];
                            foreach ($nested_sub_fields as $nested_sub_field) {
                                $nested_sub_field_key = $nested_sub_field['key'];
                                $nested_sub_field_name = $nested_sub_field['name'] ?? '';

                                // Try both field key and field name
                                $nested_sub_value = null;
                                if (isset($nested_row[$nested_sub_field_key])) {
                                    $nested_sub_value = $nested_row[$nested_sub_field_key];
                                } elseif (isset($nested_row[$nested_sub_field_name])) {
                                    $nested_sub_value = $nested_row[$nested_sub_field_name];
                                }

                                if ($nested_sub_value === null) {
                                    continue;
                                }

                                // Handle images/files in nested repeater
                                if (in_array($nested_sub_field['type'], ['image', 'file'])) {
                                    PLGT_Logger::cross_site_sync('Processing nested repeater image/file subfield', [
                                        'term_id' => $term_id,
                                        'field_name' => $field['name'] ?? '',
                                        'sub_field_name' => $sub_field_name,
                                        'nested_sub_field_name' => $nested_sub_field_name,
                                        'nested_sub_field_type' => $nested_sub_field['type'],
                                        'nested_sub_value_type' => gettype($nested_sub_value),
                                        'has_url' => is_array($nested_sub_value) && !empty($nested_sub_value['url'])
                                    ], 'debug');

                                    // Handle case where 'id' is a URL string (export issue from Site A)
                                    $image_url = null;
                                    if (is_array($nested_sub_value) && !empty($nested_sub_value['url'])) {
                                        $image_url = $nested_sub_value['url'];
                                    } elseif (is_array($nested_sub_value) && !empty($nested_sub_value['id']) && filter_var($nested_sub_value['id'], FILTER_VALIDATE_URL)) {
                                        // Fallback: if 'id' is a URL string, use it
                                        $image_url = $nested_sub_value['id'];
                                        PLGT_Logger::cross_site_sync('Using id as URL for nested repeater image/file subfield', [
                                            'term_id' => $term_id,
                                            'field_name' => $field['name'] ?? '',
                                            'sub_field_name' => $sub_field_name,
                                            'nested_sub_field_name' => $nested_sub_field_name,
                                            'url_host' => \plgt_get_url_host($image_url),
                                            'url_length' => strlen((string) $image_url)
                                        ], 'debug');
                                    }

                                    if ($image_url) {
                                        $attachment_id = $this->download_and_import_media($image_url, 0, $allowed_host);
                                        if ($attachment_id) {
                                            $nested_row_data[$nested_sub_field['name']] = $attachment_id;
                                            if ($nested_sub_field['type'] === 'image' && !empty($nested_sub_value['alt'])) {
                                                update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($nested_sub_value['alt']));
                                            }

                                            PLGT_Logger::cross_site_sync('Nested repeater image/file subfield imported', [
                                                'term_id' => $term_id,
                                                'field_name' => $field['name'] ?? '',
                                                'sub_field_name' => $sub_field_name,
                                                'nested_sub_field_name' => $nested_sub_field_name,
                                                'attachment_id' => $attachment_id
                                            ], 'debug');
                                        } else {
                                            PLGT_Logger::cross_site_sync('Failed to download/import nested repeater image/file subfield', [
                                                'term_id' => $term_id,
                                                'field_name' => $field['name'] ?? '',
                                                'sub_field_name' => $sub_field_name,
                                                'nested_sub_field_name' => $nested_sub_field_name,
                                                'url_host' => \plgt_get_url_host($image_url),
                                            'url_length' => strlen((string) $image_url)
                                            ], 'warning');
                                        }
                                    } else {
                                        PLGT_Logger::cross_site_sync('Nested repeater image/file subfield has no URL', [
                                            'term_id' => $term_id,
                                            'field_name' => $field['name'] ?? '',
                                            'sub_field_name' => $sub_field_name,
                                            'nested_sub_field_name' => $nested_sub_field_name,
                                            'nested_sub_value' => $nested_sub_value
                                        ], 'debug');
                                    }
                                } elseif ($nested_sub_field['type'] === 'gallery') {
                                    if (is_array($nested_sub_value) && !empty($nested_sub_value)) {
                                        $attachment_ids = [];
                                        foreach ($nested_sub_value as $image) {
                                            if (is_array($image) && !empty($image['url'])) {
                                                $attachment_id = $this->download_and_import_media($image['url'], 0, $allowed_host);
                                                if ($attachment_id) {
                                                    $attachment_ids[] = $attachment_id;
                                                    if (!empty($image['alt'])) {
                                                        update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image['alt']));
                                                    }
                                                }
                                            }
                                        }
                                        if (!empty($attachment_ids)) {
                                            $nested_row_data[$nested_sub_field['name']] = $attachment_ids;
                                        }
                                    }
                                } else {
                                    // Other nested subfield types
                                    $nested_row_data[$nested_sub_field['name']] = $nested_sub_value;
                                }
                            }

                            if (!empty($nested_row_data)) {
                                $nested_rows[] = $nested_row_data;
                            }
                        }

                        if (!empty($nested_rows)) {
                            $row_data[$sub_field['name']] = $nested_rows;
                        }
                    }
                } else {
                    // Other subfield types
                    $row_data[$sub_field['name']] = $sub_value;
                }
            }

            $rows[] = $row_data;
        }

        if (!empty($rows)) {
            if (function_exists('update_field')) {
                update_field($field['key'], $rows, 'term_' . $term_id);
            } else {
                update_term_meta($term_id, $field['name'], $rows);
            }

            PLGT_Logger::cross_site_sync('Term repeater field imported', [
                'term_id' => $term_id,
                'field_name' => $field['name'] ?? '',
                'rows_count' => count($rows)
            ], 'debug');
        } else {
            PLGT_Logger::cross_site_sync('Term repeater field has no rows to import', [
                'term_id' => $term_id,
                'field_name' => $field['name'] ?? ''
            ], 'debug');
        }
    }

    /**
     * Import group field for term
     * 
     * @param int $term_id Term ID
     * @param array $field Field configuration
     * @param array $value Group field value
     */
    private function import_term_group_field($term_id, $field, $value, $allowed_host = null)
    {
        if (!is_array($value)) {
            PLGT_Logger::cross_site_sync('Term group field value is not array, skipping', [
                'term_id' => $term_id,
                'field_name' => $field['name'] ?? '',
                'value_type' => gettype($value)
            ], 'debug');
            return;
        }

        $group_data = [];

        // Get sub_fields if not available
        $sub_fields = $field['sub_fields'] ?? [];
        if (empty($sub_fields) && function_exists('acf_get_field')) {
            $full_field = acf_get_field($field['key']);
            if ($full_field && !empty($full_field['sub_fields'])) {
                $sub_fields = $full_field['sub_fields'];
            }
        }

        PLGT_Logger::cross_site_sync('Importing term group field', [
            'term_id' => $term_id,
            'field_name' => $field['name'] ?? '',
            'sub_fields_count' => count($sub_fields),
            'value_keys' => array_keys($value)
        ], 'debug');

        foreach ($sub_fields as $sub_field) {
            $sub_field_key = $sub_field['key'];
            $sub_field_name = $sub_field['name'] ?? '';

            // Try both field key and field name
            $sub_value = null;
            if (isset($value[$sub_field_key])) {
                $sub_value = $value[$sub_field_key];
            } elseif (isset($value[$sub_field_name])) {
                $sub_value = $value[$sub_field_name];
            }

            if ($sub_value === null) {
                PLGT_Logger::cross_site_sync('Term group subfield not found in value', [
                    'term_id' => $term_id,
                    'field_name' => $field['name'] ?? '',
                    'sub_field_name' => $sub_field_name,
                    'sub_field_key' => $sub_field_key,
                    'value_keys' => array_keys($value)
                ], 'debug');
                continue;
            }

            // Handle image/file/gallery subfields - download and convert to attachment ID
            if (in_array($sub_field['type'], ['image', 'file'])) {
                PLGT_Logger::cross_site_sync('Processing term group image/file subfield', [
                    'term_id' => $term_id,
                    'field_name' => $field['name'] ?? '',
                    'sub_field_name' => $sub_field_name,
                    'sub_field_type' => $sub_field['type'],
                    'sub_value_type' => gettype($sub_value),
                    'has_url' => is_array($sub_value) && !empty($sub_value['url'])
                ], 'debug');

                // Handle case where 'id' is a URL string (export issue from Site A)
                $image_url = null;
                if (is_array($sub_value) && !empty($sub_value['url'])) {
                    $image_url = $sub_value['url'];
                } elseif (is_array($sub_value) && !empty($sub_value['id']) && filter_var($sub_value['id'], FILTER_VALIDATE_URL)) {
                    // Fallback: if 'id' is a URL string, use it
                    $image_url = $sub_value['id'];
                    PLGT_Logger::cross_site_sync('Using id as URL for term group image/file subfield', [
                        'term_id' => $term_id,
                        'field_name' => $field['name'] ?? '',
                        'sub_field_name' => $sub_field_name,
                        'url_host' => \plgt_get_url_host($image_url),
                                            'url_length' => strlen((string) $image_url)
                    ], 'debug');
                }

                if ($image_url) {
                    $attachment_id = $this->download_and_import_media($image_url, 0, $allowed_host);
                    if ($attachment_id) {
                        $group_data[$sub_field['name']] = $attachment_id;

                        // Set alt text for images
                        if ($sub_field['type'] === 'image' && !empty($sub_value['alt'])) {
                            update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($sub_value['alt']));
                        }

                        PLGT_Logger::cross_site_sync('Term group image/file subfield imported', [
                            'term_id' => $term_id,
                            'field_name' => $field['name'] ?? '',
                            'sub_field_name' => $sub_field_name,
                            'attachment_id' => $attachment_id
                        ], 'debug');
                    } else {
                        PLGT_Logger::cross_site_sync('Failed to download/import term group image/file subfield', [
                            'term_id' => $term_id,
                            'field_name' => $field['name'] ?? '',
                            'sub_field_name' => $sub_field_name,
                            'url_host' => \plgt_get_url_host($image_url),
                                            'url_length' => strlen((string) $image_url)
                        ], 'warning');
                    }
                } else {
                    PLGT_Logger::cross_site_sync('Term group image/file subfield has no URL', [
                        'term_id' => $term_id,
                        'field_name' => $field['name'] ?? '',
                        'sub_field_name' => $sub_field_name,
                        'sub_value_type' => gettype($sub_value),
                        'sub_value_keys' => is_array($sub_value) ? array_keys($sub_value) : 'not_array',
                        'sub_value_length' => is_scalar($sub_value) ? strlen((string) $sub_value) : null
                    ], 'debug');
                }
            } elseif ($sub_field['type'] === 'gallery') {
                if (is_array($sub_value) && !empty($sub_value)) {
                    $attachment_ids = [];
                    foreach ($sub_value as $image) {
                        if (is_array($image) && !empty($image['url'])) {
                            $attachment_id = $this->download_and_import_media($image['url'], 0, $allowed_host);
                            if ($attachment_id) {
                                $attachment_ids[] = $attachment_id;
                                if (!empty($image['alt'])) {
                                    update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image['alt']));
                                }
                            }
                        }
                    }
                    if (!empty($attachment_ids)) {
                        $group_data[$sub_field['name']] = $attachment_ids;
                    }
                }
            } elseif ($sub_field['type'] === 'group') {
                // Handle nested group field - recursively process subfields
                $nested_group_data = [];
                $nested_sub_fields = $sub_field['sub_fields'] ?? [];
                if (empty($nested_sub_fields) && function_exists('acf_get_field')) {
                    $full_nested_field = acf_get_field($sub_field['key']);
                    if ($full_nested_field && !empty($full_nested_field['sub_fields'])) {
                        $nested_sub_fields = $full_nested_field['sub_fields'];
                    }
                }

                if (is_array($sub_value) && !empty($nested_sub_fields)) {
                    foreach ($nested_sub_fields as $nested_sub_field) {
                        $nested_sub_field_key = $nested_sub_field['key'];
                        $nested_sub_field_name = $nested_sub_field['name'] ?? '';

                        // Try both field key and field name
                        // Use array_key_exists to handle null values
                        $nested_sub_value = null;
                        if (array_key_exists($nested_sub_field_key, $sub_value)) {
                            $nested_sub_value = $sub_value[$nested_sub_field_key];
                        } elseif (array_key_exists($nested_sub_field_name, $sub_value)) {
                            $nested_sub_value = $sub_value[$nested_sub_field_name];
                        }

                        // For non-media fields, allow null/empty values to pass through
                        // For media fields, skip if value is null/empty
                        if ($nested_sub_value === null && !in_array($nested_sub_field['type'], ['image', 'file', 'gallery'])) {
                            continue;
                        } elseif ($nested_sub_value === null && in_array($nested_sub_field['type'], ['image', 'file', 'gallery'])) {
                            // Skip media fields that are null/empty
                            continue;
                        }

                        // Handle images/files in nested group
                        if (in_array($nested_sub_field['type'], ['image', 'file'])) {
                            // Handle case where 'id' is a URL string (export issue from Site A)
                            $image_url = null;
                            if (is_array($nested_sub_value) && !empty($nested_sub_value['url'])) {
                                $image_url = $nested_sub_value['url'];
                            } elseif (is_array($nested_sub_value) && !empty($nested_sub_value['id']) && filter_var($nested_sub_value['id'], FILTER_VALIDATE_URL)) {
                                // Fallback: if 'id' is a URL string, use it
                                $image_url = $nested_sub_value['id'];
                                PLGT_Logger::cross_site_sync('Using id as URL for nested group image/file subfield', [
                                    'term_id' => $term_id,
                                    'field_name' => $field['name'] ?? '',
                                    'sub_field_name' => $sub_field_name,
                                    'nested_sub_field_name' => $nested_sub_field_name,
                                    'url_host' => \plgt_get_url_host($image_url),
                                            'url_length' => strlen((string) $image_url)
                                ], 'debug');
                            }

                            if ($image_url) {
                                $attachment_id = $this->download_and_import_media($image_url, 0, $allowed_host);
                                if ($attachment_id) {
                                    $nested_group_data[$nested_sub_field['name']] = $attachment_id;
                                    if ($nested_sub_field['type'] === 'image' && !empty($nested_sub_value['alt'])) {
                                        update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($nested_sub_value['alt']));
                                    }

                                    PLGT_Logger::cross_site_sync('Nested group image/file subfield imported', [
                                        'term_id' => $term_id,
                                        'field_name' => $field['name'] ?? '',
                                        'sub_field_name' => $sub_field_name,
                                        'nested_sub_field_name' => $nested_sub_field_name,
                                        'attachment_id' => $attachment_id
                                    ], 'debug');
                                } else {
                                    PLGT_Logger::cross_site_sync('Failed to download/import nested group image/file subfield', [
                                        'term_id' => $term_id,
                                        'field_name' => $field['name'] ?? '',
                                        'sub_field_name' => $sub_field_name,
                                        'nested_sub_field_name' => $nested_sub_field_name,
                                        'url_host' => \plgt_get_url_host($image_url),
                                            'url_length' => strlen((string) $image_url)
                                    ], 'warning');
                                }
                            } else {
                                PLGT_Logger::cross_site_sync('Nested group image/file subfield has no URL', [
                                    'term_id' => $term_id,
                                    'field_name' => $field['name'] ?? '',
                                    'sub_field_name' => $sub_field_name,
                                    'nested_sub_field_name' => $nested_sub_field_name,
                                    'nested_sub_value' => $nested_sub_value
                                ], 'debug');
                            }
                        } elseif ($nested_sub_field['type'] === 'gallery') {
                            PLGT_Logger::cross_site_sync('Processing nested group gallery subfield', [
                                'term_id' => $term_id,
                                'field_name' => $field['name'] ?? '',
                                'sub_field_name' => $sub_field_name,
                                'nested_sub_field_name' => $nested_sub_field_name,
                                'nested_sub_value_type' => gettype($nested_sub_value),
                                'nested_sub_value_is_array' => is_array($nested_sub_value),
                                'nested_sub_value_count' => is_array($nested_sub_value) ? count($nested_sub_value) : 0
                            ], 'debug');

                            if (is_array($nested_sub_value) && !empty($nested_sub_value)) {
                                $attachment_ids = [];
                                foreach ($nested_sub_value as $image) {
                                    if (is_array($image) && !empty($image['url'])) {
                                        $attachment_id = $this->download_and_import_media($image['url'], 0, $allowed_host);
                                        if ($attachment_id) {
                                            $attachment_ids[] = $attachment_id;
                                            if (!empty($image['alt'])) {
                                                update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image['alt']));
                                            }
                                        }
                                    }
                                }
                                if (!empty($attachment_ids)) {
                                    $nested_group_data[$nested_sub_field['name']] = $attachment_ids;

                                    PLGT_Logger::cross_site_sync('Nested group gallery subfield imported', [
                                        'term_id' => $term_id,
                                        'field_name' => $field['name'] ?? '',
                                        'sub_field_name' => $sub_field_name,
                                        'nested_sub_field_name' => $nested_sub_field_name,
                                        'attachment_ids_count' => count($attachment_ids)
                                    ], 'debug');
                                } else {
                                    PLGT_Logger::cross_site_sync('Nested group gallery subfield has no valid images', [
                                        'term_id' => $term_id,
                                        'field_name' => $field['name'] ?? '',
                                        'sub_field_name' => $sub_field_name,
                                        'nested_sub_field_name' => $nested_sub_field_name,
                                        'nested_sub_value' => $nested_sub_value
                                    ], 'debug');
                                }
                            } else {
                                PLGT_Logger::cross_site_sync('Nested group gallery subfield value is not array or empty', [
                                    'term_id' => $term_id,
                                    'field_name' => $field['name'] ?? '',
                                    'sub_field_name' => $sub_field_name,
                                    'nested_sub_field_name' => $nested_sub_field_name,
                                    'nested_sub_value' => $nested_sub_value
                                ], 'debug');
                            }
                        } else {
                            // Other nested subfield types
                            $nested_group_data[$nested_sub_field['name']] = $nested_sub_value;
                        }
                    }
                }

                if (!empty($nested_group_data)) {
                    $group_data[$sub_field['name']] = $nested_group_data;
                }
            } elseif ($sub_field['type'] === 'repeater') {
                // Handle nested repeater field - recursively process rows
                PLGT_Logger::cross_site_sync('Processing term group nested repeater subfield', [
                    'term_id' => $term_id,
                    'field_name' => $field['name'] ?? '',
                    'sub_field_name' => $sub_field_name,
                    'sub_value_type' => gettype($sub_value),
                    'sub_value_is_array' => is_array($sub_value),
                    'sub_value_count' => is_array($sub_value) ? count($sub_value) : 0
                ], 'debug');

                if (is_array($sub_value) && !empty($sub_value)) {
                    $nested_rows = [];
                    $nested_sub_fields = $sub_field['sub_fields'] ?? [];
                    if (empty($nested_sub_fields) && function_exists('acf_get_field')) {
                        $full_nested_field = acf_get_field($sub_field['key']);
                        if ($full_nested_field && !empty($full_nested_field['sub_fields'])) {
                            $nested_sub_fields = $full_nested_field['sub_fields'];
                        }
                    }

                    PLGT_Logger::cross_site_sync('Processing nested repeater rows', [
                        'term_id' => $term_id,
                        'field_name' => $field['name'] ?? '',
                        'sub_field_name' => $sub_field_name,
                        'rows_count' => count($sub_value),
                        'nested_sub_fields_count' => count($nested_sub_fields)
                    ], 'debug');

                    foreach ($sub_value as $nested_row) {
                        if (!is_array($nested_row)) {
                            continue;
                        }

                        $nested_row_data = [];
                        foreach ($nested_sub_fields as $nested_sub_field) {
                            $nested_sub_field_key = $nested_sub_field['key'];
                            $nested_sub_field_name = $nested_sub_field['name'] ?? '';

                            // Try both field key and field name
                            // Also check array_key_exists to handle null values
                            $nested_sub_value = null;
                            if (array_key_exists($nested_sub_field_key, $nested_row)) {
                                $nested_sub_value = $nested_row[$nested_sub_field_key];
                            } elseif (array_key_exists($nested_sub_field_name, $nested_row)) {
                                $nested_sub_value = $nested_row[$nested_sub_field_name];
                            }

                            // For non-media fields, allow null/empty values to pass through
                            // For media fields, skip if value is null/empty
                            if ($nested_sub_value === null && !in_array($nested_sub_field['type'], ['image', 'file', 'gallery'])) {
                                PLGT_Logger::cross_site_sync('Nested repeater subfield not found in row (non-media field)', [
                                    'term_id' => $term_id,
                                    'field_name' => $field['name'] ?? '',
                                    'sub_field_name' => $sub_field_name,
                                    'nested_sub_field_name' => $nested_sub_field_name,
                                    'nested_sub_field_key' => $nested_sub_field_key,
                                    'nested_sub_field_type' => $nested_sub_field['type'] ?? '',
                                    'row_keys' => array_keys($nested_row)
                                ], 'debug');
                                continue;
                            } elseif ($nested_sub_value === null && in_array($nested_sub_field['type'], ['image', 'file', 'gallery'])) {
                                PLGT_Logger::cross_site_sync('Nested repeater media subfield not found or null in row', [
                                    'term_id' => $term_id,
                                    'field_name' => $field['name'] ?? '',
                                    'sub_field_name' => $sub_field_name,
                                    'nested_sub_field_name' => $nested_sub_field_name,
                                    'nested_sub_field_key' => $nested_sub_field_key,
                                    'nested_sub_field_type' => $nested_sub_field['type'] ?? '',
                                    'row_keys' => array_keys($nested_row),
                                    'row_has_key_by_key' => array_key_exists($nested_sub_field_key, $nested_row),
                                    'row_has_key_by_name' => array_key_exists($nested_sub_field_name, $nested_row)
                                ], 'debug');
                                // Skip media fields that are null/empty
                                continue;
                            }

                            // Handle images/files in nested repeater
                            if (in_array($nested_sub_field['type'], ['image', 'file'])) {
                                PLGT_Logger::cross_site_sync('Processing nested repeater image/file subfield', [
                                    'term_id' => $term_id,
                                    'field_name' => $field['name'] ?? '',
                                    'sub_field_name' => $sub_field_name,
                                    'nested_sub_field_name' => $nested_sub_field_name,
                                    'nested_sub_field_type' => $nested_sub_field['type'],
                                    'nested_sub_value_type' => gettype($nested_sub_value),
                                    'has_url' => is_array($nested_sub_value) && !empty($nested_sub_value['url'])
                                ], 'debug');

                                // Handle case where 'id' is a URL string (export issue from Site A)
                                $image_url = null;
                                if (is_array($nested_sub_value) && !empty($nested_sub_value['url'])) {
                                    $image_url = $nested_sub_value['url'];
                                } elseif (is_array($nested_sub_value) && !empty($nested_sub_value['id']) && filter_var($nested_sub_value['id'], FILTER_VALIDATE_URL)) {
                                    // Fallback: if 'id' is a URL string, use it
                                    $image_url = $nested_sub_value['id'];
                                    PLGT_Logger::cross_site_sync('Using id as URL for nested repeater image/file subfield', [
                                        'term_id' => $term_id,
                                        'field_name' => $field['name'] ?? '',
                                        'sub_field_name' => $sub_field_name,
                                        'nested_sub_field_name' => $nested_sub_field_name,
                                        'url_host' => \plgt_get_url_host($image_url),
                                            'url_length' => strlen((string) $image_url)
                                    ], 'debug');
                                }

                                if ($image_url) {
                                    $attachment_id = $this->download_and_import_media($image_url, 0, $allowed_host);
                                    if ($attachment_id) {
                                        $nested_row_data[$nested_sub_field['name']] = $attachment_id;
                                        if ($nested_sub_field['type'] === 'image' && !empty($nested_sub_value['alt'])) {
                                            update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($nested_sub_value['alt']));
                                        }

                                        PLGT_Logger::cross_site_sync('Nested repeater image/file subfield imported', [
                                            'term_id' => $term_id,
                                            'field_name' => $field['name'] ?? '',
                                            'sub_field_name' => $sub_field_name,
                                            'nested_sub_field_name' => $nested_sub_field_name,
                                            'attachment_id' => $attachment_id
                                        ], 'debug');
                                    } else {
                                        PLGT_Logger::cross_site_sync('Failed to download/import nested repeater image/file subfield', [
                                            'term_id' => $term_id,
                                            'field_name' => $field['name'] ?? '',
                                            'sub_field_name' => $sub_field_name,
                                            'nested_sub_field_name' => $nested_sub_field_name,
                                            'url_host' => \plgt_get_url_host($image_url),
                                            'url_length' => strlen((string) $image_url)
                                        ], 'warning');
                                    }
                                } else {
                                    PLGT_Logger::cross_site_sync('Nested repeater image/file subfield has no URL', [
                                        'term_id' => $term_id,
                                        'field_name' => $field['name'] ?? '',
                                        'sub_field_name' => $sub_field_name,
                                        'nested_sub_field_name' => $nested_sub_field_name,
                                        'nested_sub_value' => $nested_sub_value
                                    ], 'debug');
                                }
                            } elseif ($nested_sub_field['type'] === 'gallery') {
                                if (is_array($nested_sub_value) && !empty($nested_sub_value)) {
                                    $attachment_ids = [];
                                    foreach ($nested_sub_value as $image) {
                                        if (is_array($image) && !empty($image['url'])) {
                                            $attachment_id = $this->download_and_import_media($image['url'], 0, $allowed_host);
                                            if ($attachment_id) {
                                                $attachment_ids[] = $attachment_id;
                                                if (!empty($image['alt'])) {
                                                    update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image['alt']));
                                                }
                                            }
                                        }
                                    }
                                    if (!empty($attachment_ids)) {
                                        $nested_row_data[$nested_sub_field['name']] = $attachment_ids;
                                    }
                                }
                            } else {
                                // Other nested subfield types
                                $nested_row_data[$nested_sub_field['name']] = $nested_sub_value;
                            }
                        }

                        if (!empty($nested_row_data)) {
                            $nested_rows[] = $nested_row_data;
                        }
                    }

                    if (!empty($nested_rows)) {
                        $group_data[$sub_field['name']] = $nested_rows;

                        PLGT_Logger::cross_site_sync('Term group nested repeater subfield imported', [
                            'term_id' => $term_id,
                            'field_name' => $field['name'] ?? '',
                            'sub_field_name' => $sub_field_name,
                            'rows_count' => count($nested_rows)
                        ], 'debug');
                    } else {
                        PLGT_Logger::cross_site_sync('Term group nested repeater subfield has no rows to import', [
                            'term_id' => $term_id,
                            'field_name' => $field['name'] ?? '',
                            'sub_field_name' => $sub_field_name
                        ], 'debug');
                    }
                } else {
                    PLGT_Logger::cross_site_sync('Term group nested repeater subfield value is not array or empty', [
                        'term_id' => $term_id,
                        'field_name' => $field['name'] ?? '',
                        'sub_field_name' => $sub_field_name,
                        'sub_value_type' => gettype($sub_value),
                        'sub_value_is_array' => is_array($sub_value),
                        'sub_value_empty' => is_array($sub_value) ? empty($sub_value) : true
                    ], 'debug');
                }
            } else {
                // Other subfield types
                $group_data[$sub_field['name']] = $sub_value;
            }
        }

        if (!empty($group_data)) {
            if (function_exists('update_field')) {
                update_field($field['key'], $group_data, 'term_' . $term_id);
            } else {
                update_term_meta($term_id, $field['name'], $group_data);
            }

            PLGT_Logger::cross_site_sync('Term group field imported', [
                'term_id' => $term_id,
                'field_name' => $field['name'] ?? '',
                'group_data_keys' => array_keys($group_data)
            ], 'debug');
        } else {
            PLGT_Logger::cross_site_sync('Term group field has no data to import', [
                'term_id' => $term_id,
                'field_name' => $field['name'] ?? ''
            ], 'debug');
        }
    }
}