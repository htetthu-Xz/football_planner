<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;

    public const ROLES = ['admin', 'committee', 'coach', 'player'];

    public const STAFF_ROLES = ['committee', 'coach'];

    protected $fillable = ['name', 'username', 'email', 'password', 'role', 'is_active', 'must_change_password', 'auth_version', 'locale', 'theme', 'season_id', 'archived_at'];

    protected $hidden = ['password', 'remember_token', 'auth_version', 'email'];

    public function seasonAccessAllowed(): bool
    {
        if (! in_array($this->role, ['player', 'coach'], true)) {
            return true;
        }

        return $this->season_id !== null && $this->archived_at === null
            && DB::table('seasons')->where('id', $this->season_id)->where('status', '!=', 'archived')->exists();
    }

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean', 'must_change_password' => 'boolean', 'auth_version' => 'integer', 'season_id' => 'integer', 'archived_at' => 'datetime'];
    }
}
