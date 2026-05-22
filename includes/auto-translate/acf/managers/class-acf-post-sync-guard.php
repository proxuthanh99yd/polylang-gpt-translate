<?php

/**
 * ACF Post Sync Guard
 * Placeholder to mirror term sync guard; currently no-op to preserve behavior.
 */
class PLGT_ACF_Post_Sync_Guard
{
    private $disabled = false;

    public function disable(): void
    {
        $this->disabled = true;
    }

    public function restore(): void
    {
        $this->disabled = false;
    }

    public function is_disabled(): bool
    {
        return $this->disabled;
    }
}

