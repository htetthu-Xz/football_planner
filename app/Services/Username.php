<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

final class Username
{
    public static function normalize(string $value): string
    {
        return Str::lower(trim($value));
    }

    /** @return list<string> */
    public static function formatRules(): array
    {
        return ['required', 'string', 'min:3', 'max:40', 'regex:/\A[a-zA-Z0-9][a-zA-Z0-9._]*\z/'];
    }

    /** @return list<string|Unique> */
    public static function accountRules(?int $id = null): array
    {
        return [...self::formatRules(), Rule::unique('users', 'username')->ignore($id)];
    }

    public static function base(string $value, string $fallback = 'player'): string
    {
        $value = preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($value))) ?? '';

        return substr($value !== '' ? $value : $fallback, 0, 30);
    }

    // Keep the name memorable. All accounts, including archived accounts, reserve their username.
    public static function forPlayer(string $name): string
    {
        $base = self::base($name);
        if (strlen($base) >= 3 && ! DB::table('users')->where('username', $base)->exists()) {
            return $base;
        }

        // Try every two-digit suffix in random order before using longer numeric suffixes.
        // Short names also need a suffix to satisfy the existing minimum login length.
        for ($digits = 2; $digits <= 3; $digits++) {
            $numbers = range(0, 10 ** $digits - 1);
            shuffle($numbers);
            $candidates = array_map(fn (int $number): string => $base.str_pad((string) $number, $digits, '0', STR_PAD_LEFT), $numbers);
            $taken = DB::table('users')->whereIn('username', $candidates)->pluck('username')
                ->map(fn (string $username): string => self::normalize($username))->all();
            foreach ($candidates as $candidate) {
                if (! in_array($candidate, $taken, true)) {
                    return $candidate;
                }
            }
        }

        // Extremely rare: every two- and three-digit candidate is already occupied.
        do {
            $candidate = $base.random_int(1000, 999999);
        } while (DB::table('users')->where('username', $candidate)->exists());

        return $candidate;
    }
}
