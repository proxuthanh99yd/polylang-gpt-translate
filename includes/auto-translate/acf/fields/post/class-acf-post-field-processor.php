<?php

/**
 * ACF Post Field Processor
 * Facade class that delegates to specialized processors
 * 
 * This class acts as a facade, delegating to:
 * - PLGT_ACF_Post_Translation_Handler - Main translation logic
 * - PLGT_ACF_Post_Empty_Field_Handler - Empty field sync logic
 * - PLGT_ACF_Post_Media_Processor - Media field processing
 * - PLGT_ACF_Post_Structure_Copier - Structured field copying
 * - PLGT_ACF_Post_Relationship_Processor - Relationship/taxonomy linking
 */

if (!defined('ABSPATH')) {
    exit;
}

class PLGT_ACF_Post_Field_Processor
{
    private $hook_manager;
    private $media_copier;
    private $repeater_updater;
    private $value_converter;
    private $media_processor;
    private $structure_copier;
    private $relationship_processor;

    public function __construct(
        ?PLGT_ACF_Post_Hook_Manager $hook_manager = null,
        ?PLGT_ACF_Post_Media_Copier $media_copier = null,
        $repeater_updater = null,
        ?PLGT_ACF_Post_Value_Converter $value_converter = null
    ) {
        $this->hook_manager = $hook_manager ?: new PLGT_ACF_Post_Hook_Manager();
        $this->media_copier = $media_copier ?: new PLGT_ACF_Post_Media_Copier();
        $this->repeater_updater = $repeater_updater ?: new \PLGT\AutoTranslate\ACF\Fields\Post\Post_Repeater_Updater();
        $this->value_converter = $value_converter ?: new PLGT_ACF_Post_Value_Converter();
        
        // Initialize specialized processors
        $this->media_processor = new PLGT_ACF_Post_Media_Processor($this->media_copier);
        $this->structure_copier = new PLGT_ACF_Post_Structure_Copier();
        $this->relationship_processor = new PLGT_ACF_Post_Relationship_Processor();
    }

    /**
     * Process all fields (full translation)
     */
    public function process_all_fields($post_id, $original_id, $original_lang, $new_lang)
    {
        return PLGT_ACF_Post_Translation_Handler::translate_acf_fields_for_post($post_id, $original_id, $original_lang, $new_lang);
    }

    /**
     * Process only empty fields (sync mode)
     */
    public function process_only_empty_fields($post_id, $original_id, $original_lang, $new_lang)
    {
        return PLGT_ACF_Post_Empty_Field_Handler::translate_only_empty($post_id, $original_id, $original_lang, $new_lang);
    }

    /**
     * Handle media fields (image/file/gallery/link) copy before legacy translation.
     */
    private function process_media_fields($post_id, $original_id, $original_lang, $new_lang, string $mode = 'full')
    {
        $this->media_processor->process_media_fields($post_id, $original_id, $original_lang, $new_lang, $mode);
    }

    /**
     * Copy non-media fields in group/repeater/flexible/clone when pll_state is copy/copy_once/sync/''.
     */
    private function process_non_media_copy_structures($post_id, $original_id, string $mode = 'full')
    {
        $this->structure_copier->process_non_media_copy_structures($post_id, $original_id, $mode);
    }

    /**
     * Link relationship/taxonomy fields (top-level and nested).
     */
    private function process_relationship_tax_fields($post_id, $original_id, string $target_lang, string $mode = 'full')
    {
        $this->relationship_processor->process_relationship_tax_fields($post_id, $original_id, $target_lang, $mode);
    }
}
