<?php

namespace App\Http\Controllers\Office;

use App\Enums\ActorType;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** /coord/journal — journal des actions, filtrable par objet, acteur et date. Administrateur et Coordinateur. */
class JournalController extends Controller
{
    public const SUBJECTS = [
        'client' => 'Client', 'subscription' => 'Abonnement', 'payment' => 'Paiement', 'cycle' => 'Passage',
        'incident' => 'Problème', 'livreur' => 'Livreur', 'staff' => 'Équipe', 'plan' => 'Formule',
        'quartier' => 'Quartier', 'laundry' => 'Blanchisserie', 'partner' => 'Partenaire', 'closed_day' => 'Jour sans collecte', 'aucun' => 'Réglages (sans objet)',
    ];

    public function index(Request $request): View
    {
        $request->validate([
            'objet' => ['nullable', Rule::in(array_keys(self::SUBJECTS))],
            'acteur' => ['nullable', 'regex:/^(client|livreur|systeme|staff(:\d+)?)$/'],
            'du' => ['nullable', 'date_format:Y-m-d'],
            'au' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $objet = $request->input('objet');
        $acteur = $request->input('acteur');

        $logs = AuditLog::query()
            ->when($objet === 'aucun', fn ($q) => $q->whereNull('subject_type'))
            ->when($objet && $objet !== 'aucun', fn ($q) => $q->where('subject_type', $objet))
            ->when($acteur, function ($q) use ($acteur) {
                [$type, $id] = array_pad(explode(':', $acteur), 2, null);
                $q->where('actor_type', ActorType::from($type));
                if ($id) {
                    $q->where('actor_id', (int) $id);
                }
            })
            ->when($request->filled('du'), fn ($q) => $q->where('created_at', '>=', $request->input('du').' 00:00:00'))
            ->when($request->filled('au'), fn ($q) => $q->where('created_at', '<=', $request->input('au').' 23:59:59'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(50)->withQueryString();

        return view('office.journal', ['logs' => $logs, 'team' => Staff::orderBy('name')->get(), 'filters' => $request->only(['objet', 'acteur', 'du', 'au'])]);
    }
}
