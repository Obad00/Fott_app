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
 * Verrous (règle commune, voir app/Actions/README.md) : 1) abonnements du client par id, 3) créneau.
 * Aucun passage n'est verrouillé ici : le comptage de capacité est une lecture simple, sûre parce que
 * les verrous sont les premières lectures de la transaction (voir ci-dessous).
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

            // Verrou 1 : les abonnements actifs du client (un renouvellement anticipé en fait deux), par id.
            // Un même client ne réserve pas deux fois en parallèle.
            $locked = Subscription::where('client_id', $client->id)
                ->where('status', SubscriptionStatus::Active)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            if ($locked->isEmpty()) {
                throw ValidationException::withMessages(['when' => 'Votre abonnement n’est pas actif.']);
            }

            // Verrou 2 : le créneau. Les réservations d'un même créneau passent une par une.
            DB::table('pickup_slots')->where('date', $day)->where('slot', $slot->value)->lockForUpdate()->first();

            // Comptages : uniquement APRÈS les deux verrous (voir ci-dessus).
            // Une seule collecte « prévue » à la fois, et quota de la période (dans unavailableReason).
            if ($client->cycles()->where('step', CycleStep::Planned)->exists()) {
                throw ValidationException::withMessages(['when' => 'Vous avez déjà une collecte prévue.']);
            }

            if ($reason = $this->slots->unavailableReason($client, $date, $slot)) {
                throw ValidationException::withMessages(['when' => $reason]);
            }
            $subscription = $client->subscriptionOn($date); // celui qui couvre le jour choisi

            // Capacité : lecture simple (pas de verrou sur les passages APRÈS le créneau : ce serait l'ordre
            // inverse de la règle). Elle voit les réservations validées car la vue est prise après les verrous.
            if (PickupSlots::bookedCount($date, $slot) >= $this->slots->capacity()) {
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
