<?php

use PHPUnit\Framework\TestCase;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Clone_Storage_Strategy;

class CloneStorageStrategyTest extends TestCase
{
    public function testSeamlessCloneWithoutPrefixUsesSubFieldName()
    {
        $field = [
            'type' => 'clone',
            'name' => 'hero_clone',
            'display' => 'seamless',
            'prefix_name' => 0,
        ];

        $this->assertTrue(Clone_Storage_Strategy::is_seamless($field));
        $this->assertFalse(Clone_Storage_Strategy::has_prefix_name($field));
        $this->assertSame('title', Clone_Storage_Strategy::resolve_meta_key($field, 'title'));
    }

    public function testSeamlessCloneWithPrefixUsesCloneFieldName()
    {
        $field = [
            'type' => 'clone',
            'name' => 'hero_clone',
            'display' => 'seamless',
            'prefix_name' => 1,
        ];

        $this->assertTrue(Clone_Storage_Strategy::is_seamless($field));
        $this->assertTrue(Clone_Storage_Strategy::has_prefix_name($field));
        $this->assertSame('hero_clone_title', Clone_Storage_Strategy::resolve_meta_key($field, 'title'));
    }

    public function testGroupCloneUsesParentFieldNameWhenProvided()
    {
        $field = [
            'type' => 'clone',
            'name' => 'hero_clone',
            'display' => 'group',
            'prefix_name' => 0,
        ];

        $this->assertFalse(Clone_Storage_Strategy::is_seamless($field));
        $this->assertSame('parent_group_title', Clone_Storage_Strategy::resolve_meta_key($field, 'title', 'parent_group'));
    }

    public function testMissingCloneNameFallsBackToSubFieldName()
    {
        $field = [
            'type' => 'clone',
            'display' => 'group',
        ];

        $this->assertSame('title', Clone_Storage_Strategy::resolve_meta_key($field, 'title'));
    }
}
