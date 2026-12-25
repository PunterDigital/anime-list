<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * An account as Passport's guard for /mcp sees it (card 7046). `User` has Sanctum's HasApiTokens,
 * whose methods have the same names as Passport's, so the two can't be on one model. The
 * EnsureMcpEnabled middleware puts the real User in its place. Closed accounts are soft-deleted,
 * so they aren't found here either.
 */
class McpUser extends Authenticatable implements OAuthenticatable
{
    use HasApiTokens, SoftDeletes;

    protected $table = 'users';

    protected $hidden = ['password', 'remember_token', 'mal_access_token', 'mal_refresh_token'];
}
