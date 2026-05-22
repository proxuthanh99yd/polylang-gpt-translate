<?php

/**
 * ACF Post Value Converter
 * Placeholder mirroring term value converter; currently returns input to preserve behavior.
 */
class PLGT_ACF_Post_Value_Converter
{
    public function convert_to_acf_format($value, array $field)
    {
        // Keep existing behavior (legacy handles formatting).
        return $value;
    }
}

