<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * LOT 2b.
     * - weighed_kg : poids réellement pesé. weight_kg reste le poids RETENU dans le forfait
     *   (différent seulement quand le client refuse le dépassement et qu'on lave « seulement le forfait »).
     * - passage_kept : un passage annulé APRÈS récupération continue de compter dans la période,
     *   sauf si le bureau coche « Rendre le passage au client ». Faux par défaut (annulation = passage rendu).
     */
    public function up(): void
    {
        Schema::table('cycles', function (Blueprint $table) {
            $table->unsignedSmallInteger('weighed_kg')->nullable()->after('weight_kg');
            $table->boolean('passage_kept')->default(false)->after('cancel_reason');
        });
    }

    public function down(): void
    {
        Schema::table('cycles', function (Blueprint $table) {
            $table->dropColumn(['weighed_kg', 'passage_kept']);
        });
    }
};
