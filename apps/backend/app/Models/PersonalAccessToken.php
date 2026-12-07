<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

class PersonalAccessToken extends SanctumToken
{
    protected $fillable = ['name', 'token', 'abilities', 'expires_at', 'tenant_id'];

    /** Tokens are looked up before tenant context exists; the user relation must not be scoped by it. */
    public function tokenable()
    {
        return parent::tokenable()->withoutGlobalScopes();
    }
}
