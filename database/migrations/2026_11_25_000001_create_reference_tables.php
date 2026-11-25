<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Données de référence gérées dans les Réglages : quartiers, blanchisseries, formules, jours fermés, réglages.
    public function up(): void
    {
        Schema::create('quartiers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->boolean('served')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('laundries', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('phone', 12)->nullable();
            $table->string('address', 200)->nullable();
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->unsignedSmallInteger('quota_kg');
            $table->unsignedTinyInteger('cycles_included');
            $table->unsignedInteger('monthly_price'); // FCFA, entier
            $table->unsignedInteger('annual_price');  // FCFA, entier
            $table->boolean('on_sale')->default(true)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('closed_days', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('reason', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->text('value')->nullable();
            $table->string('type', 10); // App\Enums\SettingType
            $table->string('label', 120)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('closed_days');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('laundries');
        Schema::dropIfExists('quartiers');
    }
};
