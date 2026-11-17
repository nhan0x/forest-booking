<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    use HasFactory,Notifiable;

    protected $guarded = [];

    protected $attributes = ['is_active' => true];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'password' => 'hashed', 'email_verified_at' => 'datetime'];
    }

    /**
     * Real name, followed by the Zalo name the person uses with KOC when it differs: "Gia Trang (Zalo: Minh Ngân)".
     */
    protected function displayName(): Attribute
    {
        return Attribute::get(function (): string {
            $name = trim((string) $this->name);
            $zalo = trim((string) $this->zalo_name);

            return $zalo !== '' ? $name.' (Zalo: '.$zalo.')' : $name;
        });
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && in_array($this->role, ['manager', 'staff', 'finance'], true);
    }
}
