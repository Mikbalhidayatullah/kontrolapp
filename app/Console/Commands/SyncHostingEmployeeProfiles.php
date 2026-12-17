<?php

namespace App\Console\Commands;

use App\Services\HostingEmployeeRemap;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

class SyncHostingEmployeeProfiles extends Command
{
    protected $signature = 'perjadin:sync-profil-hosting {file : Paket pemetaan JSON versi 2} {--output-dir= : Folder privat laporan dan cadangan} {--apply : Simpan semua koreksi jika tidak ada konflik}';

    protected $description = 'Sinkron profil berdasar snapshot hosting tanpa ID lokal dan tanpa menulis data rekening';

    public function handle(HostingEmployeeRemap $service): int
    {
        try {
            $file = $this->argument('file');
            if (! is_file($file) || ! is_readable($file)) {
                throw new RuntimeException('Paket JSON tidak ditemukan atau tidak dapat dibaca.');
            }
            $package = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            $plan = $service->plan($package);
            $directory = $this->option('output-dir');
            if (! $directory) {
                throw new RuntimeException('Isi --output-dir dengan folder privat di luar public_html.');
            }
            if (! is_dir($directory)) {
                File::makeDirectory($directory, 0700, true);
            }
            $resolved = realpath($directory);
            if (! $resolved || preg_match('~(?:^|[\\\\/])(?:public_html|public)(?:[\\\\/]|$)~i', $resolved)) {
                throw new RuntimeException('Folder laporan/cadangan harus di luar public_html dan public.');
            }
            $prefix = $resolved.'/'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3));
            $write = function (string $path, array $data): void {
                if (file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), LOCK_EX) === false) {
                    throw new RuntimeException('Gagal menulis laporan/cadangan privat.');
                }
                @chmod($path, 0600);
            };
            $write($prefix.'-report.json', $plan);
            $this->info('Siap diperbarui: '.count($plan['updates']).'; sudah sesuai: '.count($plan['unchanged']).'; konflik: '.count($plan['conflicts']).'.');
            $this->line('Laporan: '.$prefix.'-report.json');
            if ($this->option('apply')) {
                $result = $service->apply($package, fn ($backup) => $write($prefix.'-backup.json', ['package_sha256' => hash_file('sha256', $file), ...$backup]));
                $this->info('Tersimpan: '.$result['updated'].' profil. Nama pemilik rekening, nomor rekening, dan bank tetap.');
                $this->line('NIP Perjadin yang sudah terhubung diselaraskan: '.$result['linked_nips_updated'].'.');
                if ($result['updated']) {
                    $this->line('Cadangan: '.$prefix.'-backup.json');
                }
            } else {
                $this->comment('Pratinjau saja. Gunakan --apply hanya jika konflik 0 dan laporan sesuai.');
            }

            return $plan['conflicts'] === [] ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
