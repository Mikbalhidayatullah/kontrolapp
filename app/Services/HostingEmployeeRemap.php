<?php

namespace App\Services;

use App\Models\PerjadinEmployee;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

class HostingEmployeeRemap
{
    public const FIELDS = ['nip', 'name', 'division_name', 'position_name', 'employee_status', 'attendance_order'];

    public static function snapshot(PerjadinEmployee $employee): array
    {
        return $employee->only(self::FIELDS);
    }

    public static function bankFingerprint(PerjadinEmployee $employee): string
    {
        return hash('sha256', json_encode([$employee->bank_account_name, $employee->bank_account_number, $employee->bank_name], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function validate(array $package): array
    {
        $fields = implode(',', self::FIELDS);
        Validator::make($package, [
            'schema_version' => ['required', 'integer', 'in:2'], 'record_count' => 'required|integer|min:0',
            'records' => 'present|array|list', 'records.*.match_nip' => ['required', 'string', 'regex:/^[0-9]{18}$/D', 'distinct:strict'],
            'records.*.bank_fingerprint' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'], 'records.*.bank_version' => 'required|integer|min:0',
            'records.*.before' => ['required', 'array:'.$fields], 'records.*.before.nip' => 'required|string', 'records.*.before.name' => 'required|string|max:255',
            'records.*.before.division_name' => 'present|nullable|string|max:255', 'records.*.before.position_name' => 'present|nullable|string|max:255',
            'records.*.before.employee_status' => ['present', 'nullable', Rule::in(PerjadinEmployee::EMPLOYEE_STATUSES)], 'records.*.before.attendance_order' => 'present|nullable|integer|min:0',
            'records.*.changes' => ['required', 'array:'.$fields, 'min:1'],
            'records.*.changes.nip' => ['sometimes', 'required', 'string', 'regex:/^[0-9]{18}$/D'], 'records.*.changes.name' => 'sometimes|required|string|max:255',
            'records.*.changes.division_name' => 'sometimes|required|string|max:255', 'records.*.changes.position_name' => 'sometimes|required|string|max:255',
            'records.*.changes.employee_status' => ['sometimes', 'required', Rule::in(PerjadinEmployee::EMPLOYEE_STATUSES)], 'records.*.changes.attendance_order' => 'sometimes|required|integer|min:0',
        ])->validate();
        if ($package['record_count'] !== count($package['records'])) {
            throw new RuntimeException('Jumlah baris paket tidak sesuai.');
        }
        foreach ($package['records'] as $row) {
            if ($row['match_nip'] !== $row['before']['nip']) {
                throw new RuntimeException('NIP pencocokan tidak sesuai snapshot.');
            }
        }

        return $package['records'];
    }

    public function plan(array $package): array
    {
        return $this->compare($this->validate($package), PerjadinEmployee::withTrashed()->get());
    }

    private function compare(array $records, Collection $employees): array
    {
        $byNip = $employees->keyBy('nip');
        $targets = collect($records)->filter(fn ($r) => isset($r['changes']['nip']))->countBy(fn ($r) => $r['changes']['nip']);
        $result = ['updates' => [], 'unchanged' => [], 'conflicts' => []];
        foreach ($records as $row) {
            $targetNip = $row['changes']['nip'] ?? $row['match_nip'];
            $employee = $byNip->get($row['match_nip']) ?? $byNip->get($targetNip);
            $after = array_replace($row['before'], $row['changes']);
            $reason = null;
            if (! $employee || $employee->trashed()) {
                $reason = 'Identitas tidak ditemukan atau masuk arsip';
            } elseif (! hash_equals($row['bank_fingerprint'], self::bankFingerprint($employee))) {
                $reason = 'Data rekening berubah sejak ekspor; perlu pemetaan baru';
            } elseif (self::snapshot($employee) === $after) {
                $result['unchanged'][] = $row;
                continue;
            } elseif (self::snapshot($employee) !== $row['before'] || $employee->bank_version !== $row['bank_version']) {
                $reason = 'Nama, NIP, profil, atau versi berubah sejak ekspor';
            } elseif (isset($targets[$targetNip]) && $targets[$targetNip] > 1) {
                $reason = 'NIP tujuan dipakai lebih dari satu baris paket';
            } elseif ($byNip->has($targetNip) && $byNip[$targetNip]->id !== $employee->id) {
                $reason = 'NIP tujuan sudah dimiliki rekening lain';
            }
            if ($reason !== null) {
                $result['conflicts'][] = ['name' => $row['before']['name'], 'nip' => $row['match_nip'], 'reason' => $reason];
                continue;
            }
            $result['updates'][] = [...$row, 'employee_id' => $employee->id];
        }

        return $result;
    }

    public function apply(array $package, ?\Closure $saveBackup = null): array
    {
        $records = $this->validate($package);

        return DB::transaction(function () use ($package, $records, $saveBackup): array {
            $employees = PerjadinEmployee::withTrashed()->orderBy('id')->lockForUpdate()->get();
            $plan = $this->compare($records, $employees);
            if ($plan['conflicts'] !== []) {
                throw new RuntimeException('Ada '.count($plan['conflicts']).' konflik. Tidak ada perubahan disimpan; periksa pratinjau.');
            }
            $ids = array_column($plan['updates'], 'employee_id');
            $entries = DB::table('perjadin_entries')->whereIn('employee_id', $ids)->lockForUpdate()->get(['id', 'employee_id', 'employee_nip']);
            if ($saveBackup && $ids !== []) {
                $saveBackup(['employees' => $employees->whereIn('id', $ids)->values()->toArray(), 'linked_entries' => $entries->toArray()]);
            }
            $byId = $employees->keyBy('id');
            $entryCount = 0;
            $packageHash = hash('sha256', json_encode($package, JSON_THROW_ON_ERROR));
            foreach ($plan['updates'] as $row) {
                $employee = $byId[$row['employee_id']];
                $before = [...self::snapshot($employee), 'bank_version' => $employee->bank_version];
                // The update whitelist deliberately excludes all bank account columns.
                $employee->fill(collect($row['changes'])->only(self::FIELDS)->all());
                $employee->bank_version++;
                $employee->save();
                if ($employee->nip !== $row['match_nip']) {
                    $entryCount += DB::table('perjadin_entries')->where('employee_id', $employee->id)->where('employee_nip', $row['match_nip'])->update(['employee_nip' => $employee->nip]);
                }
                DB::table('perjadin_employee_bank_changes')->insert([
                    'employee_id' => $employee->id, 'actor_id' => null, 'actor_name' => 'Pemetaan ulang profil hosting terverifikasi',
                    'before' => json_encode($before, JSON_THROW_ON_ERROR),
                    'after' => json_encode([...self::snapshot($employee), 'bank_version' => $employee->bank_version, 'package_hash' => $packageHash], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
            }

            return ['updated' => count($ids), 'unchanged' => count($plan['unchanged']), 'linked_nips_updated' => $entryCount];
        }, 3);
    }
}
