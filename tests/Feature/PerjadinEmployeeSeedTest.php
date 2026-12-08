<?php

namespace Tests\Feature;

use App\Models\PerjadinEmployee;
use Database\Seeders\PerjadinEmployeeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

class PerjadinEmployeeSeedTest extends TestCase
{
    use RefreshDatabase;

    private array $files = [];
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        foreach (array_reverse($this->directories) as $directory) {
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
        parent::tearDown();
    }

    private function employee(array $overrides = []): array
    {
        return array_replace([
            'nip' => '199001012020011001', 'name' => 'Nama Pegawai, SE',
            'institution' => 'Dinas Contoh', 'bank_account_name' => 'NAMA PEMILIK TETAP',
            'bank_account_number' => '000123456789', 'bank_name' => 'BPD MALUKU',
            'bank_version' => 2, 'bank_confirmed_at' => '2026-12-01 09:00:00',
            'source' => 'manual', 'deleted_at' => null,
        ], $overrides);
    }

    private function import(array $rows, array $overrides = []): void
    {
        $file = tempnam(sys_get_temp_dir(), 'rekening-seed-');
        $this->files[] = $file;
        file_put_contents($file, json_encode(array_replace([
            'schema_version' => 1, 'exported_at' => now()->toIso8601String(),
            'record_count' => count($rows), 'employees' => $rows,
        ], $overrides), JSON_THROW_ON_ERROR));
        $previous = getenv('PERJADIN_EMPLOYEE_SEED_FILE');
        putenv('PERJADIN_EMPLOYEE_SEED_FILE='.$file);
        try {
            $this->seed(PerjadinEmployeeSeeder::class);
        } finally {
            putenv($previous === false ? 'PERJADIN_EMPLOYEE_SEED_FILE' : 'PERJADIN_EMPLOYEE_SEED_FILE='.$previous);
        }
    }

    public function test_import_preserves_bank_owner_leading_zeros_and_is_idempotent(): void
    {
        $rows = [$this->employee(), $this->employee(['nip' => '199001012020011002', 'deleted_at' => '2026-12-02 09:00:00'])];
        $this->import($rows);
        $this->import($rows);
        $this->assertSame(2, PerjadinEmployee::withTrashed()->count());
        $employee = PerjadinEmployee::first();
        $this->assertSame('000123456789', $employee->bank_account_number);
        $this->assertSame('NAMA PEMILIK TETAP', $employee->bank_account_name);
        $this->assertSame('Nama Pegawai, SE', $employee->name);
        $this->assertSame(2, $employee->bank_version);
        $this->assertSame(1, PerjadinEmployee::onlyTrashed()->count());
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 2);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('perjadin_entries', 0);
    }

    public function test_existing_active_and_archived_hosting_accounts_are_never_overwritten(): void
    {
        foreach ([null, '2026-12-02 09:00:00'] as $index => $deletedAt) {
            $row = $this->employee(['nip' => '19900101202001100'.($index + 1), 'deleted_at' => $deletedAt]);
            PerjadinEmployee::create($row);
            $this->import([array_replace($row, ['name' => 'Nama Lokal', 'bank_account_name' => 'JANGAN TIMPA', 'bank_account_number' => '99999999', 'deleted_at' => null])]);
        }
        $this->assertSame(2, PerjadinEmployee::withTrashed()->where('bank_account_name', 'NAMA PEMILIK TETAP')->count());
        $this->assertSame(1, PerjadinEmployee::onlyTrashed()->count());
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 0);
    }

    public function test_invalid_second_row_prevents_all_imports(): void
    {
        try {
            $this->import([$this->employee(), $this->employee(['nip' => 'invalid'])]);
            $this->fail('Snapshot tidak valid harus ditolak.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('perjadin_employees', 0);
        }
    }

    public function test_duplicate_nip_wrong_count_and_injected_id_are_rejected(): void
    {
        foreach ([
            [[$this->employee(), $this->employee()], []],
            [[$this->employee()], ['record_count' => 3]],
            [[$this->employee(['id' => 25])], []],
        ] as [$rows, $overrides]) {
            try {
                $this->import($rows, $overrides);
                $this->fail('Snapshot tidak valid harus ditolak.');
            } catch (ValidationException) {
                $this->assertDatabaseCount('perjadin_employees', 0);
            }
        }
    }

    public function test_export_creates_private_portable_package_without_database_ids(): void
    {
        PerjadinEmployee::create($this->employee());
        PerjadinEmployee::create($this->employee(['nip' => '199001012020011002', 'deleted_at' => '2026-12-02 09:00:00']));
        $directory = sys_get_temp_dir().'/rekening-export-'.bin2hex(random_bytes(8));
        $this->directories[] = $directory;
        $this->files[] = $directory.'/perjadin-employees.json';
        $this->files[] = $directory.'/rekening-pegawai-seed.zip';
        $this->artisan('perjadin:export-seed-rekening', ['--output-dir' => $directory])->assertSuccessful();
        $snapshot = json_decode(file_get_contents($directory.'/perjadin-employees.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(2, $snapshot['record_count']);
        $this->assertSame('000123456789', $snapshot['employees'][0]['bank_account_number']);
        $this->assertArrayNotHasKey('id', $snapshot['employees'][0]);
        $this->assertArrayNotHasKey('actor_id', $snapshot['employees'][0]);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($directory.'/rekening-pegawai-seed.zip'));
        $this->assertSame(3, $zip->numFiles);
        $this->assertSame(file_get_contents($directory.'/perjadin-employees.json'), $zip->getFromName('perjadin-employees.json'));
        $this->assertStringContainsString('class PerjadinEmployeeSeeder', $zip->getFromName('PerjadinEmployeeSeeder.php'));
        $this->assertStringContainsString('--class=PerjadinEmployeeSeeder --force', $zip->getFromName('PETUNJUK.txt'));
        $zip->close();
    }

    public function test_missing_or_malformed_snapshot_fails_without_writes(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'rekening-invalid-');
        $this->files[] = $file;
        file_put_contents($file, '{broken json');
        $previous = getenv('PERJADIN_EMPLOYEE_SEED_FILE');
        try {
            foreach ([$file, $file.'-missing'] as $path) {
                putenv('PERJADIN_EMPLOYEE_SEED_FILE='.$path);
                try {
                    (new PerjadinEmployeeSeeder)->run();
                    $this->fail('File hilang atau rusak harus ditolak.');
                } catch (\JsonException|\RuntimeException) {
                    $this->assertDatabaseCount('perjadin_employees', 0);
                    $this->assertDatabaseCount('perjadin_employee_bank_changes', 0);
                }
            }
        } finally {
            putenv($previous === false ? 'PERJADIN_EMPLOYEE_SEED_FILE' : 'PERJADIN_EMPLOYEE_SEED_FILE='.$previous);
        }
    }

    public function test_identity_without_bank_details_remains_blank(): void
    {
        $this->import([$this->employee([
            'bank_account_name' => null, 'bank_account_number' => null, 'bank_name' => null,
            'bank_version' => 0, 'bank_confirmed_at' => null,
        ])]);
        $employee = PerjadinEmployee::first();
        $this->assertNull($employee->bank_account_name);
        $this->assertNull($employee->bank_account_number);
        $this->assertNull($employee->bank_name);
        $this->assertNull($employee->bank_confirmed_at);
    }
}
