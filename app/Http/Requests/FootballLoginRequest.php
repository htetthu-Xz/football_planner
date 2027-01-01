<?php

namespace App\Http\Requests;

use App\Services\Username;
use Laravel\Fortify\Http\Requests\LoginRequest;

class FootballLoginRequest extends LoginRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['username' => Username::formatRules(), 'password' => ['required', 'string', 'max:128']];
    }
}
