<?php

/**
 * ACF Media Field Helpers
 * Handles media field value conversion (image, gallery, file, link)
 */

namespace PLGT\AutoTranslate\ACF\Helpers;

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Media_Helpers')) {
    class Media_Helpers
    {
        /**
         * Convert media field value (image/gallery/file) to ID format
         * Handles URL to ID conversion and array format extraction
         * 
         * @param mixed $value The media value (URL, array, or ID)
         * @param string $field_type Field type (image, gallery, file)
         * @param string $field_label Field label for logging (optional)
         * @return mixed ID, array of IDs, or original value
         */
        public static function convert_media_to_id_format($value, $field_type, $field_label = '')
        {
            if (empty($value)) {
                return $value;
            }

            if ($field_type === 'gallery' && is_array($value)) {
                // Convert URLs to attachment IDs if needed using Collection
                $converted_ids = Collection::collect($value)
                    ->map(function ($item) {
                        if (is_numeric($item)) {
                            // Already an ID
                            return $item;
                        } elseif (is_string($item) && filter_var($item, FILTER_VALIDATE_URL)) {
                            // URL - convert to attachment ID
                            return attachment_url_to_postid($item);
                        } elseif (is_array($item)) {
                            // Array format - extract ID or convert URL
                            if (isset($item['ID']) && is_numeric($item['ID'])) {
                                return $item['ID'];
                            } elseif (isset($item['id']) && is_numeric($item['id'])) {
                                return $item['id'];
                            } elseif (isset($item['url']) && filter_var($item['url'], FILTER_VALIDATE_URL)) {
                                return attachment_url_to_postid($item['url']);
                            }
                        }
                        return null;
                    })
                    ->filter(function ($id) {
                        return $id !== null && $id !== false;
                    })
                    ->values()
                    ->all();
                
                if ($field_label) {
                    PLGT_Logger::acf_post('Converted gallery field', [
                        'field_label' => $field_label,
                        'converted_ids_count' => count($converted_ids),
                        'original_items_count' => count($value)
                    ], 'debug');
                }
                return $converted_ids;
            } elseif ($field_type === 'image') {
                // For image, convert URL to ID if needed
                if (is_numeric($value)) {
                    return $value;
                } elseif (is_string($value) && filter_var($value, FILTER_VALIDATE_URL)) {
                    // URL - convert to attachment ID
                    $attachment_id = attachment_url_to_postid($value);
                    if ($field_label && $attachment_id) {
                        PLGT_Logger::acf_post('Converted image URL to ID', [
                            'field_label' => $field_label,
                            'url' => $value,
                            'attachment_id' => $attachment_id
                        ], 'debug');
                    }
                    return $attachment_id ? $attachment_id : $value;
                } elseif (is_array($value)) {
                    if (isset($value['ID']) && is_numeric($value['ID'])) {
                        return $value['ID'];
                    } elseif (isset($value['id']) && is_numeric($value['id'])) {
                        return $value['id'];
                    } elseif (isset($value['url']) && filter_var($value['url'], FILTER_VALIDATE_URL)) {
                        $attachment_id = attachment_url_to_postid($value['url']);
                        return $attachment_id ? $attachment_id : $value;
                    } else {
                        return $value;
                    }
                } else {
                    return $value;
                }
            } elseif ($field_type === 'file') {
                // Similar to image
                if (is_numeric($value)) {
                    return $value;
                } elseif (is_string($value) && filter_var($value, FILTER_VALIDATE_URL)) {
                    $attachment_id = attachment_url_to_postid($value);
                    return $attachment_id ? $attachment_id : $value;
                } elseif (is_array($value)) {
                    if (isset($value['ID']) && is_numeric($value['ID'])) {
                        return $value['ID'];
                    } elseif (isset($value['id']) && is_numeric($value['id'])) {
                        return $value['id'];
                    } else {
                        return $value;
                    }
                } else {
                    return $value;
                }
            } elseif ($field_type === 'link') {
                // For link field, copy array directly (url, title, target)
                return is_array($value) ? $value : $value;
            } else {
                return $value;
            }
        }
    }
}
