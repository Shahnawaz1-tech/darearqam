<?php

namespace App\Services;

use App\Models\User;
use App\Models\WifaqEntry;
use App\Models\WifaqMark;
use App\Models\WifaqPaper;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The subjects of a Wifaq darja in one year, typed from Wifaq's own date sheet
 * or result. They belong to the whole madrasa, so all branches share them.
 */
class WifaqPapers
{
    public function __construct(private readonly WifaqSheet $sheet, private readonly WifaqSpreadsheet $spreadsheet) {}

    /** @return Collection<int, WifaqPaper> */
    public static function of(int $year, string $level): Collection
    {
        return WifaqPaper::query()->where('year', $year)->where('level', $level)->orderBy('position')->orderBy('id')->get();
    }

    /**
     * The subjects of the last year that had some, to start this year with.
     *
     * @return list<array{name: string, total: int}>
     */
    public static function suggested(int $year, string $level): array
    {
        $last = WifaqPaper::query()->where('level', $level)->where('year', '<', $year)->max('year');

        return $last === null ? [] : array_values(self::of((int) $last, $level)
            ->map(fn (WifaqPaper $paper): array => ['name' => $paper->name, 'total' => $paper->total_marks])->all());
    }

    /**
     * Save the list as it is on the screen: new, changed and removed subjects.
     * Marks are never lost by it, and published results do not change.
     *
     * @param  list<array{id: int|null, name: string, total: int}>  $papers
     * @param  array<int, int>  $visible  Entries of this exam that the person may see
     */
    public function save(int $year, string $level, array $papers, array $visible, User $user): void
    {
        try {
            $this->store($year, $level, $papers, $visible, $user);
        } catch (UniqueConstraintViolationException) {
            // Names the database finds equal, or the same list saved twice at once.
            throw ValidationException::withMessages(['papers' => __('Two subjects have the same name. Reload the page and check the list.')]);
        }
    }

    /**
     * @param  list<array{id: int|null, name: string, total: int}>  $papers
     * @param  array<int, int>  $visible
     */
    private function store(int $year, string $level, array $papers, array $visible, User $user): void
    {
        DB::transaction(function () use ($year, $level, $papers, $visible, $user): void {
            // The same lock as saving marks, so no mark comes in meanwhile.
            $entries = WifaqEntry::query()->where('year', $year)->where('level', $level)->lockForUpdate()->get()->keyBy('id');
            $there = WifaqPaper::query()->where('year', $year)->where('level', $level)->lockForUpdate()->get()->keyBy('id');
            $marks = WifaqMark::query()->whereIn('wifaq_paper_id', $there->modelKeys())->get()->groupBy('wifaq_paper_id');
            $this->checkNames($papers);

            $kept = array_filter(array_column($papers, 'id'));
            if (array_diff($kept, $there->modelKeys()) !== []) {
                throw ValidationException::withMessages(['papers' => __('These subjects were changed by someone else. Reload the page and try again.')]);
            }
            $given = collect($papers)->whereNotNull('id')->keyBy('id');
            $resized = [];
            foreach ($there as $paper) {
                $own = $marks->get($paper->id);
                $now = $given->get($paper->id);
                if ($own === null || ($now !== null && $now['name'] === $paper->name && $now['total'] === $paper->total_marks)) {
                    continue;
                }
                $refuse = fn (string $message): never => throw ValidationException::withMessages(['papers' => $message]);
                if ($own->pluck('wifaq_entry_id')->diff($visible)->isNotEmpty()) {
                    $refuse(__('Another branch has marks in :subject. Only the main office can change it.', ['subject' => $paper->name]));
                }
                if ($now === null) {
                    $refuse(__(':subject has marks, so it cannot be removed. Clear its marks first.', ['subject' => $paper->name]));
                }
                if ($own->contains(fn (WifaqMark $mark): bool => $entries->get($mark->wifaq_entry_id)?->published_at !== null)) {
                    $refuse(__('Results with :subject are published. Unpublish them to change it.', ['subject' => $paper->name]));
                }
                if ($now['total'] < (int) $own->max('marks_obtained')) {
                    $refuse(__('A student already has more marks in :subject than this total.', ['subject' => $paper->name]));
                }
                if ($now['total'] !== $paper->total_marks) {
                    $resized = [...$resized, ...$own->pluck('wifaq_entry_id')->all()];
                }
            }

            WifaqPaper::query()->whereKey($there->except($kept)->modelKeys())->delete();
            // Two subjects may swap their names, which are unique at every moment.
            foreach ($there->only($kept) as $paper) {
                if ($given[$paper->id]['name'] !== $paper->name) {
                    WifaqPaper::query()->whereKey($paper->id)->update(['name' => "~{$paper->id}"]);
                }
            }
            foreach ($papers as $position => $paper) {
                $row = $paper['id'] === null ? new WifaqPaper(['year' => $year, 'level' => $level]) : WifaqPaper::query()->findOrFail($paper['id']);
                $row->fill(['name' => $paper['name'], 'total_marks' => $paper['total'], 'position' => $position])->save();
            }
            foreach (array_unique($resized) as $entryId) {
                $this->sheet->countAgain($entries[$entryId], $user);
            }
        });
    }

    /** @param list<array{id: int|null, name: string, total: int}> $papers */
    private function checkNames(array $papers): void
    {
        $names = [];
        foreach ($papers as $index => $paper) {
            $name = mb_strtolower($paper['name']);
            if (isset($names[$name])) {
                throw ValidationException::withMessages(["papers.{$index}.name" => __('This subject is on the list twice.')]);
            }
            // The spreadsheet has a column for each subject beside its own ones.
            if ($this->spreadsheet->isHeading($paper['name'])) {
                throw ValidationException::withMessages(["papers.{$index}.name" => __('The spreadsheet has a column with this name. Choose another name for the subject.')]);
            }
            $names[$name] = true;
        }
    }
}
