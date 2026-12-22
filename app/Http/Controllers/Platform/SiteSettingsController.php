<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\SiteContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Platform administrators only; see the route group in routes/web.php. */
class SiteSettingsController extends Controller
{
    public function edit(SiteContent $content): Response
    {
        return Inertia::render('platform/site-settings', ['site' => $content->all()]);
    }

    public function update(Request $request, SiteContent $content): RedirectResponse
    {
        $features = (array) config('site.features', []);
        $rules = [
            'announcement_enabled' => ['required', 'boolean'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9()\-\s]{7,40}$/'],
            'features' => ['required', 'array', 'max:'.count($features)],
            'features.*.key' => ['required', 'distinct', Rule::in($features)],
            'features.*.visible' => ['required', 'boolean'],
        ];

        foreach (SiteContent::TEXTS as $field => $max) {
            $rules[$field] = ['required', 'array:'.implode(',', SiteContent::LOCALES)];
            foreach (SiteContent::LOCALES as $locale) {
                $rules["{$field}.{$locale}"] = ['nullable', 'string', 'max:'.$max];
            }
        }

        $content->save($request->validate($rules), $request->user());

        return back()->with('success', __('Website content saved.'));
    }
}
