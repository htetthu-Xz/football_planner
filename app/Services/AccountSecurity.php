<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AccountSecurity
{
    /** @return list<string|Password> */
    public static function rules(): array
    {
        return ['required', 'string', 'max:128', Password::min(8)->letters()->numbers()];
    }

    public static function temporaryPassword(): string
    {
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz';
        $digits = '23456789';
        $alphabet = $letters.$digits;
        do {
            $value = '';
            for ($i = 0; $i < 8; $i++) {
                $value .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (! preg_match('/[A-Za-z]/', $value) || ! preg_match('/[2-9]/', $value));

        return $value;
    }

    public function revoke(User $user, ?string $exceptSession = null): void
    {
        $user->auth_version += 1;
        $user->setRememberToken(Str::random(60));
        $user->save();
        $q = DB::table('sessions')->where('user_id', $user->id);
        if ($exceptSession !== null) {
            $q->where('id', '!=', $exceptSession);
        }
        $q->delete();
    }

    /** @param array<string, string|bool|int|null>|null $before
     * @param  array<string, string|bool|int|null>|null  $after
     */
    public function audit(?User $actor, User $target, string $action, ?array $before = null, ?array $after = null): void
    {
        DB::table('audit_events')->insert([
            'actor_id' => $actor?->id, 'action_key' => $action, 'entity_type' => 'user', 'entity_id' => $target->id,
            'before_safe_json' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after_safe_json' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);
    }

    /** @return array{username:string,role:string,is_active:bool,must_change_password:bool,season_id:int|null,archived:bool} */
    public function state(User $u): array
    {
        return ['username' => $u->username, 'role' => $u->role, 'is_active' => $u->is_active, 'must_change_password' => $u->must_change_password, 'season_id' => $u->season_id, 'archived' => $u->archived_at !== null];
    }
}
