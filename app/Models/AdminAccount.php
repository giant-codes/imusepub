<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class AdminAccount extends Authenticatable
{
    protected $table = 'admin_accounts';

    protected $fillable = ['email', 'password', 'role', 'active', 'password_change_required'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'active' => 'boolean', 'password_change_required' => 'boolean', 'last_login_at' => 'datetime'];
    }
}
