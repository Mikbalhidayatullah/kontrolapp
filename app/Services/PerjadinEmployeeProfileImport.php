<?php

namespace App\Services;

use App\Models\PerjadinEmployee;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PerjadinEmployeeProfileImport
{
    public function plan(array $rows): array
    {
        $employees = PerjadinEmployee::withTrashed()->get()->keyBy('id');
        $duplicates = collect($rows)->countBy('id');
        $result = ['updates' => [], 'unchanged' => [], 'skipped' => []];
        foreach ($rows as $row) {
            $employee = $employees->get($row['id']);
            if (! $employee || $employee->trashed() || $employee->nip !== $row['nip'] || $employee->name !== $row['name'] || $duplicates[$row['id']] !== 1) {
                $result['skipped'][] = [...$row, 'reason' => 'ID, nama, atau NIP tidak sesuai identitas terverifikasi'];
                continue;
            }
            $fields = [];
            if (is_string($row['display_name'] ?? null) && trim($row['display_name']) !== '' && $employee->name !== trim($row['display_name'])) {
                $fields['name'] = trim($row['display_name']);
            }
            foreach (PerjadinEmployeeService::PROFILE_FIELDS as $field) {
                if (is_string($row[$field] ?? null) && trim($row[$field]) !== '' && $employee->{$field} !== trim($row[$field])) {
                    $fields[$field] = trim($row[$field]);
                }
            }
            if (isset($row['attendance_order']) && is_int($row['attendance_order']) && $row['attendance_order'] >= 0 && $employee->attendance_order !== $row['attendance_order']) {
                $fields['attendance_order'] = $row['attendance_order'];
            }
            if ($fields === []) {
                $result['unchanged'][] = $row;
                continue;
            }
            $result['updates'][] = [...$row, 'fields' => $fields, 'bank_version' => $employee->bank_version];
        }

        return $result;
    }

    public function apply(array $updates): int
    {
        return DB::transaction(function () use ($updates): int {
            foreach ($updates as $row) {
                $employee = PerjadinEmployee::whereKey($row['id'])->lockForUpdate()->firstOrFail();
                if ($employee->name !== $row['name'] || $employee->nip !== $row['nip'] || $employee->bank_version !== $row['bank_version']) {
                    throw new RuntimeException('Identitas atau profil berubah sejak pratinjau. Impor dibatalkan.');
                }
                $before = $employee->only(['name', ...PerjadinEmployeeService::PROFILE_FIELDS, 'attendance_order', 'bank_version']);
                $employee->fill(collect($row['fields'])->only(['name', ...PerjadinEmployeeService::PROFILE_FIELDS, 'attendance_order'])->all());
                $employee->bank_version = ($employee->bank_version ?? 0) + 1;
                $employee->save();
                DB::table('perjadin_employee_bank_changes')->insert([
                    'employee_id' => $employee->id, 'actor_id' => null, 'actor_name' => 'Impor profil dari dokumen terverifikasi',
                    'before' => json_encode($before, JSON_THROW_ON_ERROR),
                    'after' => json_encode([...$employee->only(['name', ...PerjadinEmployeeService::PROFILE_FIELDS, 'attendance_order', 'bank_version']), 'source' => $row['source'] ?? null], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
            }

            return count($updates);
        }, 3);
    }
}
