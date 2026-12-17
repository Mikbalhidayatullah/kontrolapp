<?php

namespace App\Console\Commands;

use App\Models\PerjadinEmployee;
use App\Models\PerjadinEntry;
use App\Services\PerjadinNipCorrection;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Throwable;

class CorrectPerjadinEmployeeNips extends Command
{
    protected $signature = 'perjadin:koreksi-nip {file : JSON privat hasil pembacaan daftar hadir} {--confirmed : Gunakan ID yang telah dikonfirmasi operator} {--apply : Simpan koreksi; tanpa opsi ini hanya pratinjau}';

    protected $description = 'Koreksi NIP berdasarkan nama unik yang cocok, tanpa mengubah rekening atau menambah pegawai';

    public function handle(PerjadinNipCorrection $service): int
    {
        try {
            $source = json_decode(file_get_contents($this->argument('file')), true, flags: JSON_THROW_ON_ERROR);
            Validator::make($source, [
                'schema_version' => 'required|in:1', 'records' => 'required|array',
                'records.*.name' => 'required|string', 'records.*.nip' => ['required', 'string', 'regex:/^[0-9]{18}$/D'],
            ])->validate();
            if ($this->option('confirmed')) {
                Validator::make($source, [
                    'records.*.id' => 'required|integer|min:1', 'records.*.old_nip' => 'required|string',
                    'records.*.confirmed' => 'required|boolean',
                ])->validate();
            }
            $plan = $this->option('confirmed') ? $service->planConfirmed($source['records']) : $service->plan($source['records']);
            $prefix = 'private/nip-corrections/'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3));
            $disk = Storage::build(['driver' => 'local', 'root' => storage_path('app'), 'throw' => true]);
            $disk->put($prefix.'-report.json', json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $this->info('Cocok untuk koreksi: '.count($plan['updates']).'; sudah sesuai: '.count($plan['unchanged']).'; perlu pemeriksaan: '.count($plan['skipped']).'.');
            $this->line('Laporan privat: '.$disk->path($prefix.'-report.json'));
            if ($this->option('apply')) {
                $ids = array_column($plan['updates'], 'id');
                $backup = [
                    'source_sha256' => hash_file('sha256', $this->argument('file')),
                    'employees' => PerjadinEmployee::whereIn('id', $ids)->get()->toArray(),
                    'entries' => PerjadinEntry::whereIn('employee_id', $ids)->get(['id', 'employee_id', 'employee_nip'])->toArray(),
                ];
                $disk->put($prefix.'-backup.json', json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
                $this->info('Tersimpan: '.$service->apply($plan['updates']).' koreksi NIP. Nomor rekening, bank, dan nama tidak diubah.');
                $this->line('Cadangan privat: '.$disk->path($prefix.'-backup.json'));
            } else {
                $this->comment('Pratinjau saja. Tambahkan --apply untuk menyimpan.');
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
