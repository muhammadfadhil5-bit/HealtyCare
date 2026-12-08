<?php

namespace Tests\Feature;

use Tests\LocalTestCase;

class ModuleTabsParamsTest extends LocalTestCase
{
    /** Modul yang halaman depannya entity.index (Fee Dokter) harus meneruskan parameter entity. */
    public function test_doctor_fees_page_renders(): void
    {
        $this->asRole('cashier')->get('/e/doctor_fees')->assertOk()->assertSee('Fee Dokter');
    }
}
