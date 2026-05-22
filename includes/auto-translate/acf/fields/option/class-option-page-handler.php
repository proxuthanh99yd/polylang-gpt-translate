<?php

/**
 * ACF Option Page Handler
 * Main handler for option page translation orchestration
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Option_Page_Handler')) {
    class PLGT_ACF_Option_Page_Handler
    {
        private $field_processor;
        private $group_handler;

        public function __construct()
        {
            $this->field_processor = new PLGT_ACF_Option_Page_Field_Processor();
            $this->group_handler = new PLGT_ACF_Option_Page_Group_Handler();
        }

        /**
         * Get option page translation mappings from wp_options
         */
        public static function get_option_translates()
        {
            $mappings = get_option('_pll_option_translates', []);
            return is_array($mappings) ? $mappings : [];
        }

        /**
         * Save option page translation mappings to wp_options
         */
        public static function save_option_translates($mappings)
        {
            return update_option('_pll_option_translates', $mappings);
        }

        /**
         * Get ACF fields for an option page
         */
        public static function get_acf_option_fields($option_slug, $skip_log = false)
        {
            if (!function_exists('get_field_objects') || !function_exists('acf_get_field_groups')) {
                return [];
            }

            // Determine storage key
            $storage_key = $option_slug;
            if (!self::has_language_suffix($option_slug)) {
                $storage_key = 'option';
            }

            // Get all field objects for this option page
            $all_field_objects = get_field_objects($storage_key);
            
            if (!$all_field_objects || !is_array($all_field_objects)) {
                if (!$skip_log) {
                    PLGT_Logger::option_page('No fields found for option page', [
                        'option_slug' => $option_slug,
                        'storage_key' => $storage_key
                    ], 'info');
                }
                return [];
            }

            // Get option page menu slug for matching
            $option_menu_slug = self::get_option_page_menu_slug($option_slug);
            
            if (!$skip_log) {
                PLGT_Logger::option_page('Looking for fields for option page', [
                    'option_slug' => $option_slug,
                    'menu_slug' => $option_menu_slug,
                    'storage_key' => $storage_key
                ], 'debug');
            }
            
            // Get all field groups and filter by location rules
            $matching_field_groups = self::get_field_groups_for_option_page($option_slug, $option_menu_slug, $skip_log);
            
            if (!$skip_log) {
                PLGT_Logger::option_page('Found matching field groups', [
                    'count' => count($matching_field_groups)
                ], 'debug');
            }
            
            if (empty($matching_field_groups)) {
                if (!$skip_log) {
                    PLGT_Logger::option_page('No field groups found matching option page, using all fields as fallback', [
                        'option_slug' => $option_slug
                    ], 'debug');
                }
                return $all_field_objects;
            }

            // Get all fields from matching field groups using Collection
            $matching_field_keys = Collection::collect($matching_field_groups)
                ->flatMap(function ($field_group) use ($skip_log) {
                    $group_key = $field_group['key'];
                    $group_fields = acf_get_fields($group_key);
                    
                    if (!$skip_log) {
                        PLGT_Logger::option_page('Field group has fields', [
                            'group_title' => $field_group['title'],
                            'group_key' => $group_key,
                            'fields_count' => is_array($group_fields) ? count($group_fields) : 0
                        ], 'debug');
                    }
                    
                    if (!is_array($group_fields)) {
                        return [];
                    }
                    
                    return Collection::collect($group_fields)
                        ->filter(function ($field) {
                            return isset($field['key']) && !empty($field['key']);
                        })
                        ->mapWithKeys(function ($field) {
                            $field_key = $field['key'];
                            $field_name = isset($field['name']) ? $field['name'] : '';
                            return [$field_key => $field_name];
                        })
                        ->all();
                })
                ->filter(function ($field_name, $field_key) {
                    return !empty($field_key) && !empty($field_name);
                })
                ->all();
            
            if (!$skip_log) {
                PLGT_Logger::option_page('Found field keys from matching field groups', [
                    'count' => count($matching_field_keys)
                ], 'debug');
            }
            
            // Filter field objects to only include fields from matching field groups
            $filtered_fields = Collection::collect($all_field_objects)
                ->filter(function ($field_config, $field_name) use ($matching_field_keys, $skip_log) {
                    $field_key = isset($field_config['key']) ? $field_config['key'] : '';
                    $is_matching = isset($matching_field_keys[$field_key]) || in_array($field_name, $matching_field_keys);
                    
                    if (!$is_matching && !$skip_log) {
                        PLGT_Logger::option_page('Field does not belong to matching field groups', [
                            'field_name' => $field_name,
                            'field_key' => $field_key
                        ], 'debug');
                    }
                    
                    return $is_matching;
                })
                ->all();

            if (!$skip_log) {
                PLGT_Logger::option_page('Found fields for option page', [
                    'option_slug' => $option_slug,
                    'filtered_count' => count($filtered_fields),
                    'total_count' => count($all_field_objects)
                ], 'debug');
            }

            return $filtered_fields;
        }

        /**
         * Get field groups that match the option page
         */
        private static function get_field_groups_for_option_page($option_slug, $option_menu_slug, $skip_log = false)
        {
            if (!function_exists('acf_get_field_groups')) {
                return [];
            }

            $all_field_groups = acf_get_field_groups();

            if (!$skip_log) {
                PLGT_Logger::option_page('Checking field groups for option page', [
                    'option_slug' => $option_slug,
                    'menu_slug' => $option_menu_slug,
                    'groups_count' => count($all_field_groups)
                ], 'debug');
            }

            return Collection::collect($all_field_groups)
                ->filter(function ($field_group) use ($option_slug, $option_menu_slug, $skip_log) {
                    $group_key = $field_group['key'] ?? 'unknown';
                    $group_title = $field_group['title'] ?? 'Unknown';
                    
                    if (empty($field_group['location']) || !is_array($field_group['location'])) {
                        if (!$skip_log) {
                            PLGT_Logger::option_page('Field group has no location rules, skipping', [
                                'group_title' => $group_title,
                                'group_key' => $group_key
                            ], 'debug');
                        }
                        return false;
                    }

                    $matches = Collection::collect($field_group['location'])
                        ->filter(function ($location_group) {
                            return is_array($location_group);
                        })
                        ->first(function ($location_group) use ($option_slug, $option_menu_slug, $group_title, $skip_log) {
                            return Collection::collect($location_group)
                                ->filter(function ($rule) {
                                    return isset($rule['param']) && isset($rule['value']);
                                })
                                ->every(function ($rule) use ($option_slug, $option_menu_slug, $group_title, $skip_log) {
                                    if ($rule['param'] === 'options_page') {
                                        $rule_value = $rule['value'];
                                        $operator = $rule['operator'] ?? '==';
                                        
                                        if (!$skip_log) {
                                            PLGT_Logger::option_page('Field group rule', [
                                                'group_title' => $group_title,
                                                'param' => $rule['param'],
                                                'operator' => $operator,
                                                'value' => $rule_value
                                            ], 'debug');
                                        }
                                        
                                        $rule_value_clean = str_replace('acf-options-', '', $rule_value);
                                        $option_slug_clean = str_replace('acf-options-', '', $option_slug);
                                        $menu_slug_clean = str_replace('acf-options-', '', $option_menu_slug);
                                        
                                        // RULE 2: Use separate if statements instead of elseif
                                        if ($operator === '==') {
                                            if ($rule_value === $option_slug || 
                                                $rule_value === $option_menu_slug ||
                                                $rule_value_clean === $option_slug ||
                                                $rule_value_clean === $option_slug_clean ||
                                                $rule_value_clean === $menu_slug_clean) {
                                                if (!$skip_log) {
                                                    PLGT_Logger::option_page('Field group matches', [
                                                        'group_title' => $group_title
                                                    ], 'debug');
                                                }
                                                return true;
                                            }
                                            return false;
                                        }
                                        
                                        if ($operator === '!=') {
                                            return $rule_value !== $option_slug && $rule_value !== $option_menu_slug;
                                        }
                                    }
                                    return false;
                                });
                        }) !== null;

                    if ($matches && !$skip_log) {
                        PLGT_Logger::option_page('Added matching field group', [
                            'group_title' => $group_title,
                            'group_key' => $group_key
                        ], 'debug');
                    }
                    
                    return $matches;
                })
                ->values()
                ->all();
        }

        /**
         * Get menu slug for an option page
         */
        private static function get_option_page_menu_slug($option_slug)
        {
            if (!function_exists('acf_get_options_pages')) {
                return $option_slug;
            }

            $pages = acf_get_options_pages();
            if (empty($pages)) {
                return $option_slug;
            }

            if (isset($pages[$option_slug]) && isset($pages[$option_slug]['menu_slug'])) {
                return $pages[$option_slug]['menu_slug'];
            }

            $matching_page = Collection::collect($pages)
                ->first(function ($page, $slug) use ($option_slug) {
                    if (!isset($page['menu_slug'])) {
                        return false;
                    }
                    $menu_slug = $page['menu_slug'];
                    $menu_slug_clean = str_replace('acf-options-', '', $menu_slug);
                    
                    return $menu_slug === $option_slug || $menu_slug_clean === $option_slug || $slug === $option_slug;
                });
            
            if ($matching_page && isset($matching_page['menu_slug'])) {
                return $matching_page['menu_slug'];
            }

            return $option_slug;
        }

        /**
         * Check if option slug has a language suffix
         */
        private static function has_language_suffix($option_slug)
        {
            if (!function_exists('pll_languages_list')) {
                return false;
            }
            
            $languages = pll_languages_list();
            $parts = explode('-', $option_slug);
            $last_part = end($parts);
            
            return in_array($last_part, $languages);
        }

        /**
         * Detect language from option slug
         */
        public static function detect_language_from_option_slug($option_slug)
        {
            $parts = explode('-', $option_slug);
            $last_part = end($parts);
            
            if (function_exists('pll_languages_list')) {
                $languages = pll_languages_list();
                if (in_array($last_part, $languages)) {
                    return $last_part;
                }
            }
            
            return '';
        }

        /**
         * Translate ACF fields for an option page
         */
        public function translate_acf_fields_for_option_page($target_option_slug, $source_option_slug, $source_lang, $target_lang)
        {
            PLGT_Logger::option_page('translate_acf_fields_for_option_page called', [
                'target_option_slug' => $target_option_slug,
                'source_option_slug' => $source_option_slug,
                'source_lang' => $source_lang,
                'target_lang' => $target_lang
            ], 'info');
            
            if (!function_exists('get_field_objects') || !function_exists('update_field')) {
                PLGT_Logger::option_page('ACF functions not available', [], 'warning');
                return;
            }

            // Get source fields
            $source_fields = self::get_acf_option_fields($source_option_slug);
            
            if (empty($source_fields)) {
                PLGT_Logger::option_page('No fields found for source option page', [
                    'source_option_slug' => $source_option_slug
                ], 'info');
                return;
            }

            PLGT_Logger::option_page('Found fields from source option page', [
                'source_option_slug' => $source_option_slug,
                'fields_count' => count($source_fields)
            ], 'debug');

            // Delegate to field processor
            $this->field_processor->process_fields(
                $target_option_slug,
                $source_option_slug,
                $source_fields,
                $source_lang,
                $target_lang,
                $this->group_handler
            );
        }

        /**
         * Translate all option pages based on configured mappings
         */
        public static function translate_all_option_pages()
        {
            $mappings = self::get_option_translates();
            
            if (empty($mappings)) {
                PLGT_Logger::option_page('No option page mappings configured', [], 'info');
                return;
            }

            PLGT_Logger::option_page('Processing option page mappings', [
                'mappings_count' => count($mappings)
            ], 'info');

            $handler = new self();

            Collection::collect($mappings)
                ->filter(function ($mapping) {
                    $source_option = $mapping['source_option'] ?? '';
                    $targets = is_array($mapping['targets'] ?? null) ? $mapping['targets'] : [];
                    return !empty($source_option) && !empty($targets);
                })
                ->each(function ($mapping) use ($handler) {
                    $source_option = $mapping['source_option'] ?? '';
                    $targets = $mapping['targets'] ?? [];

                    $source_lang = self::detect_language_from_option_slug($source_option);
                    if (empty($source_lang)) {
                        $source_lang = function_exists('pll_default_language') ? pll_default_language() : 'vi';
                    }

                    PLGT_Logger::option_page('Processing source option', [
                        'source_option' => $source_option,
                        'source_lang' => $source_lang
                    ], 'info');

                    Collection::collect($targets)
                        ->filter(function ($target) {
                            $target_lang = $target['lang'] ?? '';
                            $target_option = $target['target_option'] ?? '';
                            return !empty($target_lang) && !empty($target_option);
                        })
                        ->each(function ($target) use ($source_option, $source_lang, $handler) {
                            $target_lang = $target['lang'] ?? '';
                            $target_option = $target['target_option'] ?? '';

                            PLGT_Logger::option_page('Translating to target option', [
                                'target_option' => $target_option,
                                'target_lang' => $target_lang
                            ], 'info');
                            $handler->translate_acf_fields_for_option_page($target_option, $source_option, $source_lang, $target_lang);
                        });
                });
        }
    }
}
