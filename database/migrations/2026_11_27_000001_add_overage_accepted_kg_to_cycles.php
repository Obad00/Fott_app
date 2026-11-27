<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * L'accord du client porte sur un MONTANT : overage_accepted_kg = kilos en plus acceptés.
     * Si une correction augmente le dépassement au-delà, la réponse du client est redemandée
     * pour la différence seulement. Reprise : un accord déjà donné vaut pour le dépassement actuel.
     */
    public function up(): void
    {
        Schema::table('cycles', function (Blueprint $table) {
            $table->unsignedSmallInteger('overage_accepted_kg')->default(0)->after('overage_accepted');
        });

        DB::table('cycles')->where('overage_accepted', true)->update(['overage_accepted_kg' => DB::raw('overage_kg')]);
    }

    public function down(): void
    {
        Schema::table('cycles', function (Blueprint $table) {
            $table->dropColumn('overage_accepted_kg');
        });
    }
};
