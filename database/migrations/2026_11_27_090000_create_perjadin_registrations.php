<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perjadin_registration_counters', function (Blueprint $table) {
            $table->unsignedInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
        Schema::create('perjadin_registrations', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('year');
            $table->unsignedInteger('sequence');
            $table->string('number')->unique();
            $table->string('description', 1000);
            $table->string('division', 150);
            $table->string('destination', 200);
            $table->string('deliverer_name', 200);
            $table->date('received_on');
            $table->foreignId('receiver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('receiver_name');
            $table->json('checklist');
            $table->text('notes')->nullable();
            $table->string('status', 30)->index();
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handed_over_at')->nullable();
            $table->string('handed_over_by_name')->nullable();
            $table->timestamps();
            $table->unique(['year', 'sequence']);
        });
        Schema::create('perjadin_registration_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')->constrained('perjadin_registrations')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->string('event', 30);
            $table->json('snapshot');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->timestamp('created_at');
            $table->unique(['registration_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perjadin_registration_revisions');
        Schema::dropIfExists('perjadin_registrations');
        Schema::dropIfExists('perjadin_registration_counters');
    }
};
