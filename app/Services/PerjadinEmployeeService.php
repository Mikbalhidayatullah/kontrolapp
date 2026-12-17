<?php

namespace App\Services;

use App\Models\PerjadinEmployee;
use App\Models\PerjadinEntry;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PerjadinEmployeeService
{
    public const BANK_FIELDS = ['bank_account_name', 'bank_account_number', 'bank_name'];
    public const PROFILE_FIELDS = ['division_name', 'position_name', 'employee_status'];

    public static function normalizeNip(mixed $value): mixed
    {
        return is_string($value) ? (preg_replace('/[\s\p{Z}\x{200B}\x{FEFF}]+/u', '', $value) ?? $value) : $value;
    }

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
        $nip = (string) self::normalizeNip($data['employee_nip'] ?? '');
        if ($nip !== '' && ! preg_match('/^\d{18}$/D', $nip)) {
            throw ValidationException::withMessages(['employee_nip' => 'NIP harus berisi tepat 18 angka.']);
        }
        $employee = ! empty($data['employee_id']) ? PerjadinEmployee::withTrashed()->find($data['employee_id']) : null;
        if (! empty($data['employee_id']) && ! $employee) {
            throw ValidationException::withMessages(['employee_id' => 'Pegawai tidak ditemukan. Pilih ulang.']);
        }
        $employee ??= $nip !== '' ? PerjadinEmployee::withTrashed()->where('nip', $nip)->first() : null;
        if ($employee?->trashed()) {
            throw ValidationException::withMessages(['employee_nip' => 'Rekening pegawai ini diarsipkan. Minta admin atau bendahara memulihkannya melalui daftar rekening.']);
        }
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
        $employee = PerjadinEmployee::withTrashed()->where('nip', $data['nip'])->lockForUpdate()->first();
        if ($employee?->trashed()) {
            throw ValidationException::withMessages([$error.'nip' => 'Rekening pegawai diarsipkan. Pulihkan melalui daftar rekening sebelum digunakan.']);
        }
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

    public function withActiveIdentity(array $data, \Closure $persist): mixed
    {
        return DB::transaction(function () use ($data, $persist): mixed {
            if (! empty($data['employee_id'])) {
                $employee = PerjadinEmployee::withTrashed()->whereKey($data['employee_id'])->lockForUpdate()->first();
                if (! $employee || $employee->trashed() || $employee->nip !== ($data['employee_nip'] ?? null)) {
                    throw ValidationException::withMessages(['employee_nip' => 'Identitas rekening berubah atau diarsipkan. Pilih ulang pegawai aktif sebelum menyimpan Perjadin.']);
                }
            }

            return $persist();
        }, 3);
    }

    public function createBankAccount(array $data, User $actor): PerjadinEmployee
    {
        $data['nip'] = self::normalizeNip($data['nip']);
        try {
            return DB::transaction(function () use ($data, $actor): PerjadinEmployee {
                $employee = new PerjadinEmployee(['nip' => $data['nip'], 'name' => $data['name'], 'source' => 'manual']);
                $this->persistBank($employee, $data, $actor, true);

                return $employee;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nip' => 'NIP sudah terdaftar. Periksa daftar rekening aktif atau arsip sebelum menambahkan lagi.']);
        }
    }

    public function updateBankAccount(PerjadinEmployee $employee, array $data, User $actor): void
    {
        if (array_key_exists('nip', $data)) {
            $data['nip'] = self::normalizeNip($data['nip']);
        }
        try {
            DB::transaction(function () use ($employee, $data, $actor): void {
                $locked = PerjadinEmployee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
                if ($locked->bank_version !== (int) $data['bank_version']) {
                    throw ValidationException::withMessages(['bank_version' => 'Rekening sudah diperbarui operator lain. Muat ulang halaman dan periksa data terbaru sebelum menyimpan.']);
                }
                $this->persistBank($locked, $data, $actor, array_key_exists('institution', $data), true);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nip' => 'NIP sudah digunakan pegawai lain. Periksa kembali NIP yang dimasukkan.']);
        }
    }

    public function canLeaveBankBlank(PerjadinEntry $entry, array $data): bool
    {
        $employees = $this->bankCandidates($entry, $data);
        if ($employees->contains(fn ($employee) => $employee->trashed())) {
            throw ValidationException::withMessages(['recipients.'.$entry->id.'.nip' => 'Rekening pegawai diarsipkan. Pulihkan melalui daftar rekening sebelum digunakan.']);
        }

        return $employees->every(fn ($employee) => collect(self::BANK_FIELDS)->every(fn ($field) => blank($employee->{$field})));
    }

    public function bankIdentityKeys(PerjadinEntry $entry, array $data): array
    {
        $employees = $this->bankCandidates($entry, $data);
        if ($employees->contains(fn ($employee) => $employee->trashed())) {
            throw ValidationException::withMessages(['recipients.'.$entry->id.'.nip' => 'Rekening pegawai diarsipkan. Pulihkan melalui daftar rekening sebelum digunakan.']);
        }
        $keys = [];
        foreach ([$entry->employee_id, $data['employee_id'] ?? null, ...$employees->pluck('id')->all()] as $id) {
            if (filled($id)) {
                $keys['employee:'.$id] = true;
            }
        }
        foreach ([$entry->employee_nip, $data['nip'] ?? null, ...$employees->pluck('nip')->all()] as $nip) {
            if (filled($nip)) {
                $keys['nip:'.$nip] = true;
            }
        }

        return array_keys($keys);
    }

    private function bankCandidates(PerjadinEntry $entry, array $data): Collection
    {
        $ids = collect([$entry->employee_id, $data['employee_id'] ?? null])->filter(fn ($id) => filled($id))->unique()->all();
        $nips = collect([$entry->employee_nip, $data['nip'] ?? null])->filter(fn ($nip) => filled($nip))->unique()->all();
        if (blank($entry->employee_id) && blank($entry->employee_nip)) {
            $nameKey = $this->nameKey($entry->executor_name);
            $matches = PerjadinEmployee::withTrashed()->get(['id', 'name'])->filter(fn ($employee) => $this->nameKey($employee->name) === $nameKey);
            if ($matches->count() === 1) {
                $ids[] = $matches->first()->id;
            }
        }
        if ($ids !== [] || $nips !== []) {
            return PerjadinEmployee::withTrashed()->where(function ($query) use ($ids, $nips): void {
                if ($ids !== []) {
                    $query->whereIn('id', $ids);
                }
                if ($nips !== []) {
                    $query->orWhereIn('nip', $nips);
                }
            })->orderBy('id')->lockForUpdate()->get();
        }

        return collect();
    }

    public function archive(PerjadinEmployee $employee, int $version, User $actor): void
    {
        $this->changeArchiveState($employee, $version, $actor, true);
    }

    public function restoreAccount(PerjadinEmployee $employee, int $version, User $actor): void
    {
        $this->changeArchiveState($employee, $version, $actor, false);
    }

    private function changeArchiveState(PerjadinEmployee $employee, int $version, User $actor, bool $archive): void
    {
        DB::transaction(function () use ($employee, $version, $actor, $archive): void {
            $locked = PerjadinEmployee::withTrashed()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            if ($locked->bank_version !== $version) {
                throw ValidationException::withMessages(['bank_version' => 'Rekening sudah berubah. Muat ulang daftar sebelum menghapus atau memulihkan.']);
            }
            if ($locked->trashed() === $archive) {
                throw ValidationException::withMessages(['employee' => 'Status rekening sudah berubah. Muat ulang daftar rekening.']);
            }
            if ($archive && PerjadinEntry::where(fn ($q) => $q->where('employee_id', $locked->id)->orWhere('employee_nip', $locked->nip))->exists()) {
                throw ValidationException::withMessages(['employee' => 'Rekening sudah terhubung ke data Perjadin dan tidak dapat dihapus. Gunakan Edit untuk memperbaiki rekening.']);
            }
            $before = $locked->only(['deleted_at', 'bank_version']);
            $locked->bank_version++;
            if ($archive) {
                $locked->save();
                $locked->delete();
            } else {
                $locked->restore();
            }
            DB::table('perjadin_employee_bank_changes')->insert([
                'employee_id' => $locked->id, 'actor_id' => $actor->id, 'actor_name' => $actor->name,
                'before' => json_encode($before), 'after' => json_encode($locked->only(['deleted_at', 'bank_version'])), 'created_at' => now(),
            ]);
        }, 3);
    }

    private function persistBank(PerjadinEmployee $employee, array $data, User $actor, bool $includeInstitution = false, bool $includeIdentity = false): void
    {
        $fields = $includeInstitution ? [...self::BANK_FIELDS, 'institution'] : self::BANK_FIELDS;
        if ($includeInstitution || $includeIdentity) {
            $fields = [...$fields, ...self::PROFILE_FIELDS];
        }
        if ($includeIdentity) {
            $fields = [...$fields, 'name', 'nip'];
        }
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
