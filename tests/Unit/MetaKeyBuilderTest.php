<?php

use PHPUnit\Framework\TestCase;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Meta_Key_Builder;

class MetaKeyBuilderTest extends TestCase
{
    public function testBuildGroupSubFieldKey()
    {
        $this->assertSame('hero_title', Meta_Key_Builder::build_group_sub_field_key('hero', 'title'));
    }

    public function testBuildRepeaterRowSubFieldKey()
    {
        $this->assertSame('slides_2_caption', Meta_Key_Builder::build_repeater_row_sub_field_key('slides', 2, 'caption'));
    }

    public function testBuildNestedGroupSubFieldKey()
    {
        $this->assertSame('hero_cta_label', Meta_Key_Builder::build_nested_group_sub_field_key('hero_cta', 'label'));
    }

    public function testBuildNestedRepeaterRowSubFieldKey()
    {
        $this->assertSame('hero_cards_3_title', Meta_Key_Builder::build_nested_repeater_row_sub_field_key('hero_cards', 3, 'title'));
    }

    public function testBuildFieldReferenceKey()
    {
        $this->assertSame('_hero_title', Meta_Key_Builder::build_field_reference_key('hero_title'));
    }
}
