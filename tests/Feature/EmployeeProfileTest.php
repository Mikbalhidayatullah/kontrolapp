<?php

namespace Tests\Feature;

use App\Models\PerjadinEmployee;
use App\Models\User;
use App\Services\PerjadinEmployeeProfileImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_is_editable_and_searchable_without_changing_bank_details(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = PerjadinEmployee::create(['name' => 'Pegawai', 'nip' => '198001012010011001', 'bank_account_name' => 'PEMILIK', 'bank_account_number' => '0012345678', 'bank_name' => 'BPD MALUKU', 'bank_version' => 1]);
        $this->actingAs($user)->put(route('perjadin-employees.update', $employee), [
            'bank_version' => 1, 'bank_account_name' => 'PEMILIK', 'bank_account_number' => '0012345678', 'bank_name' => 'BPD MALUKU',
            'division_name' => 'BIDANG PEMBINAAN SMA', 'position_name' => 'Analis Kebijakan Ahli Muda',
        ])->assertSessionHasNoErrors();
        $this->assertSame('BIDANG PEMBINAAN SMA', $employee->fresh()->division_name);
        $this->assertSame('Analis Kebijakan Ahli Muda', $employee->fresh()->position_name);
        $this->assertSame('0012345678', $employee->fresh()->bank_account_number);
        $this->get(route('perjadin-employees.index', ['keyword' => 'Analis Kebijakan']))->assertOk()->assertSee('BIDANG PEMBINAAN SMA');
        $this->get(route('perjadin-employees.edit', $employee))->assertOk()->assertSee('name="division_name"', false)->assertSee('name="position_name"', false);
    }

    public function test_import_requires_verified_id_and_nip_and_never_erases_missing_source_fields(): void
    {
        $employee = PerjadinEmployee::create(['name' => 'Pegawai', 'nip' => '198001012010011001', 'division_name' => 'Bidang Lama', 'bank_version' => 1]);
        $row = ['id' => $employee->id, 'name' => $employee->name, 'nip' => $employee->nip, 'division_name' => null, 'position_name' => 'Staf'];
        $service = app(PerjadinEmployeeProfileImport::class);
        $plan = $service->plan([$row]);
        $this->assertCount(1, $plan['updates']);
        $service->apply($plan['updates']);
        $this->assertSame('Bidang Lama', $employee->fresh()->division_name);
        $this->assertSame('Staf', $employee->fresh()->position_name);
        $this->assertEmpty($service->plan([$row])['updates']);
        $this->assertEmpty($service->plan([[...$row, 'nip' => '198001012010011002']])['updates']);
    }

    public function test_directory_follows_division_and_attendance_order_not_alphabet(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $rows = [
            ['name' => 'AAA GTK', 'division_name' => 'BIDANG PEMBINAAN GTK', 'attendance_order' => 361],
            ['name' => 'ZZZ Sekretariat', 'division_name' => 'SEKRETARIAT', 'attendance_order' => 17],
            ['name' => 'AAA Sekretariat', 'division_name' => 'SEKRETARIAT', 'attendance_order' => 20],
            ['name' => 'BBB SMA', 'division_name' => 'BIDANG PEMBINAAN SMA', 'attendance_order' => 135],
            ['name' => 'AAA Tanpa Bidang', 'division_name' => null, 'attendance_order' => null],
        ];
        $employees = collect($rows)->map(fn ($row, $i) => PerjadinEmployee::create([...$row, 'nip' => '19800101201001100'.($i + 1)]));
        $expected = [$employees[1]->id, $employees[2]->id, $employees[3]->id, $employees[0]->id, $employees[4]->id];
        $this->actingAs($user)->get(route('perjadin-employees.index'))->assertOk()
            ->assertViewHas('employees', fn ($page) => $page->pluck('id')->all() === $expected);
        $this->get(route('perjadin-employees.index', ['keyword' => 'Sekretariat']))->assertOk()
            ->assertViewHas('employees', fn ($page) => $page->pluck('id')->all() === array_slice($expected, 0, 2));
    }

    public function test_import_display_name_changes_only_employee_name_not_bank_holder_or_nip(): void
    {
        $employee = PerjadinEmployee::create(['name' => 'ANA', 'nip' => '198001012010011001', 'bank_account_name' => 'ANA', 'bank_account_number' => '0012345678', 'bank_name' => 'BPD MALUKU', 'employee_status' => 'PNS', 'bank_version' => 1]);
        $service = app(PerjadinEmployeeProfileImport::class);
        $row = ['id' => $employee->id, 'name' => 'ANA', 'nip' => $employee->nip, 'display_name' => 'Ana, S.Pd.'];
        $plan = $service->plan([$row]);
        $this->assertCount(1, $plan['updates']);
        $service->apply($plan['updates']);
        $employee->refresh();
        $this->assertSame('Ana, S.Pd.', $employee->name);
        $this->assertSame('ANA', $employee->bank_account_name);
        $this->assertSame('0012345678', $employee->bank_account_number);
        $this->assertSame('198001012010011001', $employee->nip);
        $this->assertSame('PNS', $employee->employee_status);
        $this->assertEmpty($service->plan([[...$row, 'name' => $employee->name]])['updates']);
    }
}
