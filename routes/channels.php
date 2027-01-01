<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('notices.{id}.{version}', fn (User $u, $id, $version) => $u->is_active && $u->seasonAccessAllowed() && ! $u->must_change_password && $u->id === (int) $id && $u->auth_version === (int) $version);
