<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Un « passage » : collecte, blanchisserie, retour. Poids en kilos entiers.
    public function up(): void
    {
        Schema::create('cycles', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 9)->unique(); // CY-XXXXXX
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id')->constrained()->restrictOnDelete();
            $table->date('pickup_date');
            $table->string('slot', 12); // App\Enums\Slot
            $table->foreignId('courier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('laundry_id')->nullable()->constrained()->nullOnDelete();

            $table->unsignedSmallInteger('weight_kg')->nullable();
            $table->unsignedSmallInteger('overage_kg')->default(0);
            $table->unsignedInteger('overage_price_per_kg')->nullable(); // figé au moment de la pesée
            $table->boolean('overage_accepted')->nullable(); // accord du client
            $table->timestamp('overage_accepted_at')->nullable();

            $table->string('step', 15)->default('planifie'); // App\Enums\CycleStep
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('at_laundry_at')->nullable();
            $table->timestamp('out_for_delivery_at')->nullable();
            $table->timestamp('dropped_off_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 200)->nullable();

            $table->string('call_result', 15)->nullable(); // App\Enums\CallResult
            $table->timestamp('called_at')->nullable();
            $table->foreignId('called_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->index('step');
            $table->index(['pickup_date', 'slot']);
            $table->index(['client_id', 'step']);
            $table->index(['subscription_id', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cycles');
    }
};
