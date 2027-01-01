<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PreferencesController extends Controller
{
    public function update(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['locale' => ['required', Rule::in(['en', 'my'])], 'theme' => ['required', Rule::in(['light', 'dark'])]]);
        $request->session()->put($data);
        if ($request->user()) {
            $request->user()->forceFill($data)->save();
        }

        if ($request->expectsJson()) {
            return response()->json($data);
        }

        return back();
    }
}
