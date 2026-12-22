<?php

namespace App\Http\Requests;

use App\Enums\Periodicity;
use App\Support\Phone;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST /abonnement. L'ordre des règles est l'ordre des messages en haut du formulaire (maquette). */
class SignupRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:120', self::phoneRule()],
            'quartier' => ['required', 'string', 'max:60'],
            'address' => ['required', 'string', 'max:200'],
            'plan_id' => ['required', 'integer'],
            'periodicity' => ['required', Rule::enum(Periodicity::class)],
            'password' => ['required', 'string', 'min:'.config('fott.client_password_min'), 'max:200', 'confirmed'],
            'partner_code' => ['nullable', 'string', 'max:20'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Écrivez votre prénom et votre nom.',
            'name.max' => 'Le nom est trop long.',
            'phone.required' => 'Écrivez un numéro valide, par exemple 77 123 45 67.',
            'quartier.required' => 'Choisissez votre quartier.',
            'address.required' => 'Écrivez votre adresse ou un repère.',
            'address.max' => 'L’adresse est trop longue (200 caractères au plus).',
            'plan_id.*' => 'Choisissez une formule.',
            'periodicity.*' => 'Choisissez par mois ou par an.',
            'password.required' => 'Choisissez un mot de passe.',
            'password.min' => 'Le mot de passe doit faire au moins :min caractères.',
            'password.max' => 'Le mot de passe est trop long.',
            'password.confirmed' => 'Les deux mots de passe sont différents.',
            'partner_code.*' => 'Code partenaire inconnu. Vérifiez-le ou laissez la case vide.',
            'lat.*' => 'La position n’a pas pu être lue. Vous pouvez continuer sans.',
            'lng.*' => 'La position n’a pas pu être lue. Vous pouvez continuer sans.',
        ];
    }

    public static function phoneRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! Phone::isValid(is_string($value) ? $value : null)) {
                $fail('Écrivez un numéro valide, par exemple 77 123 45 67.');
            }
        };
    }
}
