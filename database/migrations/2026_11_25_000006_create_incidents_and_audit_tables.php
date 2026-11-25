<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cycle_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('category', 30)->index(); // App\Enums\IncidentCategory
            $table->text('description')->nullable();
            $table->string('reported_by_type', 10); // App\Enums\ActorType
            $table->unsignedBigInteger('reported_by_id')->nullable();
            $table->string('status', 10)->default('ouvert')->index(); // App\Enums\IncidentStatus
            $table->text('resolution')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        // Journal : une ligne par action sensible, jamais modifiée.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('action', 60)->index();
            $table->string('actor_type', 10); // App\Enums\ActorType
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->text('reason')->nullable(); // motif, obligatoire pour toute correction manuelle
            $table->nullableMorphs('subject'); // objet concerné (alias de la morph map)
            $table->json('data')->nullable(); // avant / après
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['actor_type', 'actor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('incidents');
    }
};
