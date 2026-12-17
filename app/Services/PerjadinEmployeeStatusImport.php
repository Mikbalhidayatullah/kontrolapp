<?php

namespace App\Services;

use App\Models\PerjadinEmployee;

class PerjadinEmployeeStatusImport
{
    public function match(array $june, array $attendance): array
    {
        $key = fn ($name) => app(PerjadinEmployeeService::class)->nameKey($name);
        $employees = PerjadinEmployee::all();
        $juneByName = collect($june)->groupBy(fn ($row) => $key($row['name']));
        $attendanceById = collect($attendance)->groupBy('id');
        $nameOwners = [];
        foreach ($employees as $employee) {
            foreach (array_filter([$employee->name, $employee->bank_account_name]) as $name) {
                $nameOwners[$key($name)][$employee->id] = true;
            }
        }
        $accountOwners = $employees->filter(fn ($e) => filled($e->bank_account_number))->countBy('bank_account_number');
        $result = ['records' => [], 'skipped' => []];
        foreach ($employees as $employee) {
            $names = collect([$employee->name, $employee->bank_account_name])->filter()->map($key)->unique();
            $candidates = $names->flatMap(fn ($name) => $juneByName->get($name, collect()))->unique(fn ($row) => $row['sheet'].':'.$row['row'])->values();
            $status = null;
            $source = null;
            if ($candidates->isNotEmpty()) {
                $accountMatches = $candidates->filter(fn ($row) => ($row['account_is_safe'] ?? false) && filled($employee->bank_account_number) && ($row['bank_account_number'] ?? '') === $employee->bank_account_number);
                $chosen = null;
                if ($accountMatches->count() === 1 && ($accountOwners[$employee->bank_account_number] ?? 0) === 1) {
                    $chosen = $accountMatches->first();
                } elseif ($candidates->count() === 1 && count($nameOwners[$key($candidates->first()['name'])] ?? []) === 1) {
                    $chosen = $candidates->first();
                }
                if ($chosen && in_array($chosen['sheet'], ['PNS', 'PPPK'], true)) {
                    $status = $chosen['sheet'];
                    $source = ['file' => 'rekening-juni', 'sheet' => $chosen['sheet'], 'row' => $chosen['row'], 'name' => $chosen['name']];
                }
            } else {
                // Attendance is only a fallback for previously verified identities, never fuzzy names.
                $fallback = $attendanceById->get($employee->id, collect())->filter(fn ($row) => $row['nip'] === $employee->nip && $row['name'] === $employee->name);
                if ($fallback->count() === 1) {
                    $row = $fallback->first();
                    $sheet = trim($row['source']['sheet'] ?? '');
                    $status = match ($sheet) { 'BARU', 'ABSEN PENGAWAS', 'KELUAR' => 'PNS', 'ABSEN P3K' => 'PPPK', default => null };
                    $source = ['file' => 'absen-harian', ...$row['source']];
                }
            }
            if ($status === null) {
                $result['skipped'][] = ['id' => $employee->id, 'name' => $employee->name, 'reason' => $candidates->isNotEmpty() ? 'Kecocokan file Juni ambigu; perlu konfirmasi' : 'Tidak ada identitas sumber yang terverifikasi'];
                continue;
            }
            $result['records'][] = ['id' => $employee->id, 'name' => $employee->name, 'nip' => $employee->nip, 'employee_status' => $status, 'source' => $source];
        }

        return $result;
    }
}
