<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Jour sans collecte (ex. Tabaski). */
class ClosedDay extends Model
{
    protected $fillable = ['date', 'reason'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
