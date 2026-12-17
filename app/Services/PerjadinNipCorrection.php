<?php

namespace App\Services;

use App\Models\PerjadinEmployee;
use App\Models\PerjadinEntry;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PerjadinNipCorrection
{
    public static function nameKey(string $name): string
    {
        $name = preg_replace('/^\s*(?:drs|dra|dr)(?:\.\s*|\s+)/i', '', $name);
        $name = preg_replace('/\.\s*S[., ]*(?:Kom|Pd|IP|Sos|Ag|H|E|T)\b.*$/i', '', $name);
        $name = explode(',', $name)[0];

        return trim(preg_replace('/[^A-Z0-9]+/', ' ', strtoupper($name)));
    }

    public function plan(array $records): array
    {
        $employees = PerjadinEmployee::withTrashed()->get();
        $byName = $employees->groupBy(fn ($employee) => self::nameKey($employee->name));
        $sources = collect($records)->groupBy(fn ($row) => self::nameKey($row['name']));
        $nipOwners = collect($records)->groupBy('nip');
        $result = ['updates' => [], 'unchanged' => [], 'skipped' => []];
        foreach ($sources as $key => $rows) {
            $row = $rows->first();
            $matches = $byName->get($key, collect());
            $reason = match (true) {
                ! preg_match('/^[0-9]{18}$/D', $row['nip']) => 'NIP bukan 18 digit',
                $rows->pluck('nip')->unique()->count() !== 1 => 'Nama sumber memiliki beberapa NIP',
                $nipOwners[$row['nip']]->map(fn ($r) => self::nameKey($r['name']))->unique()->count() !== 1 => 'NIP sumber dipakai beberapa nama',
                $matches->count() === 0 => 'Nama tidak cocok persis; perlu konfirmasi',
                $matches->count() !== 1 => 'Nama database tidak unik',
                default => null,
            };
            if ($reason !== null) {
                $result['skipped'][] = [...$row, 'reason' => $reason];
                continue;
            }
            $employee = $matches->first();
            if ($employee->nip === $row['nip']) {
                $result['unchanged'][] = $row;
                continue;
            }
            if ($employee->trashed() || $employees->contains(fn ($other) => $other->id !== $employee->id && $other->nip === $row['nip'])) {
                $result['skipped'][] = [...$row, 'reason' => 'Rekening diarsipkan atau NIP sudah dimiliki rekening lain'];
                continue;
            }
            $result['updates'][] = [
                'id' => $employee->id, 'name' => $employee->name, 'old_nip' => $employee->nip,
                'new_nip' => $row['nip'], 'bank_version' => $employee->bank_version,
                'source' => $row,
            ];
        }

        return $result;
    }

    public function planConfirmed(array $records): array
    {
        $employees = PerjadinEmployee::withTrashed()->get()->keyBy('id');
        $byId = collect($records)->groupBy('id');
        $byNip = collect($records)->groupBy('nip');
        $result = ['updates' => [], 'unchanged' => [], 'skipped' => []];
        foreach ($records as $row) {
            $employee = $employees->get($row['id']);
            $reason = match (true) {
                ($row['confirmed'] ?? false) !== true => 'Belum dikonfirmasi Sama',
                ! preg_match('/^[0-9]{18}$/D', $row['nip']) => 'NIP bukan 18 digit',
                $byId[$row['id']]->count() !== 1 => 'ID pegawai dipilih lebih dari sekali',
                $byNip[$row['nip']]->pluck('id')->unique()->count() !== 1 => 'NIP sama dikonfirmasi untuk beberapa pegawai',
                ! $employee || $employee->trashed() => 'Pegawai tidak ditemukan atau diarsipkan',
                $employee->name !== $row['name'] => 'Nama website berubah sejak file dibuat',
                default => null,
            };
            if ($reason === null && $employee->nip === $row['nip']) {
                $result['unchanged'][] = $row;
                continue;
            }
            if ($reason === null && $employee->nip !== $row['old_nip']) {
                $reason = 'NIP website berubah sejak file dibuat';
            }
            if ($reason === null && $employees->contains(fn ($other) => $other->id !== $employee->id && $other->nip === $row['nip'])) {
                $reason = 'NIP sudah digunakan rekening pegawai lain';
            }
            if ($reason !== null) {
                $result['skipped'][] = [...$row, 'reason' => $reason];
                continue;
            }
            $result['updates'][] = ['id' => $employee->id, 'name' => $employee->name, 'old_nip' => $employee->nip, 'new_nip' => $row['nip'], 'bank_version' => $employee->bank_version, 'source' => $row];
        }

        return $result;
    }

    public function apply(array $updates): int
    {
        return DB::transaction(function () use ($updates): int {
            foreach ($updates as $row) {
                $employee = PerjadinEmployee::whereKey($row['id'])->lockForUpdate()->firstOrFail();
                if ($employee->nip !== $row['old_nip'] || $employee->name !== $row['name'] || $employee->bank_version !== $row['bank_version']) {
                    throw new RuntimeException('Data berubah sejak pratinjau. Jalankan ulang koreksi.');
                }
                if (PerjadinEmployee::withTrashed()->where('nip', $row['new_nip'])->whereKeyNot($employee->id)->exists()) {
                    throw new RuntimeException('NIP tujuan sudah dipakai rekening lain. Semua koreksi dibatalkan.');
                }
                // Only follow an existing explicit employee link, never infer one from a name or NIP.
                $entries = PerjadinEntry::where('employee_id', $employee->id)->where('employee_nip', $row['old_nip'])->lockForUpdate()->get(['id', 'employee_nip']);
                $employee->nip = $row['new_nip'];
                $employee->bank_version = ($employee->bank_version ?? 0) + 1;
                $employee->save();
                PerjadinEntry::whereIn('id', $entries->pluck('id'))->update(['employee_nip' => $row['new_nip']]);
                DB::table('perjadin_employee_bank_changes')->insert([
                    'employee_id' => $employee->id, 'actor_id' => null,
                    'actor_name' => 'Koreksi NIP dari daftar hadir Dikbud',
                    'before' => json_encode(['nip' => $row['old_nip'], 'bank_version' => $row['bank_version'], 'linked_entries' => $entries->toArray()], JSON_THROW_ON_ERROR),
                    'after' => json_encode(['nip' => $row['new_nip'], 'bank_version' => $employee->bank_version, 'source' => $row['source']], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
            }

            return count($updates);
        }, 3);
    }
}
