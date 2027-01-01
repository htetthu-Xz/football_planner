<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccountSecurity;
use App\Services\Username;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CreateAdministrator extends Command
{
    protected $signature = 'admin:create';

    protected $description = 'Create a new Football Planner system administrator';

    public function handle(AccountSecurity $security): int
    {
        $name = $this->ask('Name');
        $username = Username::normalize((string) $this->ask('Username'));
        $pass = $this->secret('Temporary password');
        $confirm = $this->secret('Confirm password');
        $v = Validator::make(['name' => $name, 'username' => $username, 'password' => $pass, 'password_confirmation' => $confirm],
            ['name' => ['required', 'string', 'max:120'], 'username' => Username::accountRules(), 'password' => [...AccountSecurity::rules(), 'confirmed']]);
        if ($v->fails()) {
            $this->error($v->errors()->first());

            return self::FAILURE;
        }
        DB::transaction(function () use ($name, $username, $pass, $security) {
            $u = User::create(['name' => $name, 'username' => $username, 'password' => $pass, 'role' => 'admin', 'is_active' => true, 'must_change_password' => true]);
            $security->audit(null, $u, 'account.admin_created', null, $security->state($u));
        });
        $this->info('Administrator created. Change the temporary password on the first sign-in.');

        return self::SUCCESS;
    }
}
