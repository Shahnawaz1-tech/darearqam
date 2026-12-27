<?php

namespace App\Services\Admissions;

use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\AdmissionBloodGroup;
use App\Models\AdmissionCatalog;
use App\Models\AdmissionCity;
use App\Models\AdmissionDepartment;
use App\Models\AdmissionDistrict;
use App\Models\AdmissionFormVersion;
use App\Models\AdmissionProvince;
use App\Models\AdmissionTajweedLevel;
use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\User;
use App\Support\Admissions\ApplicationRules;
use App\Support\Admissions\FormFields;
use App\Support\Admissions\PrintWords;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The admission form of a madrasa: which questions it asks, in which order and
 * words. The same definition draws the form and checks the answers, on the
 * website and in the office.
 *
 * @phpstan-type Definition array{sections: list<array<string, mixed>>}
 */
class AdmissionForm
{
    private const MAX_CUSTOM = 60;

    /** Who fills the form in. The office also sees questions kept from families. */
    public const FAMILY = 'family';

    public const OFFICE = 'office';

    public function __construct(private readonly AdmissionOptions $options) {}

    public function version(): ?AdmissionFormVersion
    {
        return AdmissionFormVersion::query()->orderByDesc('version')->first();
    }

    /** @return Definition */
    public function current(): array
    {
        return $this->complete($this->version()?->definition);
    }

    /** @return Definition The form an application was sent with. */
    public function usedBy(AdmissionApplication $application): array
    {
        return $this->complete($application->formVersion->definition ?? ($application->form_version_id === null ? null : $this->version()?->definition));
    }

    /**
     * Saves the whole form as a new version. Keys and option values are given
     * here, never taken from the browser.
     *
     * @param  array<string, mixed>  $input
     */
    public function publish(array $input, User $by): AdmissionFormVersion
    {
        return DB::transaction(function () use ($input, $by): AdmissionFormVersion {
            $last = AdmissionFormVersion::query()->orderByDesc('version')->lockForUpdate()->first();
            $definition = $this->checked($input, $this->complete($last?->definition));

            return AdmissionFormVersion::create([
                'version' => ($last->version ?? 0) + 1,
                'definition' => $definition,
                'published_by_id' => $by->id,
            ]);
        });
    }

    /**
     * Rules for the answers.
     *
     * @param  bool  $draft  Unfinished: only the child's name is needed.
     * @param  bool  $fixing  The office corrects an application that was already sent. Questions
     *                        that became required later do not stand in the way.
     * @return array<string, list<mixed>>
     */
    public function rules(int $tenantId, string $audience, bool $draft = false, bool $fixing = false, ?int $branchId = null): array
    {
        $rules = ['custom' => ['nullable', 'array']];
        $family = $audience === self::FAMILY;

        foreach ($this->fields($this->current(), $audience) as $field) {
            if ($field['type'] === 'file') {
                continue;
            }
            $fixed = (bool) ($field['fixed'] ?? false);
            $required = $field['required'] && (! $fixing || $fixed) && (! $draft || $field['key'] === 'student_name');
            if ($field['system']) {
                $rules[$field['key']] = $this->systemRules($field, $tenantId, $family, $required);
            } else {
                $rules += $this->customRules($field, $required);
            }
        }
        if ($branchId !== null) {
            unset($rules['branch_id']);
        }

        return $rules;
    }

