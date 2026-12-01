<?php

namespace App\Services;

use App\Models\PerjadinEmployee;
use App\Models\PerjadinEntry;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PerjadinEmployeeService
{
    public const BANK_FIELDS = ['bank_account_name', 'bank_account_number', 'bank_name'];

    public function nameKey(string $name): string
    {
        return preg_replace('/[^\pL\pN]/u', '', mb_strtoupper(trim($name)));
    }

    public function suggest(string $name, ?string $nip): ?PerjadinEmployee
    {
        if (filled($nip)) {
            return PerjadinEmployee::where('nip', $nip)->first();
        }
        // Only unique, full normalized names are candidates, never fuzzy matches.
        $key = $this->nameKey($name);
        $matches = PerjadinEmployee::all()->filter(fn ($employee) => $this->nameKey($employee->name) === $key);

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function resolveIdentity(array $data): array
    {
        $nip = preg_replace('/\s+/', '', (string) ($data['employee_nip'] ?? ''));
        if ($nip !== '' && ! preg_match('/^\d{18}$/D', $nip)) {
            throw ValidationException::withMessages(['employee_nip' => 'NIP harus berisi tepat 18 angka.']);
        }
        $employee = ! empty($data['employee_id']) ? PerjadinEmployee::find($data['employee_id']) : null;
        if (! empty($data['employee_id']) && ! $employee) {
            throw ValidationException::withMessages(['employee_id' => 'Pegawai tidak ditemukan. Pilih ulang.']);
        }
        $employee ??= $nip !== '' ? PerjadinEmployee::where('nip', $nip)->first() : null;
        if ($employee) {
            if ($nip !== $employee->nip) {
                throw ValidationException::withMessages(['employee_nip' => 'NIP tidak sesuai dengan pegawai yang dipilih.']);
            }
            if ($this->nameKey($employee->name) !== $this->nameKey($data['executor_name']) && empty($data['employee_link_confirmed'])) {
                throw ValidationException::withMessages(['employee_link_confirmed' => 'Nama berbeda dengan daftar pegawai. Konfirmasi identitas sebelum menghubungkan.']);
            }
        } elseif ($nip !== '') {
            $employee = PerjadinEmployee::firstOrCreate(['nip' => $nip], ['name' => $data['executor_name'], 'institution' => $data['skpd_name'] ?? null, 'source' => 'perjadin']);
            // A concurrent creation must also be checked, not silently linked.
            if (! $employee->wasRecentlyCreated && $this->nameKey($employee->name) !== $this->nameKey($data['executor_name']) && empty($data['employee_link_confirmed'])) {
                throw ValidationException::withMessages(['employee_link_confirmed' => 'NIP telah didaftarkan dengan nama berbeda. Konfirmasi identitas.']);
            }
        }

        return ['employee_id' => $employee?->id, 'employee_nip' => $nip !== '' ? $nip : null];
    }

    public function saveBank(PerjadinEntry $entry, array $data, User $actor): PerjadinEmployee
    {
        $error = 'recipients.'.$entry->id.'.';
        $employee = PerjadinEmployee::where('nip', $data['nip'])->lockForUpdate()->first();
        if ($employee && (! empty($data['employee_id']) && $employee->id !== (int) $data['employee_id'])) {
            throw ValidationException::withMessages([$error.'nip' => 'NIP tidak sesuai dengan pegawai yang dipilih.']);
        }
        if (! $employee && ! empty($data['employee_id'])) {
            throw ValidationException::withMessages([$error.'nip' => 'NIP pegawai tersimpan tidak boleh diubah melalui konfirmasi ini.']);
        }
        if ($entry->employee_id && $employee?->id !== $entry->employee_id) {
            throw ValidationException::withMessages([$error.'nip' => 'Identitas sudah terhubung. Ubah identitas melalui Edit Perjadin terlebih dahulu.']);
        }
        if ($employee && $employee->bank_version !== (int) $data['bank_version']) {
            throw ValidationException::withMessages([$error.'bank_version' => 'Rekening sudah diperbarui operator lain. Ulangi konfirmasi dari halaman Bayar.']);
        }
        if ($employee && $this->nameKey($entry->executor_name) !== $this->nameKey($employee->name) && empty($data['link_confirmed'])) {
            throw ValidationException::withMessages([$error.'link_confirmed' => 'Nama berbeda. Setujui penghubungan pegawai terlebih dahulu.']);
        }
        $employee ??= new PerjadinEmployee(['nip' => $data['nip'], 'name' => $entry->executor_name, 'institution' => $entry->skpd_name, 'source' => 'payment']);
        $this->persistBank($employee, $data, $actor);
        $entry->forceFill(['employee_id' => $employee->id, 'employee_nip' => $employee->nip])->save();
        $entry->setRelation('employee', $employee);

        return $employee;
    }

    public function createBankAccount(array $data, User $actor): PerjadinEmployee
    {
        try {
            return DB::transaction(function () use ($data, $actor): PerjadinEmployee {
                $employee = new PerjadinEmployee(['nip' => $data['nip'], 'name' => $data['name'], 'source' => 'manual']);
                $this->persistBank($employee, $data, $actor, true);

                return $employee;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nip' => 'NIP sudah terdaftar. Cari pegawai tersebut dan gunakan Edit.']);
        }
    }

    public function updateBankAccount(PerjadinEmployee $employee, array $data, User $actor): void
    {
        DB::transaction(function () use ($employee, $data, $actor): void {
            $locked = PerjadinEmployee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            if ($locked->bank_version !== (int) $data['bank_version']) {
                throw ValidationException::withMessages(['bank_version' => 'Rekening sudah diperbarui operator lain. Muat ulang halaman dan periksa data terbaru sebelum menyimpan.']);
            }
            $this->persistBank($locked, $data, $actor, array_key_exists('institution', $data));
        }, 3);
    }

    private function persistBank(PerjadinEmployee $employee, array $data, User $actor, bool $includeInstitution = false): void
    {
        $fields = $includeInstitution ? [...self::BANK_FIELDS, 'institution'] : self::BANK_FIELDS;
        $before = $employee->only($fields);
        $employee->fill(collect($data)->only($fields)->map(fn ($v) => $v === null ? null : trim($v))->all());
        if (! $employee->exists || $employee->isDirty($fields) || ! $employee->bank_confirmed_at) {
            $employee->bank_version = ($employee->bank_version ?? 0) + 1;
            $employee->bank_confirmed_at = now();
            $employee->save();
            DB::table('perjadin_employee_bank_changes')->insert(['employee_id' => $employee->id, 'actor_id' => $actor->id, 'actor_name' => $actor->name, 'before' => json_encode($before), 'after' => json_encode($employee->only($fields)), 'created_at' => now()]);
        }
    }
}
