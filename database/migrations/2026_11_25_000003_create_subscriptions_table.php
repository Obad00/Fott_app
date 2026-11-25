<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 9)->unique(); // AB-XXXXXX
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('periodicity', 10); // App\Enums\Periodicity
            // Figés à la souscription : un abonnement payé garde son prix et son forfait.
            $table->unsignedInteger('price');
            $table->unsignedSmallInteger('quota_kg');
            $table->unsignedTinyInteger('cycles_included');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable(); // « payé jusqu'au »
            $table->string('status', 12)->default('a_payer'); // App\Enums\SubscriptionStatus
            $table->string('preferred_method', 15)->nullable(); // App\Enums\PaymentMethod
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('ends_on');
            $table->index(['client_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
