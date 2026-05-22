<?php

/**
 * Metabox Base Class
 * Base class with common functionality for metaboxes
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_Metabox_Base')) {
    class PLGT_Metabox_Base
    {
        /**
         * Get current option page slug
         */
        protected function get_current_option_slug()
        {
            // Get from URL parameter first
            if (isset($_GET['page'])) {
                $current_page = sanitize_text_field($_GET['page']);
                
                // Try to get from ACF context
                if (function_exists('acf_get_options_pages')) {
                    $pages = acf_get_options_pages();
                    if (!empty($pages)) {
                        // First, try to match by menu_slug
                        foreach ($pages as $slug => $page) {
                            if (isset($page['menu_slug']) && $page['menu_slug'] === $current_page) {
                                return $slug;
                            }
                        }
                        // If not found, try to match slug key with current_page (with or without prefix)
                        foreach ($pages as $slug => $page) {
                            if ($slug === $current_page || (isset($page['menu_slug']) && str_replace('acf-options-', '', $page['menu_slug']) === $current_page)) {
                                return $slug;
                            }
                        }
                    }
                }
                
                // Fallback: remove acf-options- prefix if exists
                if (strpos($current_page, 'acf-options-') === 0) {
                    return str_replace('acf-options-', '', $current_page);
                }
                return $current_page;
            }

            return '';
        }

        /**
         * Detect language from option slug
         */
        protected function detect_language_from_option_slug($option_slug)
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
         * Get menu slugs for option pages
         */
        protected function get_option_page_menu_slugs($option_slugs, $current_page_url = '')
        {
            $menu_slugs = [];
            
            // Determine URL format from current page
            $use_prefix = false;
            if (!empty($current_page_url) && strpos($current_page_url, 'acf-options-') === 0) {
                $use_prefix = true;
            }
            
            if (!function_exists('acf_get_options_pages')) {
                foreach ($option_slugs as $option_slug) {
                    $menu_slugs[$option_slug] = $use_prefix ? 'acf-options-' . $option_slug : $option_slug;
                }
                return $menu_slugs;
            }
            
            $pages = acf_get_options_pages();
            if (empty($pages)) {
                foreach ($option_slugs as $option_slug) {
                    $menu_slugs[$option_slug] = $use_prefix ? 'acf-options-' . $option_slug : $option_slug;
                }
                return $menu_slugs;
            }
            
            // Build a lookup map: option_slug => menu_slug
            $slug_to_menu_map = [];
            foreach ($pages as $slug => $page) {
                if (isset($page['menu_slug'])) {
                    $slug_to_menu_map[$slug] = $page['menu_slug'];
                    $menu_slug_clean = str_replace('acf-options-', '', $page['menu_slug']);
                    if ($menu_slug_clean !== $page['menu_slug']) {
                        $slug_to_menu_map[$menu_slug_clean] = $page['menu_slug'];
                    }
                }
            }
            
            foreach ($option_slugs as $option_slug) {
                $found_menu_slug = null;
                
                if (isset($slug_to_menu_map[$option_slug])) {
                    $found_menu_slug = $slug_to_menu_map[$option_slug];
                } else {
                    foreach ($pages as $slug => $page) {
                        if (isset($page['menu_slug'])) {
                            $menu_slug = $page['menu_slug'];
                            $menu_slug_clean = str_replace('acf-options-', '', $menu_slug);
                            
                            if ($menu_slug_clean === $option_slug || $menu_slug === $option_slug) {
                                $found_menu_slug = $menu_slug;
                                break;
                            }
                        }
                    }
                }
                
                if ($found_menu_slug) {
                    if ($use_prefix && strpos($found_menu_slug, 'acf-options-') !== 0) {
                        $menu_slugs[$option_slug] = 'acf-options-' . $found_menu_slug;
                    } elseif (!$use_prefix && strpos($found_menu_slug, 'acf-options-') === 0) {
                        $menu_slugs[$option_slug] = str_replace('acf-options-', '', $found_menu_slug);
                    } else {
                        $menu_slugs[$option_slug] = $found_menu_slug;
                    }
                } else {
                    $menu_slugs[$option_slug] = $use_prefix ? 'acf-options-' . $option_slug : $option_slug;
                }
            }
            
            return $menu_slugs;
        }

        /**
         * Get option page titles
         */
        protected function get_option_page_titles($option_slugs)
        {
            $titles = [];
            
            if (!function_exists('acf_get_options_pages')) {
                foreach ($option_slugs as $option_slug) {
                    $titles[$option_slug] = $option_slug;
                }
                return $titles;
            }
            
            $pages = acf_get_options_pages();
            if (empty($pages)) {
                foreach ($option_slugs as $option_slug) {
                    $titles[$option_slug] = $option_slug;
                }
                return $titles;
            }
            
            foreach ($option_slugs as $option_slug) {
                $found_title = null;
                
                // Strategy 1: Try to find by slug key in pages array
                if (isset($pages[$option_slug])) {
                    $page = $pages[$option_slug];
                    $found_title = isset($page['page_title']) && !empty($page['page_title']) 
                        ? $page['page_title'] 
                        : (isset($page['menu_title']) && !empty($page['menu_title']) ? $page['menu_title'] : null);
                }
                
                // Strategy 2: Try to find by menu_slug match
                if (!$found_title) {
                    foreach ($pages as $slug => $page) {
                        if (isset($page['menu_slug'])) {
                            $menu_slug = $page['menu_slug'];
                            $menu_slug_clean = str_replace('acf-options-', '', $menu_slug);
                            
                            if ($menu_slug === $option_slug || $menu_slug_clean === $option_slug) {
                                $found_title = isset($page['page_title']) && !empty($page['page_title']) 
                                    ? $page['page_title'] 
                                    : (isset($page['menu_title']) && !empty($page['menu_title']) ? $page['menu_title'] : null);
                                break;
                            }
                        }
                    }
                }
                
                // Strategy 3: Try to find by matching array key
                if (!$found_title) {
                    foreach ($pages as $slug => $page) {
                        if ($slug === $option_slug) {
                            $found_title = isset($page['page_title']) && !empty($page['page_title']) 
                                ? $page['page_title'] 
                                : (isset($page['menu_title']) && !empty($page['menu_title']) ? $page['menu_title'] : null);
                            break;
                        }
                        $slug_clean = str_replace('acf-options-', '', $slug);
                        if ($slug_clean === $option_slug) {
                            $found_title = isset($page['page_title']) && !empty($page['page_title']) 
                                ? $page['page_title'] 
                                : (isset($page['menu_title']) && !empty($page['menu_title']) ? $page['menu_title'] : null);
                            break;
                        }
                    }
                }
                
                // Strategy 4: Try using acf_get_options_page()
                if (!$found_title && function_exists('acf_get_options_page')) {
                    $page = acf_get_options_page($option_slug);
                    if ($page && isset($page['page_title']) && !empty($page['page_title'])) {
                        $found_title = $page['page_title'];
                    } elseif ($page && isset($page['menu_title']) && !empty($page['menu_title'])) {
                        $found_title = $page['menu_title'];
                    } else {
                        $page = acf_get_options_page('acf-options-' . $option_slug);
                        if ($page && isset($page['page_title']) && !empty($page['page_title'])) {
                            $found_title = $page['page_title'];
                        } elseif ($page && isset($page['menu_title']) && !empty($page['menu_title'])) {
                            $found_title = $page['menu_title'];
                        }
                    }
                }
                
                // Strategy 5: Try to get title from WordPress admin menu
                if (!$found_title) {
                    global $submenu;
                    if (!empty($submenu)) {
                        foreach ($submenu as $parent => $items) {
                            foreach ($items as $item) {
                                if (isset($item[2]) && ($item[2] === $option_slug || $item[2] === 'acf-options-' . $option_slug)) {
                                    $found_title = !empty($item[0]) ? strip_tags($item[0]) : null;
                                    break 2;
                                }
                            }
                        }
                    }
                }
                
                // Strategy 6: Format title from slug (fallback)
                if (!$found_title) {
                    $title_parts = explode('-', $option_slug);
                    $formatted_parts = array_map('ucfirst', $title_parts);
                    $lang_codes = ['vi', 'en', 'zh', 'cn', 'hk'];
                    foreach ($formatted_parts as &$part) {
                        if (in_array(strtolower($part), $lang_codes)) {
                            $part = strtoupper($part);
                        }
                    }
                    $found_title = implode(' ', $formatted_parts);
                }
                
                $titles[$option_slug] = $found_title ? $found_title : $option_slug;
            }
            
            return $titles;
        }
    }
}
