<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Notifications\Notifiable;

class SuperAdmin extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'superadmin'; // Tell Laravel to use your custom table name

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'is_active',
        'permissions',
        'single_session_exempt',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'recovery_phone',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'permissions' => 'array',
        ];
    }
}
