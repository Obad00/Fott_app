<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Une ligne par créneau réservé (date + matin/après-midi). Elle sert de verrou :
     * RequestPickup la lit avec lockForUpdate avant de compter les collectes du créneau,
     * pour que deux réservations simultanées ne dépassent pas « slot_capacity ».
     */
    public function up(): void
    {
        Schema::create('pickup_slots', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('slot', 12); // App\Enums\Slot
            $table->timestamps();
            $table->unique(['date', 'slot']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pickup_slots');
    }
};
