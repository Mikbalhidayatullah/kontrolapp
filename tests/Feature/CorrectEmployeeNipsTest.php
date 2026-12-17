<?php

namespace Tests\Feature;

use App\Models\PerjadinEmployee;
use App\Models\PerjadinEntry;
use App\Models\User;
use App\Services\PerjadinNipCorrection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorrectEmployeeNipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_unique_exact_names_are_planned_and_bank_details_are_preserved(): void
    {
        $employee = PerjadinEmployee::create(['name' => 'JURIA BUCHARI', 'nip' => '198211102009031004', 'bank_account_name' => 'JURIA BUCHARI', 'bank_account_number' => '0012345678', 'bank_name' => 'BPD Maluku', 'bank_version' => 1]);
        $service = app(PerjadinNipCorrection::class);
        $plan = $service->plan([['name' => 'JURIA BUCHARI, S.Pd', 'nip' => '198001212007012015']]);
        $this->assertCount(1, $plan['updates']);
        $this->assertSame('198211102009031004', $employee->fresh()->nip);
        $service->apply($plan['updates']);
        $employee->refresh();
        $this->assertSame('198001212007012015', $employee->nip);
        $this->assertSame('0012345678', $employee->bank_account_number);
        $this->assertSame('JURIA BUCHARI', $employee->bank_account_name);
        $this->assertSame('BPD Maluku', $employee->bank_name);
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 1);
        $this->assertEmpty($service->plan([['name' => 'JURIA BUCHARI, S.Pd', 'nip' => $employee->nip]])['updates']);
    }

    public function test_ambiguous_names_conflicting_nips_and_spelling_differences_are_not_updated(): void
    {
        PerjadinEmployee::create(['name' => 'ANA', 'nip' => '198001012010012001']);
        PerjadinEmployee::create(['name' => 'ANA', 'nip' => '198001012010012002']);
        PerjadinEmployee::create(['name' => 'YULIA', 'nip' => '198001012010012003']);
        $plan = app(PerjadinNipCorrection::class)->plan([
            ['name' => 'ANA', 'nip' => '198001012010012004'],
            ['name' => 'YULIA', 'nip' => '198001012010012001'],
            ['name' => 'JULIA', 'nip' => '198001012010012005'],
        ]);
        $this->assertEmpty($plan['updates']);
        $this->assertCount(3, $plan['skipped']);
    }

    public function test_linked_identity_follows_correction_but_unlinked_entries_do_not(): void
    {
        $employee = PerjadinEmployee::create(['name' => 'JURIA BUCHARI', 'nip' => '198211102009031004', 'bank_version' => 1]);
        $user = User::factory()->create();
        $data = [
            'category' => 'Perjadin Luar Daerah', 'skpd_name' => 'Dikbud', 'executor_name' => 'Juria',
            'position_name' => 'Staf', 'grade' => '3A', 'start_date' => '2026-08-01', 'end_date' => '2026-08-03',
            'assignment_number' => 'ST-TEST', 'assignment_date' => '2026-07-30', 'destination_city' => 'Jakarta',
            'grand_total' => 1234567, 'created_by' => $user->id, 'employee_nip' => $employee->nip,
        ];
        $linked = PerjadinEntry::unguarded(fn () => PerjadinEntry::create([...$data, 'employee_id' => $employee->id]));
        $unlinked = PerjadinEntry::unguarded(fn () => PerjadinEntry::create($data));
        $service = app(PerjadinNipCorrection::class);
        $service->apply($service->plan([['name' => 'JURIA BUCHARI', 'nip' => '198001212007012015']])['updates']);
        $this->assertSame('198001212007012015', $linked->fresh()->employee_nip);
        $this->assertSame('198211102009031004', $unlinked->fresh()->employee_nip);
        $this->assertSame(1234567, $linked->fresh()->grand_total);
        $this->assertSame('DRAKEL', PerjadinNipCorrection::nameKey('DRAKEL'));
    }

    public function test_duplicate_source_identity_does_not_change_database(): void
    {
        PerjadinEmployee::create(['name' => 'ANA', 'nip' => '198001012010012001']);
        $plan = app(PerjadinNipCorrection::class)->plan([
            ['name' => 'ANA', 'nip' => '198001012010012002'],
            ['name' => 'ANA', 'nip' => '198001012010012003'],
        ]);
        $this->assertEmpty($plan['updates']);
        $this->assertCount(1, $plan['skipped']);
    }

    public function test_confirmed_names_use_explicit_id_but_still_reject_duplicate_nips_and_stale_identity(): void
    {
        $a = PerjadinEmployee::create(['name' => 'NAMA WEBSITE', 'nip' => '198001012010012001', 'bank_version' => 1]);
        $b = PerjadinEmployee::create(['name' => 'PEGAWAI LAIN', 'nip' => '198001012010012002', 'bank_version' => 1]);
        $service = app(PerjadinNipCorrection::class);
        $row = ['id' => $a->id, 'name' => $a->name, 'old_nip' => $a->nip, 'nip' => '198001012010012003', 'confirmed' => true];
        $this->assertCount(1, $service->planConfirmed([$row])['updates']);
        $duplicate = [...$row, 'id' => $b->id, 'name' => $b->name, 'old_nip' => $b->nip];
        $this->assertEmpty($service->planConfirmed([$row, $duplicate])['updates']);
        $this->assertEmpty($service->planConfirmed([[...$row, 'confirmed' => false]])['updates']);
        $this->assertEmpty($service->planConfirmed([[...$row, 'old_nip' => '198001012010012009']])['updates']);
        $this->assertSame('198001012010012001', $a->fresh()->nip);
    }
}
