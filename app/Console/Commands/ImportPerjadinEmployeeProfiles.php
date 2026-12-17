<?php

namespace App\Console\Commands;

use App\Models\PerjadinEmployee;
use App\Services\PerjadinEmployeeProfileImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Throwable;

class ImportPerjadinEmployeeProfiles extends Command
{
    protected $signature = 'perjadin:import-profil {file : JSON privat bidang dan jabatan pegawai terverifikasi} {--apply : Simpan perubahan; default pratinjau}';

    protected $description = 'Perbarui nama dan profil pegawai terverifikasi tanpa mengubah Perjadin atau rekening bank';

    public function handle(PerjadinEmployeeProfileImport $service): int
    {
        try {
            $source = json_decode(file_get_contents($this->argument('file')), true, flags: JSON_THROW_ON_ERROR);
            Validator::make($source, [
                'schema_version' => 'required|in:1', 'records' => 'required|array',
                'records.*.id' => 'required|integer|min:1', 'records.*.name' => 'required|string|max:255',
                'records.*.nip' => ['required', 'string', 'regex:/^[0-9]{18}$/D'],
                'records.*.division_name' => 'nullable|string|max:255', 'records.*.position_name' => 'nullable|string|max:255',
                'records.*.attendance_order' => 'nullable|integer|min:0',
                'records.*.employee_status' => ['nullable', \Illuminate\Validation\Rule::in(PerjadinEmployee::EMPLOYEE_STATUSES)],
                'records.*.display_name' => 'nullable|string|max:255',
            ])->validate();
            $plan = $service->plan($source['records']);
            $prefix = 'private/profile-imports/'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3));
            $disk = Storage::build(['driver' => 'local', 'root' => storage_path('app'), 'throw' => true]);
            $disk->put($prefix.'-report.json', json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $this->info('Perubahan profil: '.count($plan['updates']).'; tetap: '.count($plan['unchanged']).'; dilewati: '.count($plan['skipped']).'.');
            $this->line('Laporan privat: '.$disk->path($prefix.'-report.json'));
            if ($this->option('apply')) {
                $backup = ['source_sha256' => hash_file('sha256', $this->argument('file')), 'employees' => PerjadinEmployee::whereIn('id', array_column($plan['updates'], 'id'))->get()->toArray()];
                $disk->put($prefix.'-backup.json', json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
                $this->info('Tersimpan: '.$service->apply($plan['updates']).' profil. Data Perjadin dan rekening tidak diubah.');
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
