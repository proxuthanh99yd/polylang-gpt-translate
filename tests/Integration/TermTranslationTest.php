<?php
/**
 * Integration Tests for ACF Term Translation
 * 
 * @package PolylangGPTTranslate
 * @group Integration
 */

use PHPUnit\Framework\TestCase;

class TermTranslationTest extends TestCase
{
    /**
     * Test that ACF Term Handler class exists
     */
    public function testAcfTermHandlerExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Term_Handler'));
    }

    /**
     * Test that Term Field Processor class exists
     */
    public function testTermFieldProcessorExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Term_Field_Processor'));
    }

    /**
     * Test that Term Translation Service class exists
     */
    public function testTermTranslationServiceExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Term_Translation_Service'));
    }

    /**
     * Test that Term Save Callback class exists
     */
    public function testTermSaveCallbackExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Term_Save_Callback'));
    }

    /**
     * Test that Term Media Copier class exists
     */
    public function testTermMediaCopierExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Term_Media_Copier'));
    }

    /**
     * Test that Term Field Updater class exists
     */
    public function testTermFieldUpdaterExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Term_Field_Updater'));
    }

    /**
     * Test that Term Repeater Updater class exists
     */
    public function testTermRepeaterUpdaterExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Term_Repeater_Updater'));
    }

    /**
     * Test that Term Group Handler class exists
     */
    public function testTermGroupHandlerExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Term_Group_Handler'));
    }
}