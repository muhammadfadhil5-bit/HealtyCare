<?php

namespace App\Models;

class LabTest extends Entity
{
    protected $table = 'e_lab_tests';

    protected $casts = ['is_active' => 'boolean', 'numeric' => 'boolean', 'components' => 'array'];

    /** Pemeriksaan panel: punya beberapa parameter dengan nilai rujukan sendiri. */
    public function isPanel(): bool
    {
        return ! empty($this->components);
    }
}
