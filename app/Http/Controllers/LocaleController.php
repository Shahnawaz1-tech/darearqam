<?php

namespace App\Http\Controllers;

use App\Support\LocaleManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    public function update(Request $request, LocaleManager $locales): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', 'size:2', Rule::in(LocaleManager::SUPPORTED)],
        ]);

        $locales->set($request, $validated['locale']);

        return response()->json([
            'locale' => $validated['locale'],
            'direction' => $locales->isRtl($validated['locale']) ? 'rtl' : 'ltr',
        ]);
    }
}
