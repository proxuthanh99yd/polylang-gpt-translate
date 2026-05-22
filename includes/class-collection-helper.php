<?php

/**
 * PLGT Collection Helper
 * Wrapper and utilities for Illuminate\Support\Collection
 */

namespace PLGT;

use Illuminate\Support\Collection;

if (!defined('ABSPATH')) {
    exit;
}

class PLGT_Collection_Helper
{
    /**
     * Create a collection from array
     *
     * @param array $items
     * @return Collection
     */
    public static function collect($items = [])
    {
        return new Collection($items);
    }

    /**
     * Create collection from ACF field sub_fields
     *
     * @param array $sub_fields
     * @return Collection
     */
    public static function collect_sub_fields($sub_fields)
    {
        return self::collect($sub_fields ?? []);
    }

    /**
     * Create collection from ACF repeater rows
     *
     * @param array $rows
     * @return Collection
     */
    public static function collect_repeater_rows($rows)
    {
        return self::collect($rows ?? []);
    }

    /**
     * Filter sub fields by pll_state
     *
     * @param array $sub_fields
     * @param string $pll_state
     * @return Collection
     */
    public static function filter_by_pll_state($sub_fields, $pll_state)
    {
        return self::collect_sub_fields($sub_fields)
            ->filter(function ($field) use ($pll_state) {
                $field_pll_state = $field['translations'] ?? '';
                return $field_pll_state === $pll_state;
            });
    }

    /**
     * Get ignored sub field names
     *
     * @param array $sub_fields
     * @return array
     */
    public static function get_ignored_sub_field_names($sub_fields)
    {
        return self::collect_sub_fields($sub_fields)
            ->filter(function ($field) {
                $pll_state = $field['translations'] ?? '';
                return $pll_state === 'ignore';
            })
            ->pluck('name')
            ->toArray();
    }

    /**
     * Get sub fields that should be processed (not ignored)
     *
     * @param array $sub_fields
     * @return Collection
     */
    public static function get_processable_sub_fields($sub_fields)
    {
        return self::collect_sub_fields($sub_fields)
            ->reject(function ($field) {
                $pll_state = $field['translations'] ?? '';
                return $pll_state === 'ignore';
            });
    }

    /**
     * Map sub fields to their names
     *
     * @param array $sub_fields
     * @return Collection
     */
    public static function map_sub_field_names($sub_fields)
    {
        return self::collect_sub_fields($sub_fields)
            ->pluck('name');
    }

    /**
     * Group fields by type
     *
     * @param array $fields
     * @return Collection
     */
    public static function group_fields_by_type($fields)
    {
        return self::collect($fields)
            ->groupBy(function ($field) {
                return $field['type'] ?? 'unknown';
            });
    }

    /**
     * Filter fields by type
     *
     * @param array $fields
     * @param string|array $types
     * @return Collection
     */
    public static function filter_fields_by_type($fields, $types)
        {
        $types = is_array($types) ? $types : [$types];
        
        return self::collect($fields)
            ->filter(function ($field) use ($types) {
                return in_array($field['type'] ?? '', $types);
            });
    }

    /**
     * Extract field values from array
     *
     * @param array $data
     * @param string $key
     * @return Collection
     */
    public static function extract_values($data, $key)
    {
        return self::collect($data)
            ->pluck($key)
            ->filter();
    }

    /**
     * Deep map array values
     *
     * @param array $items
     * @param callable $callback
     * @return Collection
     */
    public static function deep_map($items, callable $callback)
    {
        return self::collect($items)
            ->map(function ($item) use ($callback) {
                if (is_array($item)) {
                    return self::deep_map($item, $callback)->toArray();
                }
                return $callback($item);
            });
    }

    /**
     * Flatten nested array structure
     *
     * @param array $items
     * @param int $depth
     * @return Collection
     */
    public static function flatten_array($items, $depth = INF)
    {
        return self::collect($items)->flatten($depth);
    }

    /**
     * Transform repeater rows with sub field processing
     *
     * @param array $rows
     * @param array $sub_fields
     * @param callable $processor
     * @return Collection
     */
    public static function transform_repeater_rows($rows, $sub_fields, callable $processor)
    {
        $ignored_names = self::get_ignored_sub_field_names($sub_fields);
        
        return self::collect_repeater_rows($rows)
            ->map(function ($row, $index) use ($ignored_names, $sub_fields, $processor) {
                // Filter out ignored fields from row
                $filtered_row = self::collect($row)
                    ->reject(function ($value, $key) use ($ignored_names) {
                        return in_array($key, $ignored_names);
                    })
                    ->toArray();
                
                return $processor($filtered_row, $index, $sub_fields);
            });
    }

    /**
     * Chunk array into smaller arrays
     *
     * @param array $items
     * @param int $size
     * @return Collection
     */
    public static function chunk_array($items, $size)
    {
        return self::collect($items)->chunk($size);
    }

    /**
     * Get unique values from array
     *
     * @param array $items
     * @param string|null $key
     * @return Collection
     */
    public static function unique_values($items, $key = null)
    {
        $collection = self::collect($items);
        
        if ($key) {
            return $collection->unique($key);
        }
        
        return $collection->unique();
    }

    /**
     * Sort array by key
     *
     * @param array $items
     * @param string $key
     * @param int $direction SORT_ASC or SORT_DESC
     * @return Collection
     */
    public static function sort_by_key($items, $key, $direction = SORT_ASC)
    {
        return self::collect($items)
            ->sortBy($key, $direction === SORT_DESC ? SORT_DESC : SORT_ASC);
    }

    /**
     * Merge multiple arrays
     *
     * @param array ...$arrays
     * @return Collection
     */
    public static function merge_arrays(...$arrays)
    {
        $collection = self::collect([]);
        
        foreach ($arrays as $array) {
            $collection = $collection->merge($array);
        }
        
        return $collection;
    }
}
