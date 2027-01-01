<!DOCTYPE html>
<html lang="{{ $footballLocale ?? 'en' }}" @class(['dark' => ($appearance ?? 'light') === 'dark'])>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#123e31">
<link rel="icon" href="/football-icon.svg" type="image/svg+xml">
@vite(['resources/css/app.css','resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
<x-inertia::head><title>UCSH Football Planner</title></x-inertia::head>
</head>
<body><x-inertia::app /></body>
</html>