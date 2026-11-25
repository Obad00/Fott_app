<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Les trois types de personnes. Téléphones normalisés « 221XXXXXXXXX » (12 caractères).
    public function up(): void
    {
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('phone', 12)->unique();
            $table->string('password');
            $table->string('role', 20)->index(); // App\Enums\StaffRole
            $table->boolean('active')->default(true);
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('phone', 12)->unique();
            $table->foreignId('quartier_id')->constrained('quartiers')->restrictOnDelete();
            $table->string('address', 200); // adresse et repère
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->rememberToken(); // « se souvenir de ce téléphone »
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        // V1 : créés par le bureau, sans connexion. V2 : candidature et connexion (remember_token déjà là).
        Schema::create('couriers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('phone', 12)->unique();
            $table->foreignId('quartier_id')->nullable()->constrained('quartiers')->nullOnDelete();
            $table->string('transport', 10); // App\Enums\Transport
            $table->string('status', 12)->default('en_attente')->index(); // App\Enums\CourierStatus
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('login_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 12);
            $table->string('code_hash');
            // V1 sans WhatsApp : le bureau lit le code (chiffré) pour le dicter au client. V2 : reste null.
            $table->text('code_encrypted')->nullable();
            $table->timestamp('expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('used_at')->nullable();
            $table->string('requested_ip', 45)->nullable();
            $table->timestamps();
            $table->index(['phone', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_codes');
        Schema::dropIfExists('couriers');
        Schema::dropIfExists('clients');
        Schema::dropIfExists('staff');
    }
};
