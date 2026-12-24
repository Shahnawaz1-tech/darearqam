<?php

namespace App\Services;

use App\Models\Student;
use App\Models\StudentActivityLog;
use App\Models\User;
use App\Models\WifaqEntry;
use App\Support\Wifaq;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saves Wifaq numbers and results, whether typed on screen or read from a
 * spreadsheet. Only the fields given for a row are touched, and either every
 * row is saved or none is. Callers pass only entries the person may see.
 */
class WifaqSheet
{
    /** Fields of the entry that the website shows, so publishing locks them. */
    private const PUBLIC_FIELDS = ['roll_number', 'marks_obtained', 'marks_total', 'grade', 'outcome'];

    /**
     * @param  Collection<int, WifaqEntry>  $entries  keyed by id, with their students
     * @param  array<int, array<string, mixed>>  $changes  entry id => field => value
     * @return array{saved: int, errors: array<int, array<string, string>>}
     */
    public function apply(Collection $entries, array $changes, User $user): array
    {
        return DB::transaction(function () use ($entries, $changes, $user): array {
            WifaqEntry::query()->whereKey($entries->modelKeys())->lockForUpdate()->get(['id']);
            $plan = [];
            $errors = [];
            $registrations = [];
            $rolls = [];

            foreach ($changes as $id => $given) {
                $entry = $entries->get($id);
                if ($entry === null || $entry->student === null) {
                    continue;
                }
                [$entryChange, $registration, $rowErrors] = $this->check($entry, $given);

                if ($registration !== false && $registration !== null) {
                    $taken = isset($registrations[$registration])
                        || Student::withTrashed()->where('wifaq_registration_number', $registration)->whereKeyNot($entry->student_id)->exists();
                    if ($taken) {
                        $rowErrors['registration'] = __('Another student has this registration number.');
                    }
                    $registrations[$registration] = true;
                }

                if (($roll = $entryChange['roll_number'] ?? null) !== null) {
                    // Boys and girls sit separate papers with their own numbers.
                    $key = $entry->year.'|'.$entry->level.'|'.$entry->student->gender.'|'.$roll;
                    $taken = isset($rolls[$key]) || WifaqEntry::query()
                        ->where('year', $entry->year)->where('level', $entry->level)->where('roll_number', $roll)
                        ->whereKeyNot($entry->id)
                        ->whereIn('student_id', Student::withTrashed()->where('gender', $entry->student->gender)->select('id'))
                        ->exists();
                    if ($taken) {
                        $rowErrors['roll_number'] = __('Another student in this darja has this roll number.');
                    }
                    $rolls[$key] = true;
                }

                if ($rowErrors !== []) {
                    $errors[$id] = $rowErrors;
                } else {
                    $plan[] = [$entry, $entryChange, $registration];
                }
            }

            if ($errors !== []) {
                return ['saved' => 0, 'errors' => $errors];
            }

            $saved = 0;
            foreach ($plan as [$entry, $entryChange, $registration]) {
                $before = $entry->only(array_keys($entryChange));
                $entry->fill($entryChange);
                $changed = $entry->getDirty();
                if ($changed !== []) {
                    $entry->save();
                    $this->log($entry, $user, 'wifaq_result', ['before' => array_intersect_key($before, $changed), 'after' => $changed]);
                }

                $numberChanged = $registration !== false && $entry->student->wifaq_registration_number !== $registration;
                if ($numberChanged) {
                    $this->log($entry, $user, 'wifaq_registration', ['before' => $entry->student->wifaq_registration_number, 'after' => $registration]);
                    $entry->student->forceFill(['wifaq_registration_number' => $registration])->save();
                }

                $saved += $changed !== [] || $numberChanged ? 1 : 0;
            }

            return ['saved' => $saved, 'errors' => []];
        });
    }

    /** @param array<string, mixed> $metadata */
    public function log(WifaqEntry $entry, User $user, string $action, array $metadata = []): void
    {
        StudentActivityLog::create([
            'student_id' => $entry->student_id,
            'user_id' => $user->id,
            'action' => $action,
            'description' => "Wifaq {$entry->year} {$entry->level}",
            'metadata' => $metadata,
        ]);
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array{0: array<string, mixed>, 1: string|null|false, 2: array<string, string>}
     *                                                                                        entry fields, the registration number (false when not given), errors
     */
    private function check(WifaqEntry $entry, array $given): array
    {
        $errors = [];
        $change = [];
        $text = static function (mixed $value): ?string {
            $value = trim((string) $value);

            return $value === '' ? null : $value;
        };

        foreach (['roll_number' => 30, 'grade' => 60] as $field => $max) {
            if (array_key_exists($field, $given)) {
                $value = $text($given[$field]);
                if ($value !== null && mb_strlen($value) > $max) {
                    $errors[$field] = __('This is too long.');
                }
                $change[$field] = $value;
            }
        }

        foreach (['marks_obtained', 'marks_total'] as $field) {
            if (array_key_exists($field, $given)) {
                $value = $text($given[$field]);
                if ($value !== null && (! ctype_digit($value) || (int) $value > 5000)) {
                    $errors[$field] = __('Enter a whole number from 0 to 5000.');
                }
                $change[$field] = $value === null ? null : (int) $value;
            }
        }

        if (array_key_exists('outcome', $given)) {
            $value = $text($given['outcome']);
            if ($value !== null && ! in_array($value, Wifaq::OUTCOMES, true)) {
                $errors['outcome'] = __('Choose pass, supplementary, fail or absent.');
            }
            $change['outcome'] = $value;
        }

        if ($entry->published_at !== null) {
            foreach (self::PUBLIC_FIELDS as $field) {
                if (array_key_exists($field, $change) && $change[$field] !== $entry->{$field}) {
                    $errors[$field] = __('This result is published. Unpublish it to correct it.');
                }
            }
        }

        $after = fn (string $field): mixed => array_key_exists($field, $change) ? $change[$field] : $entry->{$field};
        if ($errors === [] && $after('marks_obtained') !== null && $after('marks_total') !== null && $after('marks_obtained') > $after('marks_total')) {
            $errors['marks_obtained'] = __('Marks obtained cannot be more than the total.');
        }
        if ($errors === [] && $after('outcome') === null
            && ($after('marks_obtained') !== null || $after('marks_total') !== null || $after('grade') !== null)) {
            $errors['outcome'] = __('Choose pass, supplementary, fail or absent.');
        }

        $registration = false;
        if (array_key_exists('registration', $given)) {
            $registration = $text($given['registration']);
            if ($registration !== null && mb_strlen($registration) > 40) {
                $errors['registration'] = __('This is too long.');
            }
        }

        return [$change, $registration, $errors];
    }
}
