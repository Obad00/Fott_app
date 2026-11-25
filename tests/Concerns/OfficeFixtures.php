<?php

namespace Tests\Concerns;

use App\Models\Staff;

/** Comptes bureau de test. */
trait OfficeFixtures
{
    protected function coordinator(array $attrs = []): Staff
    {
        return Staff::factory()->create($attrs + ['name' => 'Moussa Ba'])->fresh();
    }

    protected function admin(array $attrs = []): Staff
    {
        return Staff::factory()->admin()->create($attrs + ['name' => 'Awa Ndiaye'])->fresh();
    }

    protected function asStaff(?Staff $staff = null): Staff
    {
        $staff ??= $this->coordinator();
        $this->actingAs($staff, 'staff');

        return $staff;
    }
}
