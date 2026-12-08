<?php

namespace Tests\Feature;

use App\Models\PerjadinEmployee;
use App\Models\PerjadinEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeAccountDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_is_searchable_and_paginated(): void
    {
        $user = $this->user();
        $employee = $this->employee();
        for ($i = 0; $i < 28; $i++) {
            $this->employee(['nip' => '19900101202002'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'name' => 'Pegawai Lain '.$i, 'bank_account_name' => 'Lain '.$i, 'bank_account_number' => '99000'.$i, 'bank_name' => 'BANK LAIN']);
        }
        $this->actingAs($user)->get(route('perjadin-employees.index'))->assertOk()
            ->assertViewHas('employees', fn ($rows) => $rows->total() === 29 && $rows->count() === 25)
            ->assertSee('Daftar Rekening Pegawai')->assertSee(route('perjadin-employees.edit', $employee), false)
            ->assertHeader('Cache-Control', 'no-store, private');
        foreach (['Pegawai Contoh', $employee->nip, 'PEMILIK CONTOH', '0012345678', 'BANK CONTOH'] as $keyword) {
            $this->get(route('perjadin-employees.index', ['keyword' => $keyword]))->assertOk()
                ->assertViewHas('employees', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $employee->id);
        }
        $this->get(route('perjadin-employees.index', ['keyword' => 'tidak ditemukan']))->assertOk()->assertSee('Tidak ada rekening pegawai');
    }

    public function test_admin_and_bendahara_can_edit_but_other_roles_and_guests_cannot(): void
    {
        $employee = $this->employee();
        $this->get(route('perjadin-employees.index'))->assertRedirect(route('login'));
        foreach (['admin', 'bendahara'] as $role) {
            $this->actingAs($this->user($role))->get(route('perjadin-employees.edit', $employee))->assertOk()->assertSee('Edit Rekening Pegawai')->assertSee('value="BPD MALUKU"', false);
        }
        foreach (['verifikator', 'operator'] as $role) {
            $this->actingAs($this->user($role))->get(route('perjadin-employees.index'))->assertForbidden();
            $this->get(route('perjadin-employees.edit', $employee))->assertForbidden();
            $this->put(route('perjadin-employees.update', $employee), $this->payload())->assertForbidden();
        }
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 0);
    }

    public function test_edit_preserves_identity_leading_zeros_and_records_actor_and_old_values(): void
    {
        $user = $this->user('bendahara');
        $employee = $this->employee();
        $this->actingAs($user)->put(route('perjadin-employees.update', $employee), $this->payload() + ['source' => 'JANGAN DIUBAH'])
            ->assertSessionHasNoErrors()->assertRedirect(route('perjadin-employees.edit', $employee));
        $fresh = $employee->fresh();
        $this->assertSame('Pegawai Contoh, SE', $fresh->name);
        $this->assertSame('199001012020011001', $fresh->nip);
        $this->assertSame('0009876543', $fresh->bank_account_number);
        $this->assertSame(1, $fresh->bank_version);
        $this->assertNotNull($fresh->bank_confirmed_at);
        $audit = DB::table('perjadin_employee_bank_changes')->first();
        $this->assertSame($user->id, $audit->actor_id);
        $this->assertSame('0012345678', json_decode($audit->before, true)['bank_account_number']);
        $this->assertSame('0009876543', json_decode($audit->after, true)['bank_account_number']);
        $this->getJson(route('perjadin-employees.search', ['q' => $fresh->nip]))->assertOk()->assertJsonPath('0.bank_account_number', '0009876543');
        $this->get(route('perjadin-employees.edit', $fresh))->assertOk()->assertSee($user->name);
    }

    public function test_stale_edit_cannot_overwrite_a_newer_bank_account(): void
    {
        $employee = $this->employee();
        $user = $this->user();
        $this->actingAs($user)->put(route('perjadin-employees.update', $employee), $this->payload())->assertSessionHasNoErrors();
        $this->put(route('perjadin-employees.update', $employee), array_replace($this->payload(), ['bank_account_number' => '0000000001']))
            ->assertSessionHasErrors('bank_version');
        $this->assertSame('0009876543', $employee->fresh()->bank_account_number);
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 1);
    }

    public function test_invalid_values_do_not_save_and_retry_form_is_safe(): void
    {
        $employee = $this->employee();
        $this->actingAs($this->user())->from(route('perjadin-employees.edit', $employee))
            ->put(route('perjadin-employees.update', $employee), ['bank_version' => 0, 'bank_account_name' => ['invalid'], 'bank_account_number' => '123ABC', 'bank_name' => ''])
            ->assertSessionHasErrors(['bank_account_name', 'bank_account_number', 'bank_name']);
        $this->get(route('perjadin-employees.edit', $employee))->assertOk();
        $this->assertSame('0012345678', $employee->fresh()->bank_account_number);
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 0);
    }

    public function test_institution_can_be_added_and_corrected_without_changing_bank_details(): void
    {
        $employee = $this->employee(['institution' => null, 'bank_confirmed_at' => now()]);
        $this->actingAs($this->user())->get(route('perjadin-employees.edit', $employee))->assertOk()->assertSee('name="institution"', false);
        $data = $employee->fresh()->only(['bank_version', 'bank_account_name', 'bank_account_number', 'bank_name']);
        $this->put(route('perjadin-employees.update', $employee), $data + ['institution' => 'Instansi Baru'])->assertSessionHasNoErrors();
        $this->assertSame('Instansi Baru', $employee->fresh()->institution);
        $this->assertSame(1, $employee->fresh()->bank_version);
        $data['bank_version'] = 1;
        $this->put(route('perjadin-employees.update', $employee), $data + ['institution' => 'Instansi Diperbaiki'])->assertSessionHasNoErrors();
        $this->assertSame('Instansi Diperbaiki', $employee->fresh()->institution);
        $this->assertSame('0012345678', $employee->fresh()->bank_account_number);
        $audit = DB::table('perjadin_employee_bank_changes')->orderByDesc('id')->first();
        $this->assertSame('Instansi Baru', json_decode($audit->before, true)['institution']);
        $this->assertSame('Instansi Diperbaiki', json_decode($audit->after, true)['institution']);
        $this->get(route('perjadin-employees.index', ['keyword' => 'Instansi Diperbaiki']))->assertOk()->assertSee('Instansi Diperbaiki');
    }

    public function test_invalid_institution_does_not_save_or_break_retry_form(): void
    {
        $employee = $this->employee();
        $this->actingAs($this->user())->from(route('perjadin-employees.edit', $employee))
            ->put(route('perjadin-employees.update', $employee), $this->payload() + ['institution' => ['invalid']])->assertSessionHasErrors('institution');
        $this->get(route('perjadin-employees.edit', $employee))->assertOk();
        $this->assertSame('Instansi Contoh', $employee->fresh()->institution);
        $this->assertSame('0012345678', $employee->fresh()->bank_account_number);
    }

    public function test_manual_account_creation_preserves_zeros_and_audits_without_linking_perjadin(): void
    {
        $user = $this->user('bendahara');
        $this->actingAs($user)->get(route('perjadin-employees.index'))->assertOk()->assertSee('Tambahkan Rekening');
        $this->get(route('perjadin-employees.create'))->assertOk()->assertSee('value="BPD MALUKU"', false);
        $this->post(route('perjadin-employees.store'), $this->newAccount())->assertSessionHasNoErrors()->assertRedirect();
        $employee = PerjadinEmployee::firstOrFail();
        $this->assertSame('0012345678', $employee->bank_account_number);
        $this->assertSame('PEMILIK CONTOH', $employee->bank_account_name);
        $this->assertSame('Pegawai Contoh, SE', $employee->name);
        $this->assertSame('199001012020011001', $employee->nip);
        $this->assertSame('manual', $employee->source);
        $this->assertSame(1, $employee->bank_version);
        $this->assertDatabaseHas('perjadin_employee_bank_changes', ['employee_id' => $employee->id, 'actor_id' => $user->id]);
        $this->assertDatabaseCount('perjadin_entries', 0);
    }

    public function test_manual_creation_rejects_duplicate_nip_and_invalid_input_without_overwriting(): void
    {
        $employee = $this->employee();
        $this->actingAs($this->user())->post(route('perjadin-employees.store'), $this->newAccount())->assertSessionHasErrors('nip');
        $this->assertDatabaseCount('perjadin_employees', 1);
        $this->assertSame('0012345678', $employee->fresh()->bank_account_number);
        $data = $this->newAccount();
        $data['nip'] = '123';
        $data['name'] = '';
        $data['bank_account_number'] = 'abc';
        $data['institution'] = ['invalid'];
        $this->from(route('perjadin-employees.create'))->post(route('perjadin-employees.store'), $data)->assertSessionHasErrors(['nip', 'name', 'bank_account_number', 'institution']);
        $this->get(route('perjadin-employees.create'))->assertOk();
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 0);
    }

    public function test_manual_account_creation_is_restricted_to_admin_and_bendahara(): void
    {
        $this->get(route('perjadin-employees.create'))->assertRedirect(route('login'));
        $this->actingAs($this->user())->get(route('perjadin-employees.create'))->assertOk();
        foreach (['verifikator', 'operator'] as $role) {
            $this->actingAs($this->user($role))->get(route('perjadin-employees.create'))->assertForbidden();
            $this->post(route('perjadin-employees.store'), $this->newAccount())->assertForbidden();
        }
        $this->assertDatabaseCount('perjadin_employees', 0);
    }

    public function test_name_and_nip_can_be_corrected_and_audited_without_changing_old_perjadin(): void
    {
        $user = $this->user('bendahara');
        $employee = $this->employee(['bank_confirmed_at' => now()]);
        $entry = PerjadinEntry::unguarded(fn () => PerjadinEntry::create(['category' => 'Perjadin Luar Daerah', 'skpd_name' => 'Instansi Lama', 'executor_name' => $employee->name, 'employee_id' => $employee->id, 'employee_nip' => $employee->nip, 'position_name' => 'Staf', 'grade' => '3A', 'start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'assignment_number' => 'ST-CONTOH', 'assignment_date' => '2026-12-01', 'destination_city' => 'Jakarta', 'grand_total' => 100000, 'created_by' => $user->id]));
        $this->actingAs($user)->get(route('perjadin-employees.edit', $employee))->assertOk()->assertSee('name="name"', false)->assertSee('name="nip"', false);
        $data = $employee->fresh()->only(['bank_version', 'bank_account_name', 'bank_account_number', 'bank_name']);
        $this->put(route('perjadin-employees.update', $employee), $data + ['name' => 'Nama Dikoreksi, SE', 'nip' => '199101012020011002'])->assertSessionHasNoErrors();
        $this->assertSame('Nama Dikoreksi, SE', $employee->fresh()->name);
        $this->assertSame('199101012020011002', $employee->fresh()->nip);
        $this->assertSame('PEMILIK CONTOH', $employee->fresh()->bank_account_name);
        $this->assertSame(1, $employee->fresh()->bank_version);
        $this->assertSame('199001012020011001', $entry->fresh()->employee_nip);
        $this->assertSame('Pegawai Contoh, SE', $entry->fresh()->executor_name);
        $this->assertSame($employee->id, $entry->fresh()->employee_id);
        $audit = DB::table('perjadin_employee_bank_changes')->first();
        $this->assertSame('199001012020011001', json_decode($audit->before, true)['nip']);
        $this->assertSame('199101012020011002', json_decode($audit->after, true)['nip']);
    }

    public function test_identity_correction_rejects_duplicate_or_malformed_nip(): void
    {
        $employee = $this->employee();
        $other = $this->employee(['nip' => '199101012020011002']);
        $this->actingAs($this->user())->put(route('perjadin-employees.update', $employee), $this->payload() + ['name' => 'Nama Baru', 'nip' => $other->nip])->assertSessionHasErrors('nip');
        $this->put(route('perjadin-employees.update', $employee), $this->payload() + ['name' => ['invalid'], 'nip' => '123'])->assertSessionHasErrors(['name', 'nip']);
        $this->assertSame('Pegawai Contoh, SE', $employee->fresh()->name);
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 0);
    }

    private function newAccount(): array
    {
        return ['name' => 'Pegawai Contoh, SE', 'nip' => '199001012020011001', 'institution' => 'Instansi Contoh', 'bank_account_name' => 'PEMILIK CONTOH', 'bank_account_number' => '0012345678', 'bank_name' => 'BPD MALUKU'];
    }

    private function user(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function employee(array $overrides = []): PerjadinEmployee
    {
        return PerjadinEmployee::create(array_replace(['nip' => '199001012020011001', 'name' => 'Pegawai Contoh, SE', 'institution' => 'Instansi Contoh', 'bank_account_name' => 'PEMILIK CONTOH', 'bank_account_number' => '0012345678', 'bank_name' => 'BANK CONTOH'], $overrides));
    }

    private function payload(): array
    {
        return ['bank_version' => 0, 'bank_account_name' => 'PEMILIK DIPERBAIKI', 'bank_account_number' => '0009876543', 'bank_name' => 'BANK BARU'];
    }
}
