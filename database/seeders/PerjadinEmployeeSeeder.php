<?php

namespace Database\Seeders;

use App\Models\PerjadinEmployee;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PerjadinEmployeeSeeder extends Seeder
{
    public const FIELDS = [
        'nip', 'name', 'institution', 'bank_account_name', 'bank_account_number',
        'bank_name', 'bank_version', 'bank_confirmed_at', 'source', 'deleted_at',
        'division_name', 'position_name',
        'attendance_order',
        'employee_status',
    ];

    public function validateSnapshot(array $snapshot): array
    {
        Validator::make($snapshot, [
            'schema_version' => ['required', 'integer', 'in:1'],
            'exported_at' => ['required', 'date'],
            'record_count' => ['required', 'integer', 'min:0'],
            'employees' => ['present', 'array', 'list'],
            'employees.*' => ['required', 'array:'.implode(',', self::FIELDS)],
            'employees.*.nip' => ['required', 'string', 'regex:/^[0-9]{18}$/D', 'distinct:strict'],
            'employees.*.name' => ['required', 'string', 'max:255'],
            'employees.*.institution' => ['nullable', 'string', 'max:255'],
            'employees.*.division_name' => ['nullable', 'string', 'max:255'],
            'employees.*.position_name' => ['nullable', 'string', 'max:255'],
            'employees.*.attendance_order' => ['nullable', 'integer', 'min:0'],
            'employees.*.employee_status' => ['nullable', \Illuminate\Validation\Rule::in(PerjadinEmployee::EMPLOYEE_STATUSES)],
            'employees.*.bank_account_name' => ['nullable', 'string', 'max:255'],
            'employees.*.bank_account_number' => ['nullable', 'string', 'regex:/^[0-9]{6,34}$/D'],
            'employees.*.bank_name' => ['nullable', 'string', 'max:100'],
            'employees.*.bank_version' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'employees.*.bank_confirmed_at' => ['nullable', 'date'],
            'employees.*.source' => ['nullable', 'string', 'max:255'],
            'employees.*.deleted_at' => ['nullable', 'date'],
        ])->validate();

        if ((int) $snapshot['record_count'] !== count($snapshot['employees'])) {
            throw ValidationException::withMessages(['record_count' => 'Jumlah rekening tidak sesuai isi file. Impor dibatalkan.']);
        }

        return $snapshot['employees'];
    }

    public function run(): void
    {
        $file = getenv('PERJADIN_EMPLOYEE_SEED_FILE') ?: storage_path('app/private/seeds/perjadin-employees.json');
        if (! is_file($file) || ! is_readable($file)) {
            throw new RuntimeException('File seed rekening tidak ditemukan atau tidak dapat dibaca. Atur PERJADIN_EMPLOYEE_SEED_FILE ke file JSON privat.');
        }
        $snapshot = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($snapshot)) {
            throw new RuntimeException('Format file seed rekening tidak valid.');
        }
        $rows = $this->validateSnapshot($snapshot);
        $created = DB::transaction(function () use ($rows): int {
            $created = 0;
            foreach ($rows as $row) {
                // Existing hosting records, including archived accounts, always win.
                $employee = PerjadinEmployee::withTrashed()->firstOrCreate(['nip' => $row['nip']], $row);
                if (! $employee->wasRecentlyCreated) {
                    continue;
                }
                DB::table('perjadin_employee_bank_changes')->insert([
                    'employee_id' => $employee->id, 'actor_id' => null, 'actor_name' => 'Seed rekening lokal',
                    'before' => json_encode([], JSON_THROW_ON_ERROR),
                    'after' => json_encode($employee->only(self::FIELDS), JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
                $created++;
            }

            return $created;
        }, 3);

        $this->command?->info('Rekening ditambahkan: '.$created.'. Dilewati (NIP sudah ada): '.(count($rows) - $created).'.');
    }
}
