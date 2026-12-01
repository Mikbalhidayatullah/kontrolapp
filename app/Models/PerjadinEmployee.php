<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PerjadinEmployee extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['bank_version' => 'integer', 'bank_confirmed_at' => 'datetime'];
    }
}
