<?php

/**
 * ACF Post Sub Field Context
 * Context object for sub field operations (extends Field_Translation_Context)
 * 
 * Follows CHECKLIST: 4️⃣ INPUT / OUTPUT - Max 3 params, use DTO/Context
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post\Helpers;

if (!defined('ABSPATH')) {
    exit;
}

class Sub_Field_Context extends Field_Translation_Context
{
    /**
     * @var array Sub field configuration
     */
    public $sub_field;

    /**
     * @var string Sub field key (meta key)
     */
    public $sub_field_key;

    /**
     * @var mixed Sub field value
     */
    public $sub_value;

    /**
     * @var array|false Sub field object (ACF field object)
     */
    public $sub_field_object;

    /**
     * @var string Sub field label (for logging)
     */
    public $sub_field_label;

    /**
     * @var string Sub field Polylang translation state
     */
    public $sub_pll_state;

    /**
     * Constructor
     *
     * @param Field_Translation_Context|array $base_context Base context or array data
     * @param array $sub_field
     * @param string $sub_field_key
     * @param mixed $sub_value
     * @param array|false $sub_field_object
     * @param string $sub_field_label
     * @param string $sub_pll_state
     */
    public function __construct(
        $base_context,
        $sub_field,
        $sub_field_key,
        $sub_value,
        $sub_field_object = false,
        $sub_field_label = '',
        $sub_pll_state = ''
    ) {
        // Initialize base context
        if ($base_context instanceof Field_Translation_Context) {
            parent::__construct(
                $base_context->post_id,
                $base_context->original_id,
                $base_context->original_lang,
                $base_context->new_lang,
                $base_context->is_seamless,
                $base_context->pll_state
            );
        } elseif (is_array($base_context)) {
            parent::__construct(
                $base_context['post_id'] ?? 0,
                $base_context['original_id'] ?? 0,
                $base_context['original_lang'] ?? '',
                $base_context['new_lang'] ?? '',
                $base_context['is_seamless'] ?? false,
                $base_context['pll_state'] ?? ''
            );
        } else {
            parent::__construct(0, 0, '', '', false, '');
        }

        // Initialize sub field properties
        $this->sub_field = $sub_field;
        $this->sub_field_key = $sub_field_key;
        $this->sub_value = $sub_value;
        $this->sub_field_object = $sub_field_object;
        $this->sub_field_label = $sub_field_label ?: ($sub_field['label'] ?? $sub_field['name'] ?? '');
        $this->sub_pll_state = $sub_pll_state ?: ($sub_field['translations'] ?? '');
    }

    /**
     * Create from array (for easier migration)
     *
     * @param array $data
     * @return self
     */
    public static function from_array(array $data)
    {
        $base_context = Field_Translation_Context::from_array($data);
        
        return new self(
            $base_context,
            $data['sub_field'] ?? [],
            $data['sub_field_key'] ?? '',
            $data['sub_value'] ?? null,
            $data['sub_field_object'] ?? false,
            $data['sub_field_label'] ?? '',
            $data['sub_pll_state'] ?? ''
        );
    }

    /**
     * Convert to array (for logging/debugging)
     *
     * @return array
     */
    public function to_array()
    {
        return array_merge(parent::to_array(), [
            'sub_field_key' => $this->sub_field_key,
            'sub_field_label' => $this->sub_field_label,
            'sub_field_type' => $this->sub_field['type'] ?? '',
            'sub_pll_state' => $this->sub_pll_state,
        ]);
    }
}
