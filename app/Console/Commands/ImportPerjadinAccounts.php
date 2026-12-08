<?php

namespace App\Console\Commands;

use App\Models\PerjadinEmployee;
use App\Services\PerjadinAccountWorkbookReader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ImportPerjadinAccounts extends Command
{
    protected $signature = 'perjadin:import-rekening {file : File XLSX daftar rekening} {--dry-run : Periksa tanpa menyimpan}';

    protected $description = 'Impor pegawai dan rekening; lewati NIP numerik/tidak akurat dan jangan timpa data tersimpan';

    public function handle(PerjadinAccountWorkbookReader $reader): int
    {
        try {
            $rows = $reader->read($this->argument('file'));
            $counts = ['imported' => 0, 'skipped_nip' => 0, 'existing' => 0];
            $seenNips = [];
            $seenAccounts = [];
            foreach ($rows as $row) {
                if (! $row['nip_is_text'] || ! preg_match('/^\d{18}$/D', $row['nip'])) {
                    $counts['skipped_nip']++;

                    continue;
                }
                if (! $row['account_is_safe'] || ! preg_match('/^\d{6,34}$/D', $row['bank_account_number']) || $row['bank_name'] === '') {
                    throw new \RuntimeException('Rekening tidak valid pada '.$row['sheet'].' baris '.$row['row'].'. Impor dibatalkan.');
                }
                if (isset($seenNips[$row['nip']]) || isset($seenAccounts[$row['bank_account_number']])) {
                    throw new \RuntimeException('Duplikasi NIP/rekening pada '.$row['sheet'].' baris '.$row['row'].'. Impor dibatalkan.');
                }
                $seenNips[$row['nip']] = true;
                $seenAccounts[$row['bank_account_number']] = true;
            }
            DB::transaction(function () use ($rows, &$counts): void {
                foreach ($rows as $row) {
                    if (! $row['nip_is_text'] || ! preg_match('/^\d{18}$/D', $row['nip'])) {
                        continue;
                    }
                    if (PerjadinEmployee::withTrashed()->where('nip', $row['nip'])->exists()) {
                        $counts['existing']++;

                        continue;
                    }
                    if (PerjadinEmployee::withTrashed()->where('bank_account_number', $row['bank_account_number'])->exists()) {
                        throw new \RuntimeException('Rekening sudah tercatat untuk NIP lain pada '.$row['sheet'].' baris '.$row['row'].'.');
                    }
                    if (! $this->option('dry-run')) {
                        PerjadinEmployee::create(['nip' => $row['nip'], 'name' => $row['name'], 'institution' => 'Dinas Pendidikan dan Kebudayaan', 'bank_account_name' => $row['name'], 'bank_account_number' => $row['bank_account_number'], 'bank_name' => $row['bank_name'], 'source' => 'excel:'.$row['sheet'].':'.$row['row']]);
                    }
                    $counts['imported']++;
                }
            });
            $this->info(($this->option('dry-run') ? 'Pratinjau' : 'Impor selesai').': '.$counts['imported'].' baru; '.$counts['skipped_nip'].' NIP dilewati; '.$counts['existing'].' sudah ada. Tidak ada Perjadin yang dihubungkan otomatis.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
