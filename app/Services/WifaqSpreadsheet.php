<?php

namespace App\Services;

use App\Models\User;
use App\Models\WifaqEntry;
use App\Models\WifaqPaper;
use App\Support\Wifaq;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Rows;

/**
 * The Wifaq list as a CSV file. The downloaded file can be filled in and
 * uploaded again: columns are matched by their heading in any language the app
 * speaks, and an empty cell changes nothing. Each subject of the darja has a
 * column of its own.
 */
class WifaqSpreadsheet
{
    private const MAX_ROWS = 2000;

    /** Column => heading, in the order of the file. */
    private const COLUMNS = [
        'id' => 'List ID (do not change)',
        'number' => 'Admission number',
        'name' => 'Name',
        'father' => 'Father name',
        'gender' => 'Gender',
        'dateOfBirth' => 'Date of birth',
        'bForm' => 'B-form or CNIC',
        'registration' => 'Wifaq registration number',
        'roll_number' => 'Wifaq roll number',
        'marks_obtained' => 'Marks obtained',
        'marks_total' => 'Total marks',
        'grade' => 'Grade',
        'outcome' => 'Result',
        'missing' => 'Missing',
    ];

    /** The columns an upload may change. */
    private const EDITABLE = ['registration', 'roll_number', 'marks_obtained', 'marks_total', 'grade', 'outcome'];

    private const LOCALES = ['en', 'ur', 'ar'];

    public function __construct(private readonly WifaqSheet $sheet) {}

    /**
     * @param  Collection<int, WifaqPaper>  $papers
     * @return list<string>
     */
    public function headings(Collection $papers): array
    {
        return $this->withPapers(array_values(array_map(fn (string $heading): string => (string) __($heading), self::COLUMNS)), array_values($papers->pluck('name')->all()));
    }

    /** Whether a column of the file has this name in any language already. */
    public function isHeading(string $name): bool
    {
        return isset($this->names()[mb_strtolower($name)]);
    }

    /**
     * The subjects stand before the total marks.
     *
     * @param  list<mixed>  $cells
     * @param  list<mixed>  $papers
     * @return list<mixed>
     */
    private function withPapers(array $cells, array $papers): array
    {
        array_splice($cells, (int) array_search('marks_obtained', array_keys(self::COLUMNS), true), 0, $papers);

        return $cells;
    }

    /**
     * @param  Rows<int, covariant array<string, mixed>>  $rows
     * @param  Collection<int, WifaqPaper>  $papers
     * @return list<list<mixed>>
     */
    public function rows(Rows $rows, Collection $papers): array
    {
        return array_values($rows->map(fn (array $row): array => $this->withPapers([
            $row['id'],
            $row['number'],
            $row['name'],
            $row['father'],
            match ($row['gender']) {
                'male' => (string) __('Male'),
                'female' => (string) __('Female'),
                default => '',
            },
            $row['dateOfBirth'],
            $row['bForm'],
            $row['registration'],
            $row['rollNumber'],
            $row['obtained'],
            $row['total'],
            $row['grade'],
            Wifaq::outcomeName($row['outcome']),
            implode(', ', $row['missingNames']),
        ], array_values($papers->map(fn (WifaqPaper $paper): mixed => ($row['marks'][$paper->id]['absent'] ?? false) ? (string) __('Absent') : $row['marks'][$paper->id]['marks'] ?? null)->all())))->all());
    }

    /**
     * @param  Collection<int, WifaqEntry>  $entries  those the person may see in this darja, with students
     * @param  Collection<int, WifaqPaper>  $papers
     * @return array{saved: int, errors: list<string>}
     */
    public function import(string $path, Collection $entries, Collection $papers, User $user): array
    {
        $lines = $this->read($path);
        if ($lines === null) {
            return $this->failed(__('The file could not be read. Save it as CSV (UTF-8) and try again.'));
        }

        $columns = $this->columnsOf($lines[0] ?? []);
        $editable = array_intersect_key($columns, array_flip(self::EDITABLE));
        $subjects = $this->subjectsOf($lines[0] ?? [], $papers);
        if (($editable === [] && $subjects === []) || ! (isset($columns['id']) || isset($columns['number']) || isset($columns['roll_number']))) {
            return $this->failed(__('The first row must have the headings of the downloaded list.'));
        }
        if (count($lines) - 1 > self::MAX_ROWS) {
            return $this->failed(__('The file has too many rows.'));
        }

        $byId = $entries->keyBy('id');
        $changes = [];
        $lineOf = [];
        $errors = [];

        foreach (array_slice($lines, 1, preserve_keys: true) as $index => $cells) {
            $line = $index + 1;
            $cell = fn (string $column): string => isset($columns[$column]) ? $this->clean($cells[$columns[$column]] ?? '') : '';

            $given = [];
            foreach (array_keys($editable) as $column) {
                if ($cell($column) !== '') {
                    $given[$column] = $column === 'outcome' ? $this->outcome($cell($column)) : $cell($column);
                }
            }
            foreach ($subjects as $paperId => $position) {
                $value = $this->clean($cells[$position] ?? '');
                if ($value !== '') {
                    $given['papers'][$paperId] = $this->isAbsent($value) ? 'absent' : $value;
                }
            }
            if ($given === []) {
                continue;
            }

            $entry = $this->match($entries, $byId, $cell('id'), $cell('number'), $cell('roll_number'));
            if ($entry === null) {
                $errors[] = __('Row :row: no student on this list matches it.', ['row' => $line]);
            } elseif (isset($changes[$entry->id])) {
                $errors[] = __('Row :row: the same student appears twice.', ['row' => $line]);
            } else {
                $changes[$entry->id] = $given;
                $lineOf[$entry->id] = $line;
            }
        }

        if ($errors === [] && $changes === []) {
            return $this->failed(__('The file has nothing to save.'));
        }
        if ($errors !== []) {
            return ['saved' => 0, 'errors' => $errors];
        }

        $result = $this->sheet->apply($byId, $changes, $user);
        foreach ($result['errors'] as $id => $fields) {
            $errors[] = __('Row :row:', ['row' => $lineOf[$id]]).' '.implode(' ', $fields);
        }

        return ['saved' => $result['saved'], 'errors' => $errors];
    }

