<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Each staff member's admin appearance (light, dark, or follow the device), kept on their user record. */
class AppearanceController extends Controller
{
    public const THEMES = ['light', 'dark', 'system'];

    public function update(Request $request): JsonResponse
    {
        $theme = $request->validate(['theme' => ['required', 'in:'.implode(',', self::THEMES)]])['theme'];
        $request->user()->forceFill(['admin_theme' => $theme])->save();

        return response()->json(['theme' => $theme]);
    }

    public static function current(): string
    {
        $theme = auth()->user()?->admin_theme;

        return in_array($theme, self::THEMES, true) ? $theme : 'light';
    }
}
