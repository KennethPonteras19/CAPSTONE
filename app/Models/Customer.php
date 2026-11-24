<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Customer extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'customers';

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'is_active',
        'permissions',
        'phone',
        'backup_phone',
        'address',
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