    /** @return array{saved: int, errors: list<string>} */
    private function failed(mixed $message): array
    {
        return ['saved' => 0, 'errors' => [(string) $message]];
    }

    /** @return list<list<string|null>>|null */
    private function read(string $path): ?array
    {
        $text = file_get_contents($path);
        if ($text === false || $text === '') {
            return null;
        }
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if ($text === null || ! mb_check_encoding($text, 'UTF-8')) {
            // A spreadsheet saved in an old code page. Its numbers still read.
            $text = mb_convert_encoding((string) $text, 'UTF-8', 'Windows-1252');
        }

        $first = strtok($text, "\r\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn (string $mark): int => substr_count($first, $mark))->first();

        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            return null;
        }
        fwrite($stream, $text);
        rewind($stream);
        $lines = [];
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false && count($lines) <= self::MAX_ROWS + 1) {
            $lines[] = $cells;
        }
        fclose($stream);

        return $lines;
    }

    /**
     * @param  list<string|null>  $headings
     * @return array<string, int> column => position
     */
    private function columnsOf(array $headings): array
    {
        $names = $this->names();
        $found = [];
        foreach ($headings as $position => $heading) {
            $column = $names[mb_strtolower($this->clean($heading))] ?? null;
            if ($column !== null) {
                $found[$column] ??= $position;
            }
        }

        return $found;
    }

    /** @return array<string, string> every heading in every language => its column */
    private function names(): array
    {
        $names = [];
        foreach (self::COLUMNS as $column => $heading) {
            foreach (self::LOCALES as $locale) {
                $names[mb_strtolower((string) __($heading, [], $locale))] = $column;
            }
        }

        return $names;
    }

    /**
     * @param  list<string|null>  $headings
     * @param  Collection<int, WifaqPaper>  $papers
     * @return array<int, int> paper id => position
     */
    private function subjectsOf(array $headings, Collection $papers): array
    {
        $ids = $papers->mapWithKeys(fn (WifaqPaper $paper): array => [mb_strtolower($paper->name) => $paper->id]);
        $found = [];
        foreach ($headings as $position => $heading) {
            $id = $ids[mb_strtolower($this->clean($heading))] ?? null;
            if ($id !== null) {
                $found[$id] ??= $position;
            }
        }

        return $found;
    }

    /** A, or "absent" in any of the app's languages. */
    private function isAbsent(string $word): bool
    {
        $word = mb_strtolower($word);

        return in_array($word, ['a', 'ab', 'غ', 'absent'], true)
            || in_array($word, array_map(fn (string $locale): string => mb_strtolower((string) __('Absent', [], $locale)), self::LOCALES), true);
    }

    /** A cell without spaces, and without the quote put before formulas. */
    private function clean(?string $value): string
    {
        $value = trim((string) $value);

        return preg_match('/^\'[=+\-@]/', $value) === 1 ? substr($value, 1) : $value;
    }

    /** The result word in any of the app's languages; anything else is refused later. */
    private function outcome(string $word): string
    {
        $word = mb_strtolower($word);
        foreach (Wifaq::OUTCOMES as $outcome) {
            $english = ['passed' => 'Pass', 'supplementary' => 'Supplementary', 'failed' => 'Fail', 'absent' => 'Absent'][$outcome];
            foreach (self::LOCALES as $locale) {
                if ($word === $outcome || $word === mb_strtolower((string) __($english, [], $locale))) {
                    return $outcome;
                }
            }
        }

        return $word;
    }

    /**
     * The entry a row is about: by list ID, else admission number, else roll number.
     *
     * @param  Collection<int, WifaqEntry>  $entries
     * @param  Collection<int|string, WifaqEntry>  $byId
     */
    private function match(Collection $entries, Collection $byId, string $id, string $number, string $roll): ?WifaqEntry
    {
        if ($id !== '') {
            return ctype_digit($id) ? $byId->get((int) $id) : null;
        }

        $found = $number !== ''
            ? $entries->filter(fn (WifaqEntry $entry): bool => in_array($number, [(string) $entry->student?->admission_number, (string) $entry->student?->roll_number], true))
            : $entries->filter(fn (WifaqEntry $entry): bool => $roll !== '' && $entry->roll_number === $roll);

        return $found->count() === 1 ? $found->first() : null;
    }
}
