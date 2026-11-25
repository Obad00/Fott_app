<?php

namespace App\Enums;

/**
 * Libellé français affiché dans l'interface, et liste « valeur => libellé » pour les formulaires.
 */
interface HasLabel
{
    public function label(): string;
}
