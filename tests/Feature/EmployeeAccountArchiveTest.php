<?php

namespace Tests\Feature;

use App\Models\PerjadinEmployee;
use App\Models\PerjadinEntry;
use App\Models\User;
use App\Services\PerjadinEmployeeService;
use Database\Seeders\FlightTicketSbuSeeder;
use Database\Seeders\TravelDestinationRegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EmployeeAccountArchiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_bendahara_can_archive_and_restore_without_losing_history(): void
    {
        $employee = $this->employee();
        foreach (['admin', 'bendahara'] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $version = $employee->fresh()->bank_version;
            $this->actingAs($user)->get(route('perjadin-employees.index'))->assertOk()->assertSee('Hapus');
            $this->delete(route('perjadin-employees.destroy', $employee), ['bank_version' => $version])->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSoftDeleted('perjadin_employees', ['id' => $employee->id]);
            $this->assertDatabaseHas('perjadin_employee_bank_changes', ['employee_id' => $employee->id, 'actor_id' => $user->id]);
            $this->get(route('perjadin-employees.index'))->assertOk()->assertViewHas('employees', fn ($rows) => $rows->total() === 0);
            $this->get(route('perjadin-employees.index', ['status' => 'archived']))->assertOk()->assertSee('Pulihkan')->assertSee($employee->name);
            $this->getJson(route('perjadin-employees.search', ['q' => 'Contoh']))->assertExactJson([]);
            $this->post(route('perjadin-employees.restore', $employee->id), ['bank_version' => $version + 1])->assertSessionHasNoErrors()->assertRedirect();
            $employee = PerjadinEmployee::findOrFail($employee->id);
            $this->assertSame('0012345678', $employee->bank_account_number);
            $this->assertSame($version + 2, $employee->bank_version);
        }
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 4);
    }

    public function test_guest_verifikator_and_operator_cannot_delete_or_restore(): void
    {
        $employee = $this->employee();
        $this->delete(route('perjadin-employees.destroy', $employee), ['bank_version' => 0])->assertRedirect(route('login'));
        foreach (['verifikator', 'operator'] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $this->actingAs($user)->delete(route('perjadin-employees.destroy', $employee), ['bank_version' => 0])->assertForbidden();
            $this->post(route('perjadin-employees.restore', $employee->id), ['bank_version' => 0])->assertForbidden();
        }
        $this->assertNotNull(PerjadinEmployee::find($employee->id));
    }

    public function test_used_account_cannot_be_deleted_by_id_or_nip_and_stale_delete_is_rejected(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = $this->employee();
        $entry = PerjadinEntry::unguarded(fn () => PerjadinEntry::create(['category' => 'Perjadin Luar Daerah', 'skpd_name' => 'Instansi Contoh', 'executor_name' => 'Pegawai Contoh', 'position_name' => 'Staf', 'grade' => '3A', 'start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'assignment_number' => 'ST-CONTOH', 'assignment_date' => '2026-12-01', 'destination_city' => 'Jakarta', 'grand_total' => 100000, 'created_by' => $user->id, 'employee_id' => $employee->id]));
        $this->actingAs($user)->delete(route('perjadin-employees.destroy', $employee), ['bank_version' => 0])->assertSessionHasErrors('employee');
        $entry->update(['employee_id' => null, 'employee_nip' => $employee->nip]);
        $this->delete(route('perjadin-employees.destroy', $employee), ['bank_version' => 0])->assertSessionHasErrors('employee');
        $entry->update(['employee_nip' => null]);
        $employee->update(['bank_version' => 1]);
        $this->delete(route('perjadin-employees.destroy', $employee), ['bank_version' => 0])->assertSessionHasErrors('bank_version');
        $this->assertNotNull(PerjadinEmployee::find($employee->id));
        $this->assertSame(100000, $entry->fresh()->grand_total);
    }

    public function test_archived_identity_cannot_be_recreated_or_silently_linked(): void
    {
        $employee = $this->employee();
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($user)->delete(route('perjadin-employees.destroy', $employee), ['bank_version' => 0])->assertSessionHasNoErrors();
        $this->post(route('perjadin-employees.store'), ['name' => $employee->name, 'nip' => $employee->nip, 'bank_account_name' => $employee->name, 'bank_account_number' => '0012345678', 'bank_name' => 'BPD MALUKU'])->assertSessionHasErrors('nip');
        $this->get(route('perjadin-employees.edit', $employee->id))->assertNotFound();
        $this->assertNull(app(PerjadinEmployeeService::class)->suggest($employee->name, $employee->nip));
        try {
            app(PerjadinEmployeeService::class)->resolveIdentity(['employee_nip' => $employee->nip, 'executor_name' => $employee->name]);
            $this->fail('Archived identity must require restore.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('employee_nip', $e->errors());
        }
        try {
            $paymentEntry = new PerjadinEntry;
            $paymentEntry->id = 99;
            app(PerjadinEmployeeService::class)->saveBank($paymentEntry, ['nip' => $employee->nip], $user);
            $this->fail('Archived account must not be exported.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('recipients.99.nip', $e->errors());
        }
    }

    public function test_stale_restore_and_invalid_state_or_version_are_rejected(): void
    {
        $employee = $this->employee();
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($user)->delete(route('perjadin-employees.destroy', $employee), [])->assertSessionHasErrors('bank_version');
        $this->post(route('perjadin-employees.restore', $employee), ['bank_version' => 0])->assertSessionHasErrors('employee');
        $this->delete(route('perjadin-employees.destroy', $employee), ['bank_version' => 0])->assertSessionHasNoErrors();
        $this->post(route('perjadin-employees.restore', $employee->id), ['bank_version' => 0])->assertSessionHasErrors('bank_version');
        $this->assertSoftDeleted('perjadin_employees', ['id' => $employee->id]);
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 1);
    }

    public function test_create_perjadin_rechecks_identity_after_it_is_archived(): void
    {
        $this->assertPerjadinSaveRejectsArchivedIdentity(false);
    }

    public function test_update_perjadin_rechecks_identity_after_it_is_archived(): void
    {
        $this->assertPerjadinSaveRejectsArchivedIdentity(true);
    }

    private function assertPerjadinSaveRejectsArchivedIdentity(bool $updating): void
    {
        $this->seed([FlightTicketSbuSeeder::class, TravelDestinationRegionSeeder::class]);
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = $this->employee();
        $entry = null;
        if ($updating) {
            $entry = PerjadinEntry::unguarded(fn () => PerjadinEntry::create(['category' => 'Perjadin Luar Daerah', 'skpd_name' => 'Instansi Contoh', 'executor_name' => 'Nama Lama', 'position_name' => 'Staf', 'grade' => '3A', 'start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'assignment_number' => 'ST-CONTOH', 'assignment_date' => '2026-12-01', 'destination_city' => 'Jakarta', 'grand_total' => 100000, 'created_by' => $user->id]));
        }
        $realService = new PerjadinEmployeeService;
        $this->partialMock(PerjadinEmployeeService::class, function ($mock) use ($realService, $employee, $user): void {
            $mock->shouldReceive('resolveIdentity')->once()->andReturnUsing(function ($data) use ($realService, $employee, $user): array {
                $identity = $realService->resolveIdentity($data);
                $realService->archive($employee, $employee->fresh()->bank_version, $user);

                return $identity;
            });
        });
        $payload = ['category' => 'Perjadin Luar Daerah', 'funding_category_mode' => 'new', 'new_funding_category' => 'GU 1', 'skpd_name' => 'Instansi Contoh', 'executor_name' => $employee->name, 'employee_id' => $employee->id, 'employee_nip' => $employee->nip, 'employee_status' => 'PNS', 'position_name' => 'Staf', 'echelon_level' => 'Non Eselon', 'grade_number' => '3', 'grade_letter' => 'A', 'start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'assignment_number' => 'ST-CONTOH', 'assignment_date' => '2026-12-01', 'assignment_purpose' => 'Kegiatan contoh', 'destination_city' => 'Jakarta', 'signature_location' => 'Sofifi'];
        $this->actingAs($user);
        $response = $updating ? $this->put(route('perjadin.update', $entry), $payload) : $this->post(route('add-perjadin.store'), $payload);
        $response->assertSessionHasErrors('employee_nip');
        $this->assertDatabaseCount('perjadin_entries', $updating ? 1 : 0);
        if ($entry) {
            $this->assertNull($entry->fresh()->employee_id);
            $this->assertSame('Nama Lama', $entry->fresh()->executor_name);
            $this->assertSame(100000, $entry->fresh()->grand_total);
        }
    }

    private function employee(): PerjadinEmployee
    {
        return PerjadinEmployee::create(['nip' => '199001012020011001', 'name' => 'Pegawai Contoh', 'bank_account_name' => 'PEGAWAI CONTOH', 'bank_account_number' => '0012345678', 'bank_name' => 'BPD MALUKU']);
    }
}
