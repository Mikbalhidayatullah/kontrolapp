<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perjadin_employees', function (Blueprint $table) {
            $table->id();
            $table->string('nip', 18)->unique();
            $table->string('name');
            $table->string('institution')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->string('bank_account_number', 34)->nullable();
            $table->string('bank_name', 100)->nullable();
            $table->unsignedInteger('bank_version')->default(0);
            $table->timestamp('bank_confirmed_at')->nullable();
            $table->string('source')->nullable();
            $table->timestamps();
        });
        Schema::table('perjadin_entries', function (Blueprint $table) {
            $table->foreignId('employee_id')->nullable()->constrained('perjadin_employees')->restrictOnDelete();
            $table->string('employee_nip', 18)->nullable()->index();
        });
        Schema::create('perjadin_employee_bank_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('perjadin_employees')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->json('before');
            $table->json('after');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perjadin_employee_bank_changes');
        Schema::table('perjadin_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employee_id');
            $table->dropColumn('employee_nip');
        });
        Schema::dropIfExists('perjadin_employees');
    }
};
