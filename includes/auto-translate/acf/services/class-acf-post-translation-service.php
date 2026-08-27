<?php

// Classes are autoloaded via Composer

/**
 * ACF Post Translation Service
 * Orchestrates translation with pluggable components (currently delegates to legacy logic).
 */
class PLGT_ACF_Post_Translation_Service
{
    /** @var PLGT_ACF_Post_Field_Processor */
    private $field_processor;

    /** @var PLGT_ACF_Post_Blocker_Manager */
    private $blocker_manager;

    /** @var PLGT_ACF_Post_Sync_Guard */
    private $sync_guard;

    public function __construct(
        ?PLGT_ACF_Post_Field_Processor $field_processor = null,
        ?PLGT_ACF_Post_Blocker_Manager $blocker_manager = null,
        ?PLGT_ACF_Post_Sync_Guard $sync_guard = null
    ) {
        $this->field_processor = $field_processor ?: new PLGT_ACF_Post_Field_Processor();
        $this->blocker_manager = $blocker_manager ?: new PLGT_ACF_Post_Blocker_Manager();
        $this->sync_guard = $sync_guard ?: new PLGT_ACF_Post_Sync_Guard();
    }

    /**
     * Translate all fields (full mode).
     */
    public function translate_full($post_id, $original_id, $original_lang, $new_lang)
    {
        $token = $this->blocker_manager->start_translation($original_lang, $post_id);
        try {
            $this->sync_guard->disable();
            return $this->field_processor->process_all_fields($post_id, $original_id, $original_lang, $new_lang);
        } finally {
            $this->sync_guard->restore();
            $this->blocker_manager->end_translation($token);
        }
    }

    /**
     * Translate only empty fields (backward compatibility).
     */
    public function translate_only_empty($post_id, $original_id, $original_lang, $new_lang)
    {
        $token = $this->blocker_manager->start_translation($original_lang, $post_id);
        try {
            $this->sync_guard->disable();
            return $this->field_processor->process_only_empty_fields($post_id, $original_id, $original_lang, $new_lang);
        } finally {
            $this->sync_guard->restore();
            $this->blocker_manager->end_translation($token);
        }
    }
}

