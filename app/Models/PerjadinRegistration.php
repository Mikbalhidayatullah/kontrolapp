<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PerjadinRegistration extends Model
{
    public const PROOFS = [
        'st' => 'Surat Tugas (ST)', 'spd' => 'SPD', 'visum' => 'Lembar Visum',
        'ticket' => 'Tiket', 'boarding_pass' => 'Boarding Pass',
        'local_transport' => 'Transportasi Lokal', 'hotel' => 'Bill Hotel',
        'report' => 'Laporan Perjadin', 'documentation' => 'Dokumentasi',
    ];
    public const CHECK_STATES = ['present' => 'Ada', 'missing' => 'Tidak Ada', 'not_applicable' => 'Tidak Berlaku'];
    public const STATUSES = ['returned' => 'Belum Lengkap / Dikembalikan', 'ready' => 'Lengkap / Siap Diproses', 'handed_over' => 'Sudah Diserahkan ke Bendahara'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['checklist' => 'array', 'received_on' => 'date', 'handed_over_at' => 'datetime', 'revision' => 'integer'];
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PerjadinRegistrationRevision::class, 'registration_id');
    }
}
