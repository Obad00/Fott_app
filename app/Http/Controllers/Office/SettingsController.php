<?php

namespace App\Http\Controllers\Office;

use App\Actions\ManageSettings;
use App\Actions\ManageTeam;
use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ClosedDay;
use App\Models\Laundry;
use App\Models\Plan;
use App\Models\Quartier;
use App\Models\Staff;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** /coord/reglages — maquette bur_reglages. Administrateur seulement (manage-settings, sur la route). */
class SettingsController extends Controller
{
    public function show(Settings $settings): View
    {
        return view('office.settings', [
            'plans' => Plan::orderBy('sort_order')->orderBy('id')->get(),
            'settings' => $settings->all(),
            'quartiers' => Quartier::orderBy('name')->get(),
            'laundries' => Laundry::orderBy('name')->get(),
            'closedDays' => ClosedDay::where('date', '>=', today()->toDateString())->orderBy('date')->get(),
            'team' => Staff::orderByDesc('active')->orderBy('name')->get(),
            'logs' => AuditLog::orderByDesc('created_at')->orderByDesc('id')->limit(15)->get(),
        ]);
    }

    public function plan(Request $request, Plan $plan, ManageSettings $action): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'quota_kg' => ['required', 'integer', 'min:1', 'max:1000'],
            'cycles_included' => ['required', 'integer', 'min:1', 'max:31'],
            'monthly_price' => ['required', 'integer', 'min:0'],
            'annual_price' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:300'],
        ], ['*.integer' => 'Écrivez un nombre entier.', 'reason.required' => 'Le motif est obligatoire.']);
        unset($data['reason']);
        $data['on_sale'] = $request->boolean('active');
        $action->updatePlan($request->user('staff'), $plan, $data, $request->string('reason')->toString());

        return back()->with('status', 'Formule enregistrée. Les abonnements déjà payés gardent leur prix.');
    }

    public function rules(Request $request, ManageSettings $action): RedirectResponse
    {
        $intRules = array_fill_keys(ManageSettings::RULES, ['required', 'integer', 'min:0', 'max:1000000']);
        $request->validate($intRules + [
            'payment_number' => ['required', 'string'], 'contact_phones' => ['required', 'string'],
            'contact_whatsapp' => ['required', 'string'], 'reason' => ['required', 'string', 'max:300'],
        ], ['*.integer' => 'Écrivez un nombre entier.', 'reason.required' => 'Le motif est obligatoire.']);
        $ints = [];
        foreach (ManageSettings::RULES as $key) {
            $ints[$key] = $request->integer($key);
        }
        $phones = array_values(array_filter(array_map('trim', explode(',', $request->string('contact_phones')->toString()))));
        $action->updateRules($request->user('staff'), $ints, $request->string('payment_number')->toString(), $phones,
            $request->string('contact_whatsapp')->toString(), $request->string('reason')->toString());

        return back()->with('status', 'Règles enregistrées.');
    }

    public function quartier(Request $request, ManageSettings $action): RedirectResponse
    {
        $request->validate(['quartier' => ['required', 'string', 'max:60'], 'status' => ['required', Rule::in(['desservi', 'retire'])], 'reason' => ['required', 'string', 'max:300']],
            ['quartier.required' => 'Écrivez le quartier.', 'status.*' => 'Choisissez desservi ou retirer.', 'reason.required' => 'Le motif est obligatoire.']);
        $action->setQuartier($request->user('staff'), $request->string('quartier')->toString(), $request->input('status') === 'desservi', $request->string('reason')->toString());

        return back()->with('status', 'Quartier enregistré.');
    }

    public function laundry(Request $request, ManageSettings $action, ?Laundry $laundry = null): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:80'], 'phone' => ['nullable', 'string', 'max:30'], 'address' => ['nullable', 'string', 'max:200']], ['name.required' => 'Écrivez le nom.']);
        $action->saveLaundry($request->user('staff'), $laundry, [
            'name' => $request->string('name')->trim()->toString(),
            'phone' => $request->input('phone'),
            'address' => $request->input('address'),
            'active' => $laundry ? $request->boolean('active') : true,
        ]);

        return back()->with('status', 'Blanchisserie enregistrée.');
    }

    public function closedDay(Request $request, ManageSettings $action): RedirectResponse
    {
        $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'reason' => ['nullable', 'string', 'max:120']], ['date.*' => 'Choisissez la date.']);
        $action->addClosedDay($request->user('staff'), CarbonImmutable::createFromFormat('!Y-m-d', $request->string('date')->toString()), $request->input('reason'));

        return back()->with('status', 'Jour sans collecte ajouté.');
    }

    public function removeClosedDay(Request $request, ClosedDay $closedDay, ManageSettings $action): RedirectResponse
    {
        $action->removeClosedDay($request->user('staff'), $closedDay);

        return back()->with('status', 'Jour sans collecte retiré.');
    }

    public function teamCreate(Request $request, ManageTeam $action): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:120'], 'phone' => ['required', 'string', 'max:120'], 'role' => ['required', Rule::enum(StaffRole::class)], 'password' => ['required', 'string', 'max:200']],
            ['name.required' => 'Écrivez le prénom et le nom.', 'phone.required' => 'Écrivez le téléphone.', 'role.*' => 'Choisissez le rôle.', 'password.required' => 'Choisissez un mot de passe (10 caractères minimum).']);
        $staff = $action->create($request->user('staff'), $request->string('name')->toString(), $request->string('phone')->toString(),
            StaffRole::from($request->string('role')->toString()), $request->string('password')->toString());

        return back()->with('status', 'Compte créé : '.$staff->name.'.');
    }

    public function teamUpdate(Request $request, Staff $staff, ManageTeam $action): RedirectResponse
    {
        $request->validate(['role' => ['required', Rule::enum(StaffRole::class)], 'password' => ['nullable', 'string', 'max:200'], 'reason' => ['nullable', 'string', 'max:300']]);
        $admin = $request->user('staff');
        $updated = $action->update($admin, $staff, StaffRole::from($request->string('role')->toString()), $request->boolean('active'), $request->input('password'), $request->input('reason'));

        // Son propre mot de passe : la session en cours reste valable (les autres sont déconnectées).
        // Le middleware auth.session réécrit l'empreinte en fin de requête avec l'utilisateur du guard :
        // il faut donc lui donner l'utilisateur à jour, sinon l'ancienne empreinte serait remise.
        if ($updated->is($admin) && $request->filled('password')) {
            Auth::guard('staff')->setUser($updated);
            $request->session()->put('password_hash_staff', Auth::guard('staff')->hashPasswordForCookie($updated->getAuthPassword()));
        }

        return back()->with('status', 'Compte enregistré.');
    }
}
