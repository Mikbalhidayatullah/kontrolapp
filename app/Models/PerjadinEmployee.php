<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

class PerjadinEmployee extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    public const EMPLOYEE_STATUSES = ['PNS', 'PPPK', 'Disetarakan'];

    public const DIVISION_ORDER = [
        'SEKRETARIAT', 'BIDANG PEMBINAAN SMA', 'BIDANG PEMBINAAN SMK',
        'BIDANG PEMBINAAN SLB', 'BIDANG PEMBINAAN KEBUDAYAAN', 'BIDANG PEMBINAAN GTK',
    ];

    public function scopeInDivisionOrder(Builder $query): Builder
    {
        $cases = implode(' ', array_map(fn ($index) => 'WHEN ? THEN '.$index, array_keys(self::DIVISION_ORDER)));

        return $query->orderByRaw("CASE UPPER(TRIM(division_name)) $cases ELSE 6 END", self::DIVISION_ORDER)
            ->orderByRaw('CASE WHEN attendance_order IS NULL THEN 1 ELSE 0 END')
            ->orderBy('attendance_order')->orderBy('id');
    }

    protected function casts(): array
    {
        return ['bank_version' => 'integer', 'bank_confirmed_at' => 'datetime', 'attendance_order' => 'integer'];
    }
}
