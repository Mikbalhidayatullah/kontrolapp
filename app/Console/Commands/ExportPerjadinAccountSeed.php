<?php

namespace App\Console\Commands;

use App\Models\PerjadinEmployee;
use Database\Seeders\PerjadinEmployeeSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;
use ZipArchive;

class ExportPerjadinAccountSeed extends Command
{
    protected $signature = 'perjadin:export-seed-rekening {--output-dir= : Folder baru untuk paket seed privat}';

    protected $description = 'Ekspor daftar rekening lokal menjadi paket seed tanpa menimpa rekening hosting';

    public function handle(): int
    {
        try {
            $directory = $this->option('output-dir') ?: storage_path('app/private/seed-exports/rekening-pegawai-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(4)));
            if (file_exists($directory)) {
                throw new RuntimeException('Folder tujuan sudah ada. Gunakan folder baru agar ekspor lama tidak tertimpa.');
            }
            $rows = PerjadinEmployee::withTrashed()->orderBy('nip')->get(PerjadinEmployeeSeeder::FIELDS)->map(function ($employee): array {
                $row = [];
                foreach (PerjadinEmployeeSeeder::FIELDS as $field) {
                    $row[$field] = $employee->getRawOriginal($field);
                }
                $row['bank_version'] = (int) $row['bank_version'];

                return $row;
            })->all();
            $snapshot = ['schema_version' => 1, 'exported_at' => now()->toIso8601String(), 'record_count' => count($rows), 'employees' => $rows];
            (new PerjadinEmployeeSeeder)->validateSnapshot($snapshot);
            $json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
            File::makeDirectory($directory, 0700, true);
            $jsonPath = $directory.'/perjadin-employees.json';
            if (file_put_contents($jsonPath, $json, LOCK_EX) === false) {
                throw new RuntimeException('Gagal menulis JSON rekening.');
            }
            $zipPath = $directory.'/rekening-pegawai-seed.zip';
            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException('Gagal membuat ZIP seed rekening.');
            }
            try {
                if (! $zip->addFile(database_path('seeders/PerjadinEmployeeSeeder.php'), 'PerjadinEmployeeSeeder.php')
                    || ! $zip->addFromString('perjadin-employees.json', $json)
                    || ! $zip->addFromString('PETUNJUK.txt', $this->instructions())) {
                    throw new RuntimeException('Gagal menambahkan isi paket seed.');
                }
            } finally {
                if (! $zip->close()) {
                    throw new RuntimeException('Gagal menyelesaikan ZIP seed rekening.');
                }
            }
            @chmod($jsonPath, 0600);
            @chmod($zipPath, 0600);
            $this->info('Berhasil mengekspor '.count($rows).' rekening (termasuk arsip).');
            $this->line('Paket: '.$zipPath);
            $this->warn('Data pribadi: jangan unggah ZIP/JSON ke Git atau folder publik hosting.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            // Validation details may contain sensitive account values; print field names only.
            $message = $exception instanceof \Illuminate\Validation\ValidationException
                ? 'Data tidak valid pada: '.implode(', ', array_keys($exception->errors()))
                : $exception->getMessage();
            $this->error($message);

            return self::FAILURE;
        }
    }

    private function instructions(): string
    {
        return <<<'TEXT'
PAKET SEED DAFTAR REKENING PEGAWAI

1. Backup database hosting terlebih dahulu.
2. Pastikan kode aplikasi dan migrasi rekening terbaru sudah terpasang, termasuk
   kolom deleted_at. Jangan gunakan migrate:fresh atau migrate:refresh.
3. Ekstrak paket DI LUAR public_html atau document root web.
4. Tempatkan PerjadinEmployeeSeeder.php ke database/seeders/ aplikasi.
5. Tempatkan perjadin-employees.json di $HOME/private-import/ (di luar public_html).
   Jangan unggah JSON atau ZIP ke folder publik atau Git.
6. Di terminal hosting, masuk folder aplikasi yang BERISI file artisan, kemudian:

   composer dump-autoload
   PERJADIN_EMPLOYEE_SEED_FILE="$HOME/private-import/perjadin-employees.json" php artisan db:seed --class=PerjadinEmployeeSeeder --force

   Sesuaikan lokasi JSON bila folder privat berbeda.
   JANGAN menjalankan db:seed tanpa --class: DatabaseSeeder bukan untuk impor ini.

NIP yang sudah ada (aktif/arsip) dilewati, tidak ditimpa. Aman dijalankan ulang.
Nomor rekening dan NIP tetap teks, sehingga angka nol awal tetap tersimpan.
Nama pemilik rekening terpisah dari nama pegawai. Mengubah nama di Perjadin tidak
mengubah nama pemilik rekening. Identitas dicocokkan berdasarkan NIP; perbedaan
nama tetap mengikuti konfirmasi identitas yang sudah ada pada aplikasi.
Tidak memindahkan ID lokal, akun pengguna, dokumen, transaksi atau data Perjadin.
Tidak otomatis menghubungkan ulang data Perjadin lama di hosting.
Setiap rekening baru tercatat dalam riwayat perubahan dengan aktor Seed rekening lokal.
Setelah berhasil, hapus berkas impor dari hosting atau simpan di cadangan privat.
TEXT;
    }
}
