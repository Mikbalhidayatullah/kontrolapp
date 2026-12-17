<?php

namespace Tests\Feature;

use App\Models\PerjadinEmployee;
use App\Services\HostingEmployeeRemap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class HostingEmployeeRemapTest extends TestCase
{
    use RefreshDatabase;

    private function employee(string $name, string $nip): PerjadinEmployee
    {
        return PerjadinEmployee::create(['name' => $name, 'nip' => $nip, 'bank_account_name' => $name, 'bank_account_number' => '0012345678', 'bank_name' => 'BPD MALUKU', 'bank_version' => 4]);
    }

    private function record(PerjadinEmployee $employee, array $changes): array
    {
        return ['match_nip' => $employee->nip, 'before' => HostingEmployeeRemap::snapshot($employee), 'bank_fingerprint' => HostingEmployeeRemap::bankFingerprint($employee), 'bank_version' => $employee->bank_version, 'changes' => $changes];
    }

    private function package(array $records): array
    {
        return ['schema_version' => 2, 'record_count' => count($records), 'records' => $records];
    }

    public function test_uses_hosting_identity_not_local_id_preserves_bank_and_is_idempotent(): void
    {
        $employee = $this->employee('ANA', '198001012010011001');
        $package = $this->package([$this->record($employee, ['nip' => '198001012010011002', 'name' => 'Ana, S.Pd.', 'division_name' => 'SEKRETARIAT', 'position_name' => 'Staf', 'employee_status' => 'PNS', 'attendance_order' => 17])]);
        $service = app(HostingEmployeeRemap::class);
        $this->assertCount(1, $service->plan($package)['updates']);
        $this->assertSame('ANA', $employee->fresh()->name);
        $backup = null;
        $result = $service->apply($package, function ($data) use (&$backup) { $backup = $data; });
        $this->assertSame(1, $result['updated']);
        $this->assertNotNull($backup);
        $employee->refresh();
        $this->assertSame('Ana, S.Pd.', $employee->name);
        $this->assertSame('ANA', $employee->bank_account_name);
        $this->assertSame('0012345678', $employee->bank_account_number);
        $this->assertSame('BPD MALUKU', $employee->bank_name);
        $this->assertSame('198001012010011002', $employee->nip);
        $this->assertSame(0, $service->apply($package)['updated']);
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 1);
    }

    public function test_stale_bank_or_profile_aborts_every_update(): void
    {
        $a = $this->employee('ANA', '198001012010011001');
        $b = $this->employee('BUDI', '198001012010011002');
        $package = $this->package([$this->record($a, ['name' => 'Ana, SE']), $this->record($b, ['name' => 'Budi, ST'])]);
        $b->update(['bank_account_number' => '9999999999']);
        try { app(HostingEmployeeRemap::class)->apply($package); $this->fail('Harus menolak snapshot yang berubah'); } catch (RuntimeException) {}
        $this->assertSame('ANA', $a->fresh()->name);
        $this->assertSame('9999999999', $b->fresh()->bank_account_number);
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 0);
    }

    public function test_bank_columns_are_rejected_even_if_included_in_input(): void
    {
        $employee = $this->employee('ANA', '198001012010011001');
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(HostingEmployeeRemap::class)->plan($this->package([$this->record($employee, ['bank_account_name' => 'DIGANTI'])]));
    }

    public function test_target_nip_owned_by_other_record_cannot_be_overwritten(): void
    {
        $a = $this->employee('ANA', '198001012010011001');
        $b = $this->employee('BUDI', '198001012010011002');
        $plan = app(HostingEmployeeRemap::class)->plan($this->package([$this->record($a, ['nip' => $b->nip])]));
        $this->assertCount(1, $plan['conflicts']);
        $this->assertEmpty($plan['updates']);
    }
}
