<?php

namespace App\Models;

use App\Enums\StaffRole;
use App\Models\Concerns\HasPhone;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Personne du bureau (guard « staff ») : téléphone + mot de passe. */
class Staff extends Authenticatable
{
    use HasFactory, HasPhone;

    protected $table = 'staff';

    protected $fillable = ['name', 'phone', 'password', 'role', 'active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => StaffRole::class,
            'active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === StaffRole::Admin;
    }

    public function verifiedPayments(): HasMany
    {
        return $this->hasMany(Payment::class, 'verified_by');
    }
}
