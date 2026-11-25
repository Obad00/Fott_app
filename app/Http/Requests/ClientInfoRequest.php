<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** POST /client/infos */
class ClientInfoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'quartier' => ['required', 'string', 'max:60'],
            'address' => ['required', 'string', 'max:200'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Écrivez votre prénom et votre nom.',
            'quartier.required' => 'Choisissez votre quartier.',
            'address.required' => 'Écrivez votre adresse ou un repère.',
            'lat.*' => 'La position n’a pas pu être lue.',
            'lng.*' => 'La position n’a pas pu être lue.',
        ];
    }
}
