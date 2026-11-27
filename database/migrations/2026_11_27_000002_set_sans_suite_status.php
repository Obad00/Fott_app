<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Nouveau statut d'abonnement « sans_suite » (inscrit classé sans suite), distinct de « resilie ».
     * La colonne status est un texte : pas de changement de schéma. Reprise des données : les abonnements
     * passés à « resilie » par l'action « Classé sans suite » (journal) prennent le nouveau statut.
     */
    public function up(): void
    {
        $ids = DB::table('audit_logs')->where('action', 'Classé sans suite')->where('subject_type', 'subscription')->pluck('subject_id');
        DB::table('subscriptions')->whereIn('id', $ids)->where('status', 'resilie')->update(['status' => 'sans_suite']);
    }

    public function down(): void
    {
        DB::table('subscriptions')->where('status', 'sans_suite')->update(['status' => 'resilie']);
    }
};
