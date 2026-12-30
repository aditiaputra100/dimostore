<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticable;
use Illuminate\Notifications\Notifiable;

#[Fillable('name', 'email', 'password')]
#[Hidden('password')]
class Admin extends Authenticable implements FilamentUser
{
    use Notifiable;

    public function canAccessPanel(\Filament\Panel $panel): bool
    {
        return true;
    }
}
