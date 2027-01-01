<?php

// Opt-in local runtime only. Never infer a production TLS setup or disable peer verification.
$marker = storage_path('app/private/reverb-local-tls.json');
if (env('APP_ENV') !== 'local' || ! is_file($marker)) {
    return null;
}

$profile = json_decode(file_get_contents($marker), true, flags: JSON_THROW_ON_ERROR);

if (! is_array($profile) || ! is_file($profile['certificate'] ?? '') || ! is_file($profile['private_key'] ?? '')) {
    throw new RuntimeException('Local Reverb TLS profile is invalid. Repair or disable it using the project startup script.');
}

return $profile;
