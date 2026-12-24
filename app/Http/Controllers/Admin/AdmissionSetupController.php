<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\AdmissionAssessmentTemplate;
use App\Models\AdmissionMessage;
use App\Services\Admissions\AdmissionForm;
use App\Services\Admissions\AdmissionOptions;
use App\Support\Admissions\FormFields;
use App\Support\Admissions\MessageTexts;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * How this madrasa runs admission: when and where families can apply, what the
 * form asks, which steps come before accepting, and what is sent to families.
 * The routes let only the owner and admins in.
 */
class AdmissionSetupController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly AdmissionOptions $options, private readonly AdmissionForm $form) {}

    public function options(Request $request, string $section): RedirectResponse
    {
        abort_unless(in_array($section, AdmissionOptions::sections(), true), 404);
        $values = $request->validate($this->optionRules($request, $section));
        $ids = fn (string $key): array => array_values(array_unique(array_map(intval(...), $values[$key] ?? [])));
        $values = match ($section) {
            'general' => [
                ...$values,
                'session_ids' => $ids('session_ids'), 'branch_ids' => $ids('branch_ids'), 'department_ids' => $ids('department_ids'),
            ],
            'online' => [...$values, 'documents_required' => $request->boolean('documents_required'), 'declarations' => $this->declarations($values['declarations'] ?? [])],
            'numbers' => $this->numbers($values),
            'steps' => array_map(boolval(...), $values),
            'messages' => ['channels' => array_values($values['channels'] ?? []), 'events' => $this->events($values['events'] ?? [])],
            default => $values,
        };
        $this->options->save($section, $values);

        return back()->with('success', __('Admission settings saved.'));
    }

    /** The whole form at once, as a new version. */
    public function form(Request $request): RedirectResponse
    {
        $texts = fn (string $key, int $max): array => [$key => ['nullable', 'array:en,ur,ar'], "{$key}.*" => ['nullable', 'string', "max:{$max}"]];
        $input = $request->validate([
            'sections' => ['required', 'array', 'max:30'],
            'sections.*.key' => ['nullable', 'string', 'max:30'],
            ...$texts('sections.*.title', 120),
            ...$texts('sections.*.note', 500),
            'sections.*.fields' => ['present', 'array', 'max:100'],
            'sections.*.fields.*.key' => ['nullable', 'string', 'max:40'],
            'sections.*.fields.*.type' => ['required', Rule::in([...FormFields::CUSTOM_TYPES, 'mobile', 'cnic', 'yesno'])],
            'sections.*.fields.*.visibility' => ['required', Rule::in(FormFields::VISIBILITIES)],
            'sections.*.fields.*.required' => ['required', 'boolean'],
            ...$texts('sections.*.fields.*.label', 200),
            ...$texts('sections.*.fields.*.help', 300),
            'sections.*.fields.*.options' => ['nullable', 'array', 'max:60'],
            'sections.*.fields.*.options.*.value' => ['nullable', 'string', 'max:40'],
            ...$texts('sections.*.fields.*.options.*.label', 120),
            'sections.*.fields.*.min' => ['nullable', 'integer', 'between:-1000000,1000000'],
            'sections.*.fields.*.max' => ['nullable', 'integer', 'between:-1000000,1000000'],
            'sections.*.fields.*.kinds' => ['nullable', 'array'],
            'sections.*.fields.*.kinds.*' => [Rule::in(['jpg', 'jpeg', 'png', 'pdf'])],
            'sections.*.fields.*.max_kb' => ['nullable', 'integer', 'between:100,10240'],
        ]);
        // A question of one's own can only be of a kind the form can draw.
        $known = FormFields::all();
        foreach ($input['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if (! isset($known[$field['key'] ?? '']) && ! in_array($field['type'], FormFields::CUSTOM_TYPES, true)) {
                    throw ValidationException::withMessages(['form' => __('Choose the kind of answer for every question.')]);
                }
            }
        }
        $version = $this->form->publish($input, $this->user($request));

        return back()->with('success', __('The form is saved as version :version. New applications use it from now on.', ['version' => $version->version]));
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        AdmissionAssessmentTemplate::create($this->template($request));

        return back()->with('success', __('The test is saved.'));
    }

    public function updateTemplate(Request $request, AdmissionAssessmentTemplate $template): RedirectResponse
    {
        $template->update($this->template($request));

        return back()->with('success', __('The test is saved.'));
    }

    /** Results keep their own copy of the name and marks, so nothing is lost with it. */
    public function destroyTemplate(AdmissionAssessmentTemplate $template): RedirectResponse
    {
        $template->delete();

        return back()->with('success', __('The test is removed. Results already entered stay.'));
    }

    /** @return array<string, mixed> */
    private function template(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'name_ur' => ['nullable', 'string', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'category' => ['required', Rule::in(AdmissionAssessmentTemplate::CATEGORIES)],
            'department_id' => ['nullable', 'integer', Rule::exists('admission_departments', 'id')->where('tenant_id', $this->tenant()->id)],
            'total_marks' => ['required', 'integer', 'between:1,1000'],
            'passing_marks' => ['required', 'integer', 'min:0', 'lte:total_marks'],
            'criteria' => ['nullable', 'array', 'max:20'],
            'criteria.*.name' => ['required', 'string', 'max:80'],
            'criteria.*.marks' => ['required', 'integer', 'between:1,1000'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'between:0,65535'],
        ]);
        $criteria = array_map(fn (array $part): array => ['name' => $part['name'], 'marks' => (int) $part['marks']], array_values($data['criteria'] ?? []));
        if ($criteria !== [] && array_sum(array_column($criteria, 'marks')) !== (int) $data['total_marks']) {
            throw ValidationException::withMessages(['criteria' => __('The marks of the parts must add up to the total of :total.', ['total' => $data['total_marks']])]);
        }

        return [...$data, 'criteria' => $criteria === [] ? null : $criteria, 'sort_order' => (int) ($data['sort_order'] ?? 0)];
    }

    /** @return array<string, mixed> */
    private function optionRules(Request $request, string $section): array
    {
        $mine = fn (string $table) => Rule::exists($table, 'id')->where('tenant_id', $this->tenant()->id);
        $texts = fn (string $key, int $max): array => [$key => ['nullable', 'array:en,ur,ar'], "{$key}.*" => ['nullable', 'string', "max:{$max}"]];

        return match ($section) {
            'general' => [
                'session_ids' => ['nullable', 'array', 'max:20'], 'session_ids.*' => ['integer', $mine('academic_sessions')],
                'branch_ids' => ['nullable', 'array', 'max:200'], 'branch_ids.*' => ['integer', $mine('branches')],
                'department_ids' => ['nullable', 'array', 'max:100'], 'department_ids.*' => ['integer', $mine('admission_departments')],
                'min_age' => ['nullable', 'integer', 'between:2,60'],
                'max_age' => ['nullable', 'integer', 'between:2,99', ...(blank($request->input('min_age')) ? [] : ['gte:min_age'])],
                ...$texts('rules', 3000),
            ],
            'online' => [
                'opens_on' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
                'closes_on' => ['nullable', 'date_format:Y-m-d', 'before:2100-01-01', ...(blank($request->input('opens_on')) ? [] : ['after_or_equal:opens_on'])],
                'max_applications' => ['nullable', 'integer', 'between:1,100000'],
                'documents_required' => ['nullable', 'boolean'],
                ...$texts('instructions', 3000),
                ...$texts('closed_message', 1000),
                'declarations' => ['nullable', 'array', 'max:10'],
                'declarations.*.key' => ['nullable', 'string', 'max:30'],
                ...$texts('declarations.*.text', 1000),
            ],
            'numbers' => [
                'application_prefix' => ['required', 'string', 'regex:/^[A-Za-z]{1,5}$/'],
                'student_prefix' => ['nullable', 'string', 'regex:/^[A-Za-z]{2,6}$/', $this->freePrefix()],
                'student_digits' => ['required', 'integer', 'between:3,6'],
            ],
            'steps' => [
                'documents_required' => ['required', 'boolean'], 'assessment_required' => ['required', 'boolean'],
                'interview_required' => ['required', 'boolean'], 'fee_required' => ['required', 'boolean'],
            ],
            'assessment', 'interview' => ['place' => ['nullable', 'string', 'max:150'], ...$texts('instructions', 500)],
            default => [
                'channels' => ['nullable', 'array'], 'channels.*' => [Rule::in(AdmissionMessage::CHANNELS)],
                'events' => ['nullable', 'array'],
                'events.*.enabled' => ['nullable', 'boolean'],
                'events.*.text' => ['nullable', 'array:en,ur,ar'],
                'events.*.text.*' => ['nullable', 'string', 'max:900', $this->knownWords()],
            ],
        };
    }

    /** "DEA" belongs to one madrasa on this server and stays with it. */
    private function freePrefix(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (Str::upper((string) $value) === 'DEA' && $this->options->get('numbers.student_prefix') !== 'DEA') {
                $fail(__('This prefix is taken. Choose another one.'));
            }
        };
    }

    /** A typing mistake in {braces} would reach every family. */
    private function knownWords(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            preg_match_all('/\{([^{}]*)\}/u', (string) $value, $found);
            $unknown = array_diff($found[1], MessageTexts::WORDS);
            if ($unknown !== []) {
                $fail(__('Nothing can be filled in for “:word”. Use only the words listed.', ['word' => '{'.reset($unknown).'}']));
            }
        };
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function numbers(array $values): array
    {
        return [
            'application_prefix' => Str::upper($values['application_prefix']),
            'student_prefix' => blank($values['student_prefix'] ?? null) ? null : Str::upper($values['student_prefix']),
            'student_digits' => (int) $values['student_digits'],
        ];
    }

    /**
     * @param  list<array{key?: string|null, text?: array<string, string|null>|null}>  $items
     * @return list<array{key: string, text: array<string, string>}>
     */
    private function declarations(array $items): array
    {
        $kept = array_column($this->options->declarations(), 'key');
        $clean = [];
        foreach ($items as $item) {
            $text = array_map(fn (string $language): string => trim((string) ($item['text'][$language] ?? '')), ['en' => 'en', 'ur' => 'ur', 'ar' => 'ar']);
            if (implode('', $text) !== '') {
                $key = $item['key'] ?? '';
                $known = in_array($key, $kept, true) && ! in_array($key, array_column($clean, 'key'), true);
                $clean[] = ['key' => $known ? $key : 'd_'.Str::lower(Str::random(10)), 'text' => $text];
            }
        }

        return $clean;
    }

    /**
     * Only what differs from the software's own words is saved.
     *
     * @param  array<string, array{enabled?: bool|string|int|null, text?: array<string, string|null>|null}>  $events
     * @return array<string, array{enabled: bool, text: array<string, string>|null}>
     */
    private function events(array $events): array
    {
        $clean = [];
        foreach (array_intersect(MessageTexts::EVENTS, array_keys($events)) as $event) {
            $standard = MessageTexts::defaults($event);
            $text = [];
            foreach (['en', 'ur', 'ar'] as $language) {
                $own = trim((string) ($events[$event]['text'][$language] ?? ''));
                $text[$language] = $own === $standard[$language] ? '' : $own;
            }
            $clean[$event] = ['enabled' => (bool) ($events[$event]['enabled'] ?? false), 'text' => implode('', $text) === '' ? null : $text];
        }

        return $clean;
    }

    /** @return array<string, mixed> What the settings page needs beside the lists. */
    public static function page(AdmissionOptions $options, AdmissionForm $form): array
    {
        $all = $options->all();
        $version = $form->version();
        $events = [];
        foreach (MessageTexts::EVENTS as $event) {
            $saved = $all['messages']['events'][$event] ?? [];
            $events[$event] = [
                'enabled' => (bool) ($saved['enabled'] ?? true),
                // An empty language shows the standard words, which are what is sent.
                'text' => array_map(fn (string $own, string $standard): string => $own !== '' ? $own : $standard, [
                    $saved['text']['en'] ?? '', $saved['text']['ur'] ?? '', $saved['text']['ar'] ?? '',
                ], array_values(MessageTexts::defaults($event))),
            ];
            $events[$event]['text'] = array_combine(['en', 'ur', 'ar'], $events[$event]['text']);
        }

        return [
            'options' => [...$all, 'messages' => ['channels' => $all['messages']['channels'], 'events' => $events]],
            'words' => MessageTexts::WORDS,
            'standardTexts' => array_combine(MessageTexts::EVENTS, array_map(MessageTexts::defaults(...), MessageTexts::EVENTS)),
            'form' => ['version' => $version?->version, 'saved_at' => $version?->created_at?->toIso8601String(), 'sections' => $form->current()['sections']],
            'fieldTypes' => FormFields::CUSTOM_TYPES,
            'categories' => AdmissionAssessmentTemplate::CATEGORIES,
            'templates' => AdmissionAssessmentTemplate::query()->orderBy('sort_order')->orderBy('id')->get(),
            'received' => $options->received(),
        ];
    }
}
