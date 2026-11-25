<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 9)->unique(); // PA-XXXXXX
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('cycle_id')->nullable()->constrained()->restrictOnDelete(); // dépassement
            $table->string('type', 12); // App\Enums\PaymentType
            $table->unsignedInteger('amount'); // FCFA, entier
            $table->string('method', 15)->nullable(); // App\Enums\PaymentMethod (null tant qu'un dépassement n'est pas payé)
            $table->string('transaction_ref', 80)->nullable();
            $table->string('status', 10); // App\Enums\PaymentStatus
            $table->foreignId('verified_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('declared_at')->nullable(); // V2 : « J'ai payé »
            $table->timestamp('paid_at')->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index(['type', 'status']);
            $table->index('paid_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
