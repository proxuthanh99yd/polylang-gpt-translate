<?php
/**
 * Integration Tests for PLL State Handling
 * 
 * @package PolylangGPTTranslate
 * @group Integration
 */

use PHPUnit\Framework\TestCase;

class PllStateTest extends TestCase
{
    /**
     * Test that handle_pll_state method exists
     */
    public function testHandlePllStateMethodExists()
    {
        $this->assertTrue(method_exists('PLGT_ACF_Field_Helpers', 'handle_pll_state'));
    }

    /**
     * Test handle_pll_state with copy_once state
     */
    public function testHandlePllStateCopyOnce()
    {
        $field = [
            'type' => 'text',
            'name' => 'test_field',
            'translations' => 'copy_once'
        ];
        $original_value = 'Test value';
        $current_value = '';
        $result = PLGT_ACF_Field_Helpers::handle_pll_state(
            $field,
            $original_value,
            $current_value,
            'copy_once',
            'en',
            'vi',
            'full',
            true
        );

        $this->assertIsArray($result);
        $this->assertEquals('copy', $result['action']);
    }

    /**
     * Test handle_pll_state with sync state
     */
    public function testHandlePllStateSync()
    {
        $field = [
            'type' => 'text',
            'name' => 'test_field',
            'translations' => 'sync'
        ];
        $original_value = 'Test value';
        $current_value = 'Existing value';
        $result = PLGT_ACF_Field_Helpers::handle_pll_state(
            $field,
            $original_value,
            $current_value,
            'sync',
            'en',
            'vi',
            'full',
            false
        );

        $this->assertIsArray($result);
        $this->assertEquals('copy', $result['action']);
    }

    /**
     * Test handle_pll_state with ignore state
     */
    public function testHandlePllStateIgnore()
    {
        $field = [
            'type' => 'text',
            'name' => 'test_field',
            'translations' => 'ignore'
        ];
        $original_value = 'Test value';
        $current_value = '';
        $result = PLGT_ACF_Field_Helpers::handle_pll_state(
            $field,
            $original_value,
            $current_value,
            'ignore',
            'en',
            'vi',
            'full',
            true
        );

        $this->assertIsArray($result);
        $this->assertEquals('skip', $result['action']);
    }

    /**
     * Test handle_pll_state with translate state
     */
    public function testHandlePllStateTranslate()
    {
        $field = [
            'type' => 'text',
            'name' => 'test_field',
            'translations' => 'translate'
        ];
        $original_value = 'Test value';
        $current_value = '';
        $result = PLGT_ACF_Field_Helpers::handle_pll_state(
            $field,
            $original_value,
            $current_value,
            'translate',
            'en',
            'vi',
            'full',
            true
        );

        $this->assertIsArray($result);
        $this->assertEquals('translate', $result['action']);
    }
}