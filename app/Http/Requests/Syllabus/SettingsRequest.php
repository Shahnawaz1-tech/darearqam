<?php

namespace App\Http\Requests\Syllabus;

use App\Http\Requests\Admin\Academics\AcademicRequest;
use App\Jobs\DeliverSyllabusAlert;
use App\Models\User;
use App\Services\Syllabus\SyllabusSettings;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SettingsRequest extends AcademicRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->isMadrasaAdmin();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['integer', 'between:0,6', 'distinct'],
            'tolerance' => ['required', 'integer', 'between:0,50'],
            'backdate_days' => ['required', 'integer', 'between:0,60'],
            'near_days' => ['required', 'integer', 'between:1,90'],
            'send_hour' => ['required', 'integer', 'between:0,23'],
            'operators_view' => ['required', 'boolean'],
            'channel' => ['present', 'nullable', Rule::in(SyllabusSettings::CHANNELS)],
            'alerts' => ['required', 'array:'.implode(',', SyllabusSettings::ALERTS)],
            'alerts.*' => ['boolean'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->filled('channel') && ! $validator->errors()->has('channel') && ! DeliverSyllabusAlert::ready((string) $this->input('channel'))) {
                $validator->errors()->add('channel', __('This channel is not set up on the server, so it cannot be switched on.'));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $data = $this->validated();

        return [
            ...$data,
            'working_days' => array_values(array_map(fn ($day): int => (int) $day, $data['working_days'])),
            'alerts' => array_map(fn ($on): bool => (bool) $on, $data['alerts']),
        ];
    }
}
