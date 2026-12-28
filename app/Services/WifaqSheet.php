<?php

namespace App\Services;

use App\Models\Student;
use App\Models\StudentActivityLog;
use App\Models\User;
use App\Models\WifaqEntry;
use App\Models\WifaqMark;
use App\Models\WifaqPaper;
use App\Support\Wifaq;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saves Wifaq numbers and results, whether typed on screen or read from a
 * spreadsheet. Only the fields given for a row are touched, and either every
 * row is saved or none is. Callers pass only entries the person may see.
 *
 * Where marks are given subject by subject, the totals are always their sum.
 *
 * @phpstan-type PaperMark array{marks: int|null, absent: bool}
 */
class WifaqSheet
{
    /** Fields of the entry that the website shows, so publishing locks them. */
    private const PUBLIC_FIELDS = ['roll_number', 'marks_obtained', 'marks_total', 'grade', 'outcome'];

    /**
     * @param  Collection<int, WifaqEntry>  $entries  keyed by id, with their students
     * @param  array<int, array<string, mixed>>  $changes  entry id => field => value; `papers` is paper id => marks, "absent" or nothing
     * @return array{saved: int, errors: array<int, array<string, string>>}
     */
    public function apply(Collection $entries, array $changes, User $user): array
    {
        return DB::transaction(function () use ($entries, $changes, $user): array {
            // As they are now, not as they were when the page was opened.
            foreach (WifaqEntry::query()->whereKey($entries->modelKeys())->lockForUpdate()->get() as $locked) {
                $entries->get($locked->id)?->setRawAttributes($locked->getAttributes(), true);
            }
            $papers = WifaqPaper::query()->whereIn('year', $entries->pluck('year')->unique())->whereIn('level', $entries->pluck('level')->unique())->get();
            $marks = WifaqMark::query()->whereIn('wifaq_entry_id', array_keys($changes))->orderBy('wifaq_paper_id')->get()->groupBy('wifaq_entry_id');
            $plan = [];
            $errors = [];
            $registrations = [];
            $rolls = [];

            foreach ($changes as $id => $given) {
                $entry = $entries->get($id);
                if ($entry === null || $entry->student === null) {
                    continue;
                }
                /** @var array<int, PaperMark> $had */
                $had = $marks->get($entry->id)?->mapWithKeys(fn (WifaqMark $mark): array => [$mark->wifaq_paper_id => ['marks' => $mark->marks_obtained, 'absent' => $mark->is_absent]])->all() ?? [];
                $own = $papers->where('year', $entry->year)->where('level', $entry->level)->keyBy('id');
                [$has, $given, $paperError] = $this->subjects($entry, $own, $had, $given);
                [$entryChange, $registration, $rowErrors] = $this->check($entry, $given);
                if ($paperError !== null) {
                    $rowErrors = ['papers' => $paperError, ...$rowErrors];
                }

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
                    $plan[] = [$entry, $entryChange, $registration, $had, $has, $own];
                }
            }

            if ($errors !== []) {
                return ['saved' => 0, 'errors' => $errors];
            }

            $saved = 0;
            foreach ($plan as [$entry, $entryChange, $registration, $had, $has, $own]) {
                $marksChanged = $had !== $has;
                if ($marksChanged) {
                    WifaqMark::query()->where('wifaq_entry_id', $entry->id)->whereIn('wifaq_paper_id', array_keys(array_diff_key($had, $has)))->delete();
                    foreach ($has as $paperId => $mark) {
                        if (($had[$paperId] ?? null) !== $mark) {
                            WifaqMark::query()->updateOrCreate(['wifaq_entry_id' => $entry->id, 'wifaq_paper_id' => $paperId], ['marks_obtained' => $mark['marks'], 'is_absent' => $mark['absent']]);
                        }
                    }
                    $named = fn (array $list): array => collect($list)->mapWithKeys(fn (array $mark, int $id): array => [$own[$id]->name => $mark['absent'] ? 'absent' : $mark['marks']])->all();
                    $this->log($entry, $user, 'wifaq_marks', ['before' => $named($had), 'after' => $named($has)]);
                }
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

                $saved += $changed !== [] || $numberChanged || $marksChanged ? 1 : 0;
            }

            return ['saved' => $saved, 'errors' => []];
        });
    }

    /** The total of an entry again, after the total of one of its subjects was changed. */
    public function countAgain(WifaqEntry $entry, User $user): void
    {
        $marks = WifaqMark::query()->with('paper')->where('wifaq_entry_id', $entry->id)->get();
        $before = $entry->marks_total;
        $entry->update(['marks_total' => (int) $marks->sum(fn (WifaqMark $mark): int => $mark->paper->total_marks ?? 0)]);
        $this->log($entry, $user, 'wifaq_result', ['before' => ['marks_total' => $before], 'after' => ['marks_total' => $entry->marks_total]]);
    }

    /**
     * The marks by subject after the change, and the totals that follow from them.
     *
     * @param  Collection<int, WifaqPaper>  $papers  by id
     * @param  array<int, PaperMark>  $had
     * @param  array<string, mixed>  $given
     * @return array{0: array<int, PaperMark>, 1: array<string, mixed>, 2: string|null} marks, given with the totals, an error
     */
    private function subjects(WifaqEntry $entry, Collection $papers, array $had, array $given): array
    {
        $has = $had;
        $error = null;
        foreach ((array) ($given['papers'] ?? []) as $paperId => $value) {
            $paper = $papers->get($paperId);
            $value = mb_strtolower(trim((string) $value));
            if ($paper === null) {
                $error = (string) __('This subject is not part of this darja.');
            } elseif ($value === '') {
                unset($has[$paperId]);
            } elseif ($value === 'absent') {
                $has[$paperId] = ['marks' => null, 'absent' => true];
            } elseif (! ctype_digit($value) || (int) $value > $paper->total_marks) {
                $error = (string) __(':subject: enter a whole number from 0 to :total.', ['subject' => $paper->name, 'total' => $paper->total_marks]);
            } else {
                $has[$paperId] = ['marks' => (int) $value, 'absent' => false];
            }
        }
        unset($given['papers']);
        ksort($has);
        if ($error !== null) {
            return [$has, $given, $error];
        }
        if ($had !== $has && $entry->published_at !== null) {
            return [$has, $given, (string) __('This result is published. Unpublish it to correct it.')];
        }
        if ($has === []) {
            // The last subject was cleared, and nobody typed a total instead.
            return [$has, $had === [] ? $given : ['marks_obtained' => null, 'marks_total' => null, ...$given], null];
        }

        $sums = [
            'marks_obtained' => array_sum(array_column($has, 'marks')),
            'marks_total' => (int) $papers->only(array_keys($has))->sum('total_marks'),
        ];
        foreach ($sums as $field => $sum) {
            $typed = trim((string) ($given[$field] ?? ''));
            // An old total still standing in a spreadsheet is not something new.
            if ($typed !== '' && $typed !== (string) $sum && $typed !== (string) $entry->{$field}) {
                $error = (string) __('The marks by subject add up to :obtained out of :total.', ['obtained' => $sums['marks_obtained'], 'total' => $sums['marks_total']]);
            }
        }

        return [$has, [...$given, ...$sums], $error];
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
