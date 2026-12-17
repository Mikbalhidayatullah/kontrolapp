<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('perjadin_employees', function (Blueprint $table) {
            $table->string('division_name')->nullable();
            $table->string('position_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('perjadin_employees', fn (Blueprint $table) => $table->dropColumn(['division_name', 'position_name']));
    }
};
