<?php
/**
 * Converts field values to ACF format
 * 
 * @package PLGT_ACF_Term
 */

use PLGT\PLGT_Collection_Helper as Collection;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class PLGT_ACF_Term_Value_Converter
 * 
 * Converts raw meta values to ACF-compatible formats
 */
class PLGT_ACF_Term_Value_Converter
{
    /**
     * Convert a value to ACF format based on field type
     * 
     * RULE 2: Use separate if statements instead of switch
     * 
     * @param mixed $value The raw value
     * @param string $field_type The ACF field type
     * @return mixed The converted value
     */
    public function convert_to_acf_format($value, string $field_type)
    {
        if ($field_type === 'image') {
            return $this->convert_image_value($value);
        }
        
        if ($field_type === 'gallery') {
            return $this->convert_gallery_value($value);
        }
        
        if ($field_type === 'file') {
            return $this->convert_file_value($value);
        }
        
        return $value;
    }

    /**
     * Convert image value to ACF format
     * 
     * @param mixed $value The image value (ID or array)
     * @return array|int The ACF attachment array or original value
     */
    private function convert_image_value($value)
    {
        if (is_numeric($value)) {
            $attachment = acf_get_attachment($value);
            return $attachment ? $attachment : $value;
        }

        return $value;
    }

    /**
     * Convert gallery value to ACF format
     * 
     * @param array $value Array of image IDs
     * @return array Array of ACF attachment arrays
     */
    private function convert_gallery_value($value): array
    {
        if (!is_array($value)) {
            return [];
        }

        // Use Collection to convert gallery values
        return Collection::collect($value)
            ->map(function ($img_id) {
                if (is_numeric($img_id)) {
                    $attachment = acf_get_attachment($img_id);
                    return $attachment ? $attachment : $img_id;
                }
                return $img_id;
            })
            ->values()
            ->all();
    }

    /**
     * Convert file value to ACF format
     * 
     * @param mixed $value The file value
     * @return array|int The ACF attachment array or original value
     */
    private function convert_file_value($value)
    {
        return $this->convert_image_value($value);
    }
}

