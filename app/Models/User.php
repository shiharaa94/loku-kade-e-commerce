<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'first_name',
        'last_name',
        'username',
        'role_id',
        'email',
        'password',
        'status',
        'pay_rate',
        'commission_start_date',
        'otp',
        'otp_expires_at',
        'google_id',
        'address',
        'city',
        'pri_mobile',
        'sec_mobile',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'otp',
        'otp_expires_at',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'commission_start_date' => 'date',
        ];
    }
}
