<?php
/**
 * Integration Tests for Relationship Field Linking
 * 
 * @package PolylangGPTTranslate
 * @group Integration
 */

use PHPUnit\Framework\TestCase;

class RelationshipFieldTest extends TestCase
{
    /**
     * Test that Relationship Helpers class exists
     */
    public function testRelationshipHelpersExists()
    {
        $this->assertTrue(class_exists('PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers'));
    }

    /**
     * Test that link_relationship_field method exists
     */
    public function testLinkRelationshipFieldMethodExists()
    {
        $this->assertTrue(method_exists('PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers', 'link_relationship_field'));
    }

    /**
     * Test that handle_relationship_field_linking method exists
     */
    public function testHandleRelationshipFieldLinkingMethodExists()
    {
        $this->assertTrue(method_exists('PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers', 'handle_relationship_field_linking'));
    }

    /**
     * Test that convert_relationship_to_id_format method exists
     */
    public function testConvertRelationshipToIdFormatMethodExists()
    {
        $this->assertTrue(method_exists('PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers', 'convert_relationship_to_id_format'));
    }

    /**
     * Test that convert_original_relationship_to_id_format method exists
     */
    public function testConvertOriginalRelationshipToIdFormatMethodExists()
    {
        $this->assertTrue(method_exists('PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers', 'convert_original_relationship_to_id_format'));
    }

    /**
     * Test relationship field linking with mock data
     */
    public function testRelationshipFieldLinking()
    {
        // Skip if required classes are not available
        if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers') ||
            !function_exists('get_post_meta') ||
            !function_exists('get_post')) {
            $this->markTestSkipped('Required classes/functions not available');
        }

        // Mock field configuration
        $field = [
            'type' => 'relationship',
            'return_format' => 'id'
        ];

        // Mock original value (post ID)
        $original_value = 123;

        // Mock target language
        $target_lang = 'zh';

        // This test would need actual Polylang setup to work properly
        // For now, just test that the method doesn't throw errors
        $result = \PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers::handle_relationship_field_linking(
            $original_value,
            $field,
            $target_lang,
            'Test Field',
            'test context'
        );

        // Should return an array with value and linked keys
        $this->assertIsArray($result);
        $this->assertArrayHasKey('value', $result);
        $this->assertArrayHasKey('linked', $result);
        $this->assertIsBool($result['linked']);
    }

    /**
     * Test link_relationship_field with empty value
     */
    public function testLinkRelationshipFieldWithEmptyValue()
    {
        $field = ['type' => 'relationship', 'name' => 'test_field'];
        $result = PLGT_ACF_Field_Helpers::link_relationship_field(null, $field, 'vi');
        $this->assertNull($result);
    }

    /**
     * Test link_relationship_field with empty string
     */
    public function testLinkRelationshipFieldWithEmptyString()
    {
        $field = ['type' => 'relationship', 'name' => 'test_field'];
        $result = PLGT_ACF_Field_Helpers::link_relationship_field('', $field, 'vi');
        $this->assertEquals('', $result);
    }

    public function testConvertRelationshipToIdFormatExtractsIdsFromMixedArray()
    {
        $field = ['type' => 'relationship', 'return_format' => 'id'];
        $post_object = (object) ['ID' => 321];

        $result = \PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers::convert_relationship_to_id_format(
            [$post_object, '654', (object) ['post_title' => 'ignored'], 'not-numeric'],
            $field
        );

        $this->assertSame([321, '654'], $result);
    }

    public function testConvertRelationshipToIdFormatKeepsObjectReturnFormat()
    {
        $field = ['type' => 'relationship', 'return_format' => 'object'];
        $post_object = (object) ['ID' => 321];

        $result = \PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers::convert_relationship_to_id_format($post_object, $field);

        $this->assertSame($post_object, $result);
    }

    public function testConvertOriginalRelationshipToIdFormatHandlesObjectAndScalar()
    {
        $field = ['type' => 'relationship', 'return_format' => 'id'];
        $post_object = (object) ['ID' => 987];

        $this->assertSame(987, \PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers::convert_original_relationship_to_id_format($post_object, $field));
        $this->assertSame('123', \PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers::convert_original_relationship_to_id_format('123', $field));
    }
}