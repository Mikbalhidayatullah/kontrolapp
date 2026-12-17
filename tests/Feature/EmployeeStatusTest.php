<?php

namespace Tests\Feature;

use App\Models\PerjadinEmployee;
use App\Models\User;
use App\Services\PerjadinEmployeeStatusImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_can_be_edited_searched_and_returned_to_perjadin_without_bank_data_leak(): void
    {
        $employee = PerjadinEmployee::create(['name' => 'Pegawai', 'nip' => '198001012010011001', 'bank_account_name' => 'PEMILIK', 'bank_account_number' => '0012345678', 'bank_name' => 'BPD MALUKU', 'bank_version' => 1]);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]))
            ->put(route('perjadin-employees.update', $employee), ['bank_version' => 1, 'bank_account_name' => 'PEMILIK', 'bank_account_number' => '0012345678', 'bank_name' => 'BPD MALUKU', 'employee_status' => 'PPPK'])->assertSessionHasNoErrors();
        $this->assertSame('PPPK', $employee->fresh()->employee_status);
        $this->get(route('perjadin-employees.index', ['keyword' => 'PPPK']))->assertOk()->assertSee('Pegawai')->assertSee('PPPK');
        $this->get(route('perjadin-employees.edit', $employee))->assertOk()->assertSee('name="employee_status"', false);
        $this->actingAs(User::factory()->create(['role' => 'verifikator', 'is_active' => true]))
            ->getJson(route('perjadin-employees.search', ['q' => 'Pegawai']))->assertOk()->assertJsonPath('0.employee_status', 'PPPK')->assertJsonMissingPath('0.bank_account_number');
    }

    public function test_june_has_priority_and_attendance_only_fills_names_missing_from_june(): void
    {
        $a = PerjadinEmployee::create(['name' => 'ANA', 'nip' => '198001012010011001', 'bank_account_name' => 'ANA', 'bank_account_number' => '00123456']);
        $b = PerjadinEmployee::create(['name' => 'BUDI', 'nip' => '198001012010011002']);
        $fallback = collect([$a,$b])->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'nip' => $e->nip, 'source' => ['sheet' => 'ABSEN P3K']])->all();
        $result = app(PerjadinEmployeeStatusImport::class)->match([
            ['name' => 'ANA', 'sheet' => 'PNS', 'row' => 2, 'account_is_safe' => true, 'bank_account_number' => '00123456'],
        ], $fallback);
        $this->assertCount(2, $result['records']);
        $byId = collect($result['records'])->keyBy('id');
        $this->assertSame('PNS', $byId[$a->id]['employee_status']);
        $this->assertSame('PPPK', $byId[$b->id]['employee_status']);
        $this->assertNull($a->fresh()->employee_status);
    }

    public function test_ambiguous_june_names_do_not_fall_back_silently_to_attendance(): void
    {
        $employee = PerjadinEmployee::create(['name' => 'ANA', 'nip' => '198001012010011001']);
        $result = app(PerjadinEmployeeStatusImport::class)->match([
            ['name' => 'ANA', 'sheet' => 'PNS', 'row' => 2], ['name' => 'ANA', 'sheet' => 'PPPK', 'row' => 3],
        ], [['id' => $employee->id, 'name' => 'ANA', 'nip' => $employee->nip, 'source' => ['sheet' => 'BARU']]]);
        $this->assertEmpty($result['records']);
        $this->assertCount(1, $result['skipped']);
    }
}
