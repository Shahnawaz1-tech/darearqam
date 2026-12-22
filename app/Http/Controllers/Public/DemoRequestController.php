<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\DemoRequest;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DemoRequestController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        // Honeypot: people never see this field, form-filling bots usually do.
        if ($request->filled('website')) {
            return back()->with('demo_success', true);
        }

        $validated = $request->validate([
            'type' => ['required', Rule::in(DemoRequest::TYPES)],
            'madrasa_name' => ['required', 'string', 'max:150'],
            'contact_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9()\-\s]{7,30}$/'],
            'city' => ['required', 'string', 'max:100'],
            'branches' => ['required', 'integer', 'min:1', 'max:500'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            // A double submission or a browser retry must not create two records.
            $duplicate = DemoRequest::query()
                ->where('email', $validated['email'])
                ->where('type', $validated['type'])
                ->where('madrasa_name', $validated['madrasa_name'])
                ->where('created_at', '>=', now()->subMinutes(10))
                ->exists();

            if (! $duplicate) {
                DemoRequest::query()->create([...$validated, 'locale' => app()->getLocale()]);
            }
        } catch (QueryException $exception) {
            report($exception);

            return back()->withErrors(['form' => __('We could not save your request. Please try again later.')]);
        }

        return back()->with('demo_success', true);
    }
}