    /**
     * What the rules cannot say about one answer alone: whether the chosen class,
     * section, branch and department belong together, and the child's age.
     *
     * @param  array<string, mixed>  $data
     */
    public function refuseMismatch(array $data, bool $family): void
    {
        $errors = [];
        $class = empty($data['class_id']) ? null : MadrasaClass::query()->find((int) $data['class_id']);
        if ($class !== null) {
            if ($class->branch_id !== null && ! empty($data['branch_id']) && (int) $class->branch_id !== (int) $data['branch_id']) {
                $errors['class_id'] = __('This class is in another branch.');
            }
            if ($class->department_id !== null && ! empty($data['department_id']) && (int) $class->department_id !== (int) $data['department_id']) {
                $errors['class_id'] = __('This class belongs to another department.');
            }
        }
        if (! empty($data['section_id'])) {
            $section = StudentSection::query()->find((int) $data['section_id']);
            if ($class === null || $section === null || (int) $section->class_id !== $class->id) {
                $errors['section_id'] = __('This section does not belong to the chosen class.');
            }
        }
        if ($family && ! empty($data['date_of_birth'])) {
            ['min_age' => $min, 'max_age' => $max] = $this->options->all()['general'];
            $age = (int) Carbon::parse($data['date_of_birth'])->diffInYears(app(TenantContext::class)->today());
            if ($min !== null && $age < (int) $min) {
                $errors['date_of_birth'] = __('The madrasa admits children from the age of :years.', ['years' => $min]);
            } elseif ($max !== null && $age > (int) $max) {
                $errors['date_of_birth'] = __('The madrasa admits children up to the age of :years.', ['years' => $max]);
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Answers to the madrasa's own questions, and nothing else the browser sent.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $before  Answers kept when their question is no longer asked.
     * @return array<string, mixed>|null
     */
    public function answers(array $data, string $audience, ?array $before = null): ?array
    {
        $answers = $before ?? [];
        foreach ($this->fields($this->current(), $audience) as $field) {
            if ($field['system'] || $field['type'] === 'file') {
                continue;
            }
            $value = $data['custom'][$field['key']] ?? null;
            if (is_array($value)) {
                $value = array_values($value);
            }
            if ($value === null || $value === '' || $value === []) {
                unset($answers[$field['key']]);
            } else {
                $answers[$field['key']] = $field['type'] === 'phone' ? ApplicationRules::englishDigits((string) $value) : $value;
            }
        }

        return $answers === [] ? null : $answers;
    }

    /** @return array<string, string> What the questions are called in the reader's language, for messages about mistakes. */
    public function names(string $audience): array
    {
        $names = [];
        foreach ($this->fields($this->current(), $audience) as $field) {
            $label = AdmissionOptions::text($field['label'] ?? null) ?: PrintWords::of($field['key'], app()->getLocale());
            $name = match (true) {
                $field['system'] => $field['key'],
                $field['type'] === 'file' => "files.{$field['key']}",
                default => "custom.{$field['key']}",
            };
            if ($label) {
                $names += [$name => $label, "{$name}.*" => $label];
            }
        }

        return $names;
    }

    /** @return list<array<string, mixed>> Questions that ask for a file. */
    public function fileFields(string $audience): array
    {
        return array_values(array_filter($this->fields($this->current(), $audience), fn (array $field): bool => $field['type'] === 'file'));
    }

    /**
     * The form as the page draws it: words in the reader's language, choices
     * filled in, questions without a choice left out. A null label means the
     * page has its own word for it.
     *
     * @return list<array{key: string, title: string|null, note: string, fields: list<array<string, mixed>>}>
     */
    public function present(string $audience, ?User $user = null): array
    {
        $family = $audience === self::FAMILY;
        $choices = $this->choices($family, $user);
        $sections = [];

        foreach ($this->current()['sections'] as $section) {
            $fields = [];
            foreach ($section['fields'] as $field) {
                $drawn = $this->visible($field, $audience) ? $this->draw($field, $choices) : null;
                if ($drawn !== null) {
                    $fields[] = $drawn;
                }
            }
            if ($fields !== []) {
                $sections[] = [
                    'key' => $section['key'],
                    'title' => AdmissionOptions::text($section['title'] ?? null) ?: null,
                    'note' => AdmissionOptions::text($section['note'] ?? null),
                    'fields' => $fields,
                ];
            }
        }

        return $sections;
    }

    /**
     * The answers of one application beside the questions as they were asked.
     *
     * @param  bool  $forFamily  For a paper the family signs: without the questions only the office sees.
     * @return list<array{key: string, title: string|null, answers: list<array{key: string, label: string|null, type: string, value: mixed, choice: string|null}>}>
     */
    public function read(AdmissionApplication $application, bool $forFamily = false): array
    {
        $application->loadMissing(['department', 'branch', 'academicSession', 'madrasaClass', 'section', 'bloodGroup', 'province', 'tajweedLevel', 'formVersion']);
        $names = [
            'department_id' => $application->department?->localName(),
            'branch_id' => $application->branch?->name,
            'academic_session_id' => $application->academicSession?->name,
            'class_id' => $application->madrasaClass?->name,
            'section_id' => $application->section?->name,
            'blood_group_id' => $application->bloodGroup?->name,
            'province_id' => $application->province?->localName(),
            'tajweed_level_id' => $application->tajweedLevel?->localName(),
        ];
        $custom = $application->custom_fields ?? [];
        $sections = [];
        $told = [];

        // The form as it was sent, then answers given to questions added since.
        foreach ([$this->usedBy($application), $this->current()] as $round => $definition) {
            foreach ($definition['sections'] as $section) {
                $answers = [];
                foreach ($section['fields'] as $field) {
                    $key = $field['key'];
                    if (isset($told[$key]) || $field['type'] === 'file' || ($round === 1 && $field['system']) || ($forFamily && $field['visibility'] === 'office')) {
                        continue;
                    }
                    $value = match (true) {
                        ! $field['system'] => $this->said($field, $custom[$key] ?? null),
                        array_key_exists($key, $names) => $names[$key],
                        $field['type'] === 'date' => $application->getAttribute($key)?->toDateString(),
                        default => $application->getAttribute($key),
                    };
                    if ($value === null || $value === '' || ($field['type'] === 'yesno' && $field['visibility'] === 'hidden')) {
                        continue;
                    }
                    $told[$key] = true;
                    $answers[] = [
                        'key' => $key,
                        'label' => AdmissionOptions::text($field['label'] ?? null) ?: null,
                        'type' => $field['type'],
                        'value' => $value,
                        'choice' => $field['system'] ? (FormFields::all()[$key]['choices'] ?? null) : null,
                    ];
                }
                if ($answers !== []) {
                    $sections[] = ['key' => $section['key'], 'title' => AdmissionOptions::text($section['title'] ?? null) ?: null, 'answers' => $answers];
                }
            }
        }

        return $sections;
    }

    /**
     * @param  Definition  $definition
     * @return list<array<string, mixed>>
     */
    private function fields(array $definition, string $audience): array
    {
        return array_values(array_filter(
            Arr::collapse(array_column($definition['sections'], 'fields')),
            fn (array $field): bool => $this->visible($field, $audience),
        ));
    }

    /** @param  array<string, mixed>  $field */
    private function visible(array $field, string $audience): bool
    {
        return $field['visibility'] === 'everyone' || ($audience === self::OFFICE && $field['visibility'] === 'office');
    }

    /**
     * A saved form, with what the software knows today: questions that came later
     * are added hidden, and kinds and fixed questions are never read from the save.
     *
     * @param  Definition|null  $saved
     * @return Definition
     */
    private function complete(?array $saved): array
    {
        $known = FormFields::all();
        $sections = [];
        $placed = [];

        foreach ($saved['sections'] ?? [] as $section) {
            $fields = [];
            foreach ($section['fields'] ?? [] as $field) {
                if ($field['system'] ?? false) {
                    if (! isset($known[$field['key']])) {
                        continue;
                    }
                    $field = $this->system($field['key'], $known[$field['key']], $field);
                    $placed[$field['key']] = true;
                }
                $fields[] = $field;
            }
            $sections[] = [...$section, 'fields' => $fields];
        }
        foreach (FormFields::SECTIONS as $key) {
            if (! in_array($key, array_column($sections, 'key'), true)) {
                $sections[] = ['key' => $key, 'system' => true, 'title' => null, 'note' => null, 'fields' => []];
            }
        }
        foreach ($known as $key => $field) {
            if (! isset($placed[$key])) {
                $at = (int) array_search($field['section'], array_column($sections, 'key'), true);
                $new = $this->system($key, $field, $saved === null || ($field['fixed'] ?? false) ? [] : ['visibility' => 'hidden']);
                $sections[$at]['fields'][] = $new;
            }
        }

        return ['sections' => $sections];
    }

    /**
     * @param  array<string, mixed>  $known
     * @param  array<string, mixed>  $saved
     * @return array<string, mixed>
     */
    private function system(string $key, array $known, array $saved): array
    {
        $fixed = (bool) ($known['fixed'] ?? false);

        return [
            'key' => $key,
            'system' => true,
            'type' => $known['type'],
            'fixed' => $fixed,
            'auto' => (bool) ($known['auto'] ?? false),
            'visibility' => $fixed ? 'everyone' : ($saved['visibility'] ?? $known['visibility']),
            'required' => $fixed || ($known['type'] !== 'yesno' && ($saved['required'] ?? $known['required'])),
            'label' => $saved['label'] ?? null,
            'help' => $saved['help'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  Definition  $before
     * @return Definition
     */
    private function checked(array $input, array $before): array
    {
        $known = FormFields::all();
        $oldSections = array_column($before['sections'], null, 'key');
        // Every question this madrasa ever added, so that one can be brought back but not turned into another kind.
        $oldFields = [];
        foreach (AdmissionFormVersion::query()->orderBy('version')->get() as $version) {
            foreach ($version->definition['sections'] as $section) {
                foreach ($section['fields'] as $field) {
                    if (! ($field['system'] ?? false)) {
                        $oldFields[$field['key']] = $field;
                    }
                }
            }
        }
        $sections = [];
        $used = [];
        $custom = 0;
        $refuse = fn (string $message) => throw ValidationException::withMessages(['form' => $message]);

        foreach ($input['sections'] as $section) {
            $old = $oldSections[$section['key'] ?? ''] ?? null;
            $isSystem = (bool) ($old['system'] ?? false);
            $title = $this->texts($section['title'] ?? null);
            if (! $isSystem && $title === null) {
                $refuse(__('Give every part of the form a title.'));
            }
            $key = $old['key'] ?? $this->newKey('s_');
            if (isset($used["section {$key}"])) {
                $refuse(__('The form changed in another window. Open it again.'));
            }
            $used["section {$key}"] = true;
            $fields = [];

            foreach ($section['fields'] ?? [] as $field) {
                $fieldKey = (string) ($field['key'] ?? '');
                if (isset($used[$fieldKey])) {
                    $refuse(__('The form changed in another window. Open it again.'));
                }
                if (isset($known[$fieldKey])) {
                    $used[$fieldKey] = true;
                    $fields[] = $this->system($fieldKey, $known[$fieldKey], [
                        'visibility' => $field['visibility'],
                        'required' => (bool) $field['required'],
                        'label' => $this->texts($field['label'] ?? null),
                        'help' => $this->texts($field['help'] ?? null),
                    ]);

                    continue;
                }
                $earlier = $oldFields[$fieldKey] ?? null;
                if ($earlier !== null && $earlier['type'] !== $field['type']) {
                    $refuse(__('The kind of answer of a saved question cannot be changed. Hide it and add a new one.'));
                }
                $new = $this->custom($field, $earlier, $refuse);
                $used[$new['key']] = true;
                $custom++;
                $fields[] = $new;
            }
            $sections[] = ['key' => $key, 'system' => $isSystem, 'title' => $title, 'note' => $this->texts($section['note'] ?? null), 'fields' => $fields];
        }

        if ($custom > self::MAX_CUSTOM) {
            $refuse(__('A form can have at most :count questions of your own.', ['count' => self::MAX_CUSTOM]));
        }
        foreach (array_keys($known) as $key) {
            if (! isset($used[$key])) {
                $refuse(__('The form changed in another window. Open it again.'));
            }
        }
        foreach ($oldSections as $key => $section) {
            if ($section['system'] && ! isset($used["section {$key}"])) {
                $refuse(__('The form changed in another window. Open it again.'));
            }
        }

        return ['sections' => $sections];
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>|null  $earlier
     * @return array<string, mixed>
     */
    private function custom(array $field, ?array $earlier, callable $refuse): array
    {
        $label = $this->texts($field['label'] ?? null) ?? $refuse(__('Write the question for every field you add.'));
        $new = [
            'key' => $earlier['key'] ?? $this->newKey('c_'),
            'system' => false,
            'type' => $field['type'],
            'visibility' => $field['visibility'],
            'required' => (bool) $field['required'],
            'label' => $label,
            'help' => $this->texts($field['help'] ?? null),
        ];
        if (in_array($field['type'], ['select', 'radio', 'checkbox'], true)) {
            $kept = array_column($earlier['options'] ?? [], 'value');
            $options = [];
            foreach ($field['options'] ?? [] as $option) {
                $texts = $this->texts($option['label'] ?? null) ?? $refuse(__('Write a text for every choice.'));
                $value = (string) ($option['value'] ?? '');
                $known = in_array($value, $kept, true) && ! in_array($value, array_column($options, 'value'), true);
                $options[] = ['value' => $known ? $value : $this->newKey('o_'), 'label' => $texts];
            }
            // A checkbox without choices is a plain yes or no.
            if (count($options) < ($field['type'] === 'checkbox' ? 0 : 2)) {
                $refuse(__('Give at least two choices for “:question”.', ['question' => AdmissionOptions::text($label)]));
            }
            $new['options'] = $options;
        }
        if (in_array($field['type'], ['text', 'textarea', 'number'], true)) {
            $min = $field['min'] ?? null;
            $max = $field['max'] ?? null;
            if ($min !== null && $max !== null && (int) $min > (int) $max) {
                $refuse(__('The smallest value of “:question” is above the largest.', ['question' => AdmissionOptions::text($label)]));
            }
            $new['min'] = $min === null ? null : (int) $min;
            $new['max'] = $max === null ? null : (int) $max;
        }
        if ($field['type'] === 'file') {
            $new['kinds'] = array_values(array_intersect(['jpg', 'jpeg', 'png', 'pdf'], (array) ($field['kinds'] ?? []))) ?: ['jpg', 'jpeg', 'png', 'pdf'];
            $new['max_kb'] = min(10240, max(100, (int) ($field['max_kb'] ?? 5120)));
        }

        return $new;
    }

    /**
     * @param  array<string, string|null>|null  $texts
     * @return array{en: string, ur: string, ar: string}|null
     */
    private function texts(?array $texts): ?array
    {
        $clean = ['en' => '', 'ur' => '', 'ar' => ''];
        foreach (array_keys($clean) as $language) {
            $clean[$language] = trim((string) ($texts[$language] ?? ''));
        }

        return implode('', $clean) === '' ? null : $clean;
    }

    private function newKey(string $prefix): string
    {
        return $prefix.Str::lower(Str::random(10));
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<mixed>
     */
    private function systemRules(array $field, int $tenantId, bool $family, bool $required): array
    {
        $key = $field['key'];
        $known = FormFields::all()[$key];
        $need = fn (bool $possible = true): string => $required && $possible ? 'required' : 'nullable';
        $chosen = fn (Collection $list): array => [$need($list->isNotEmpty()), 'integer', Rule::in($list->pluck('id')->all())];

        // These describe another person than the father, so they are needed only when one is named.
        if ($required && in_array($key, FormFields::guardianOnly(), true)) {
            return ['required_with:guardian_name', ...$this->systemRules($field, $tenantId, $family, false)];
        }

        return match (true) {
            $key === 'date_of_birth' => [$need(), 'date_format:Y-m-d', 'before:today', 'after:1930-01-01'],
            $key === 'current_para' => ['nullable', 'integer', 'between:1,30'],
            $key === 'academic_session_id' => $family
                // One open session needs no question; the family is then not asked.
                ? [$required && $this->options->sessions()->count() > 1 ? 'required' : 'nullable', 'integer', Rule::in($this->options->sessions()->modelKeys())]
                : ['nullable', 'integer', Rule::in($this->options->sessions(office: true)->modelKeys())],
            $key === 'branch_id' => $family
                ? [$required && $this->options->branches()->count() > 1 ? 'required' : 'nullable', 'integer', Rule::in($this->options->branches()->modelKeys())]
                : ['nullable', 'integer', Rule::in($this->options->branches(office: true)->modelKeys())],
            $key === 'department_id' => $chosen($this->options->departments(office: ! $family)),
            $key === 'class_id' => $chosen($this->classes()),
            $key === 'section_id' => $chosen($this->sections()),
            in_array($known['type'], ['select'], true) && isset($known['choices']) && FormFields::values($known['choices']) !== null => [$need(), Rule::in(FormFields::values($known['choices']))],
            str_ends_with($key, '_id') => $chosen($this->catalog($key)),
            $known['type'] === 'date' => [$need(), 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
            $known['type'] === 'mobile' => [$need(), 'string', 'max:20', ApplicationRules::mobile()],
            $known['type'] === 'cnic' => [$need(), 'string', 'max:20', ApplicationRules::cnic()],
            $known['type'] === 'email' => [$need(), 'string', 'email', 'max:'.($known['max'] ?? 150)],
            $known['type'] === 'yesno' => ['nullable', 'boolean'],
            default => [$need(), 'string', 'max:'.($known['max'] ?? 255)],
        };
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, list<mixed>>
     */
    private function customRules(array $field, bool $required): array
    {
        $name = "custom.{$field['key']}";
        $need = $required ? 'required' : 'nullable';
        $values = array_column($field['options'] ?? [], 'value');
        $between = fn (string $low, string $high, ?int $cap = null): array => array_values(array_filter([
            isset($field['min']) ? "{$low}:{$field['min']}" : null,
            isset($field['max']) ? "{$high}:{$field['max']}" : ($cap === null ? null : "{$high}:{$cap}"),
        ]));

        return match ($field['type']) {
            'text' => [$name => [$need, 'string', ...$between('min', 'max', 255), 'max:255']],
            'textarea' => [$name => [$need, 'string', ...$between('min', 'max', 2000), 'max:2000']],
            'number' => [$name => [$need, 'numeric', ...$between('min', 'max'), 'between:-999999999,999999999']],
            'date' => [$name => [$need, 'date_format:Y-m-d', 'after:1900-01-01', 'before:2100-01-01']],
            'email' => [$name => [$need, 'string', 'email', 'max:150']],
            'phone' => [$name => [$need, 'string', 'max:25', ApplicationRules::phone()]],
            'select', 'radio' => [$name => [$need, 'string', Rule::in($values)]],
            'checkbox' => $values === []
                // A required tick must be a yes, like an agreement.
                ? [$name => $required ? ['required', 'accepted'] : ['nullable', 'boolean']]
                : [$name => [$need, 'array', 'max:'.count($values)], "{$name}.*" => ['string', 'distinct', Rule::in($values)]],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, list<array<string, mixed>>>  $choices
     * @return array<string, mixed>|null
     */
    private function draw(array $field, array $choices): ?array
    {
        $known = $field['system'] ? FormFields::all()[$field['key']] : null;
        $drawn = [
            'key' => $field['key'],
            'system' => $field['system'],
            'type' => $field['type'],
            'label' => AdmissionOptions::text($field['label'] ?? null) ?: null,
            'help' => AdmissionOptions::text($field['help'] ?? null),
            'required' => $field['required'],
        ];
        if ($known !== null) {
            $list = isset($known['choices']) ? ($choices[$known['choices']] ?? []) : null;
            // Nothing to choose, or only one session or branch: no question.
            if ($known['type'] === 'select' && count($list ?? []) < (in_array($field['key'], ['academic_session_id', 'branch_id'], true) ? 2 : 1)) {
                return null;
            }

            return [...$drawn, ...array_filter(['options' => $list, 'max' => $known['max'] ?? null, 'when' => $known['when'] ?? null], fn ($value): bool => $value !== null)];
        }

        return [
            ...$drawn,
            ...Arr::only($field, ['min', 'max', 'kinds']),
            ...(isset($field['max_kb']) ? ['max_bytes' => $field['max_kb'] * 1024] : []),
            ...(isset($field['options']) ? ['options' => array_map(fn (array $option): array => ['value' => $option['value'], 'label' => AdmissionOptions::text($option['label'])], $field['options'])] : []),
        ];
    }

    /**
     * A choice with "only" is offered when the named answer matches, or when
     * that answer has not been given.
     *
     * @return array<string, list<array{value: string, label: string|null, only?: array<string, string>}>>
     */
    private function choices(bool $family, ?User $user): array
    {
        $plain = fn (string $name): array => array_map(fn (string $value): array => ['value' => $value, 'label' => null], FormFields::values($name) ?? []);
        $named = fn (Collection $list): array => array_values($list->map(fn (AcademicSession|Branch $item): array => ['value' => (string) $item->id, 'label' => $item->name])->all());
        $local = fn (Collection $list): array => array_values($list->map(fn (AdmissionCatalog $item): array => ['value' => (string) $item->id, 'label' => $item->localName()])->all());
        $only = fn (array $pairs): array => ($pairs = array_filter($pairs)) === [] ? [] : ['only' => array_map(strval(...), $pairs)];
        $limit = $user === null ? null : app(StudentAccess::class)->branchLimit($user);
        $branches = $limit === null ? $this->options->branches(! $family) : new Collection;
        $here = fn (?int $branch): bool => $limit === null || $branch === null || $branch === $limit;

        return [
            'gender' => $plain('gender'),
            'hifz' => $plain('hifz'),
            'sources' => $plain('sources'),
            'sessions' => $named($this->options->sessions(! $family)),
            'branches' => $named($branches),
            'departments' => $local($this->options->departments(! $family)),
            'classes' => array_values($this->classes()->filter(fn (MadrasaClass $class): bool => $here($class->branch_id === null ? null : (int) $class->branch_id))
                ->map(fn (MadrasaClass $class): array => ['value' => (string) $class->id, 'label' => $class->name, ...$only(['department_id' => $class->department_id, 'branch_id' => $class->branch_id])])->all()),
            'sections' => $family ? [] : array_values($this->sections()->filter(fn (StudentSection $section): bool => $here($section->branch_id === null ? null : (int) $section->branch_id))
                ->map(fn (StudentSection $section): array => ['value' => (string) $section->id, 'label' => $section->name, 'only' => ['class_id' => (string) $section->class_id]])->all()),
            'blood_groups' => $local($this->catalog('blood_group_id')),
            'provinces' => $local($this->catalog('province_id')),
            'tajweed_levels' => $local($this->catalog('tajweed_level_id')),
            // Suggestions while typing, not a fixed list.
            'cities' => $this->suggestions(AdmissionCity::class),
            'districts' => $this->suggestions(AdmissionDistrict::class),
        ];
    }

    /** @return Collection<int, MadrasaClass> */
    private function classes(): Collection
    {
        return MadrasaClass::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'department_id', 'branch_id']);
    }

    /** @return Collection<int, StudentSection> */
    private function sections(): Collection
    {
        return StudentSection::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'class_id', 'branch_id']);
    }

    /** @return Collection<int, AdmissionCatalog> */
    private function catalog(string $key): Collection
    {
        /** @var class-string<AdmissionCatalog> $model */
        $model = match ($key) {
            'blood_group_id' => AdmissionBloodGroup::class,
            'province_id' => AdmissionProvince::class,
            'tajweed_level_id' => AdmissionTajweedLevel::class,
            default => AdmissionDepartment::class,
        };

        return $model::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * @param  class-string<AdmissionCatalog>  $model
     * @return list<array{value: string, label: string}>
     */
    private function suggestions(string $model): array
    {
        return array_values($model::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->limit(300)->get()
            ->map(fn (AdmissionCatalog $item): array => ['value' => $item->localName(), 'label' => $item->localName()])->all());
    }

    /**
     * An answer to a question of the madrasa's own, in words.
     *
     * @param  array<string, mixed>  $field
     */
    private function said(array $field, mixed $answer): string|bool|null
    {
        if ($answer === null) {
            return null;
        }
        $options = array_column($field['options'] ?? [], 'label', 'value');
        if ($options === []) {
            return $field['type'] === 'checkbox' ? (bool) $answer : (string) $answer;
        }

        return implode('، ', array_map(fn (mixed $value): string => AdmissionOptions::text($options[$value] ?? null) ?: (string) $value, (array) $answer));
    }
}
