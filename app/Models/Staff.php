<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Staff extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'staffs';

    protected $fillable = [
        'name',
        'username',
        'password',
        'role',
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
