<?php

namespace App\Actions;

use App\Enums\CycleStep;
use App\Enums\Slot;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Cycle;
use App\Models\Subscription;
use App\Support\PickupSlots;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Demander une collecte. Règles : abonnement actif, une seule collecte « prévue » à la fois,
 * créneau proposé (voir PickupSlots) et un passage restant sur la période de forfait du jour choisi.
 *
 * Concurrence (vérifiée sur MySQL par RequestPickupConcurrencyTest) :
 * - deux demandes du même client (double clic, deux onglets) : le verrou sur l'abonnement les fait
 *   passer l'une après l'autre ; la seconde voit la collecte prévue de la première et est refusée ;
 * - deux clients sur le même créneau : le verrou sur la ligne pickup_slots les sérialise ;
 *   « slot_capacity » ne peut pas être dépassé.
 *
 * ORDRE DES VERROUS, À GARDER PARTOUT : 1) abonnement, 2) créneau. Deux transactions qui prendraient
 * ces verrous dans l'ordre inverse pourraient s'attendre mutuellement (interblocage MySQL).
 */
class RequestPickup
{
    /** Uniquement pour le test de concurrence (pause entre le comptage et l'insertion). Toujours null ailleurs. */
    public static ?Closure $afterCapacityCheck = null;

    public function __construct(private PickupSlots $slots) {}

    public function handle(Client $client, CarbonInterface $date, Slot $slot): Cycle
    {
        $day = $date->toDateString();

        // La ligne du créneau est créée AVANT la transaction, dans une instruction autonome.
        // INSERT IGNORE + index unique (date, slot) : si deux processus la créent en même temps,
        // l'un l'insère, l'autre est ignoré sans erreur. (Dans la transaction, cet INSERT garderait
        // un verrou partagé sur la clé : deux réservations se bloqueraient au FOR UPDATE → deadlock.)
        DB::table('pickup_slots')->insertOrIgnore([
            'date' => $day, 'slot' => $slot->value, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::transaction(function () use ($client, $date, $slot, $day) {
            // ⚠ Les deux verrous ci-dessous doivent rester les PREMIÈRES lectures de la transaction.
            // En REPEATABLE READ (défaut MySQL), le premier SELECT ordinaire fige la vue des données :
            // s'il passait avant l'attente d'un verrou, les comptages qui suivent reliraient un état
            // périmé et ne verraient pas les réservations validées entre-temps (sur-réservation).

            // Verrou 1 : l'abonnement. Un même client ne réserve pas deux fois en parallèle.
            $subscription = Subscription::where('client_id', $client->id)
                ->where('status', SubscriptionStatus::Active)
                ->latest('id')
                ->lockForUpdate()
                ->first()
                ?? throw ValidationException::withMessages(['when' => 'Votre abonnement n’est pas actif.']);

            // Verrou 2 : le créneau. Les réservations d'un même créneau passent une par une.
            DB::table('pickup_slots')->where('date', $day)->where('slot', $slot->value)->lockForUpdate()->first();

            // Comptages : uniquement APRÈS les deux verrous (voir ci-dessus).
            // Une seule collecte « prévue » à la fois, et quota de la période (dans unavailableReason).
            if ($subscription->cycles()->where('step', CycleStep::Planned)->exists()) {
                throw ValidationException::withMessages(['when' => 'Vous avez déjà une collecte prévue.']);
            }

            if ($reason = $this->slots->unavailableReason($subscription, $date, $slot)) {
                throw ValidationException::withMessages(['when' => $reason]);
            }

            // Capacité : lecture verrouillante en plus, pour lire la dernière version validée quoi qu'il arrive.
            if (PickupSlots::bookedCount($date, $slot, lock: true) >= $this->slots->capacity()) {
                throw ValidationException::withMessages(['when' => 'Ce créneau est complet. Choisissez-en un autre.']);
            }

            if (self::$afterCapacityCheck) {
                (self::$afterCapacityCheck)();
            }

            $cycle = Cycle::create([
                'client_id' => $client->id,
                'subscription_id' => $subscription->id,
                'pickup_date' => $day,
                'slot' => $slot,
            ]);

            AuditLog::record('Collecte demandée', $client, $cycle);

            return $cycle;
        }, attempts: 3); // rejoue la transaction si MySQL signale malgré tout un interblocage
    }
}
