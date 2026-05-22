<?php

/**
 * ACF Post Field Translation Context
 * Context object for field translation operations (reduces parameter count)
 * 
 * Follows CHECKLIST: 4️⃣ INPUT / OUTPUT - Max 3 params, use DTO/Context
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post\Helpers;

if (!defined('ABSPATH')) {
    exit;
}

class Field_Translation_Context
{
    /**
     * @var int Post ID for translation target
     */
    public $post_id;

    /**
     * @var int Original post ID
     */
    public $original_id;

    /**
     * @var string Original language code
     */
    public $original_lang;

    /**
     * @var string New language code
     */
    public $new_lang;

    /**
     * @var bool Whether parent clone field is seamless
     */
    public $is_seamless;

    /**
     * @var string Polylang translation state (translate, copy_once, sync, etc.)
     */
    public $pll_state;

    /**
     * Constructor
     *
     * @param int $post_id
     * @param int $original_id
     * @param string $original_lang
     * @param string $new_lang
     * @param bool $is_seamless
     * @param string $pll_state
     */
    public function __construct(
        $post_id,
        $original_id,
        $original_lang,
        $new_lang,
        $is_seamless = false,
        $pll_state = ''
    ) {
        $this->post_id = $post_id;
        $this->original_id = $original_id;
        $this->original_lang = $original_lang;
        $this->new_lang = $new_lang;
        $this->is_seamless = $is_seamless;
        $this->pll_state = $pll_state;
    }

    /**
     * Create from array (for easier migration)
     *
     * @param array $data
     * @return self
     */
    public static function from_array(array $data)
    {
        return new self(
            $data['post_id'] ?? 0,
            $data['original_id'] ?? 0,
            $data['original_lang'] ?? '',
            $data['new_lang'] ?? '',
            $data['is_seamless'] ?? false,
            $data['pll_state'] ?? ''
        );
    }

    /**
     * Convert to array (for logging/debugging)
     *
     * @return array
     */
    public function to_array()
    {
        return [
            'post_id' => $this->post_id,
            'original_id' => $this->original_id,
            'original_lang' => $this->original_lang,
            'new_lang' => $this->new_lang,
            'is_seamless' => $this->is_seamless,
            'pll_state' => $this->pll_state,
        ];
    }
}
