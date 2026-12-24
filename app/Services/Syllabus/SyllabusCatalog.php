<?php

namespace App\Services\Syllabus;

use App\Models\Syllabus;
use App\Models\SyllabusProgram;

/** The programs, units and kinds of teaching a syllabus can have. */
class SyllabusCatalog
{
    /**
     * What each built-in program starts with. "kinds" is what a teacher can
     * record; the first one is new teaching. "quality" asks how it went.
     */
    public const PROGRAMS = [
        'general' => ['measure' => 'lesson', 'kinds' => ['lesson', 'revision'], 'quality' => false],
        'dars' => ['measure' => 'lesson', 'kinds' => ['lesson', 'revision'], 'quality' => false],
        'hifz' => ['measure' => 'para', 'kinds' => ['sabaq', 'sabqi', 'manzil'], 'quality' => true],
        'nazra' => ['measure' => 'para', 'kinds' => ['lesson', 'revision'], 'quality' => true],
        'tajweed' => ['measure' => 'topic', 'kinds' => ['lesson', 'practice', 'assessment', 'revision'], 'quality' => true],
    ];

    public const MEASURES = ['lesson', 'chapter', 'page', 'topic', 'surah', 'ayat', 'para', 'custom'];

    public const KINDS = ['lesson', 'sabaq', 'revision', 'sabqi', 'manzil', 'practice', 'assessment'];

    /** New teaching: always adds to the coverage. */
    public const NEW = ['lesson', 'sabaq'];

    /** Going over it again: adds only where the syllabus says so. */
    public const REPEAT = ['revision', 'sabqi', 'manzil'];

    public const QUALITY = ['excellent', 'good', 'needs_work', 'weak'];

    /** @return list<string> */
    public static function kinds(string $program): array
    {
        return self::PROGRAMS[$program]['kinds'] ?? self::PROGRAMS['general']['kinds'];
    }

    public static function counts(string $kind, bool $revisionCounts): bool
    {
        return in_array($kind, self::NEW, true) || ($revisionCounts && in_array($kind, self::REPEAT, true));
    }

    /** "Pages" for a report: the madrasa's own word, or the name of the measure. */
    public static function unit(string $measure, ?string $label): string
    {
        return $label !== null && $label !== '' ? $label : match ($measure) {
            'lesson' => (string) __('Lessons'),
            'chapter' => (string) __('Chapters'),
            'page' => (string) __('Pages'),
            'topic' => (string) __('Topics'),
            'surah' => (string) __('Surahs'),
            'ayat' => (string) __('Ayat'),
            'para' => (string) __('Paras'),
            default => (string) __('Units'),
        };
    }

    public static function kindName(string $kind): string
    {
        return match ($kind) {
            'sabaq' => (string) __('Sabaq (new lesson)'),
            'sabqi' => (string) __('Sabqi (recent revision)'),
            'manzil' => (string) __('Manzil (old revision)'),
            'revision' => (string) __('Revision'),
            'practice' => (string) __('Practice'),
            'assessment' => (string) __('Assessment'),
            default => (string) __('New lesson'),
        };
    }

    public static function programName(Syllabus $syllabus): string
    {
        return $syllabus->ownProgram->name ?? match ($syllabus->program) {
            'hifz' => (string) __('Hifz'),
            'nazra' => (string) __('Nazra'),
            'tajweed' => (string) __('Tajweed'),
            'dars' => (string) __('Dars-e-Nizami'),
            default => (string) __('General subject'),
        };
    }

    /**
     * What a form offers: the built-in programs, then the madrasa's own.
     *
     * @return list<array{key: string, program: string, program_id: int|null, name: string|null, measure: string, unit_label: string|null}>
     */
    public function programs(): array
    {
        $own = SyllabusProgram::query()->where('is_active', true)->orderBy('name')->get()
            ->map(fn (SyllabusProgram $program): array => [
                'key' => "own:{$program->id}", 'program' => $program->behaves_like, 'program_id' => $program->id,
                'name' => $program->name, 'measure' => $program->measure, 'unit_label' => $program->unit_label,
            ])->all();

        return [
            ...array_map(fn (string $key): array => [
                'key' => $key, 'program' => $key, 'program_id' => null, 'name' => null,
                'measure' => self::PROGRAMS[$key]['measure'], 'unit_label' => null,
            ], array_keys(self::PROGRAMS)),
            ...array_values($own),
        ];
    }

    /**
     * Ready outlines to begin with. Everything in them can be changed.
     *
     * @return list<array{title: string, measure: string, quantity?: int, children?: list<array{title: string, measure: string, quantity?: int}>}>
     */
    public static function starter(string $program): array
    {
        return match ($program) {
            'hifz', 'nazra' => array_map(fn (int $para): array => ['title' => (string) __('Para :number', ['number' => $para]), 'measure' => 'para'], range(1, 30)),
            'tajweed' => [
                ['title' => (string) __('Makharij (places of the letters)'), 'measure' => 'topic', 'children' => self::topics([
                    (string) __('Throat letters'), (string) __('Tongue letters'), (string) __('Lip letters'), (string) __('Practice of the letters'),
                ])],
                ['title' => (string) __('Sifaat (qualities of the letters)'), 'measure' => 'topic', 'children' => self::topics([
                    (string) __('Heavy and light letters'), (string) __('Qalqalah'),
                ])],
                ['title' => (string) __('Noon sakin and tanween'), 'measure' => 'topic', 'children' => self::topics([
                    (string) __('Izhar'), (string) __('Idgham'), (string) __('Iqlab'), (string) __('Ikhfa'),
                ])],
                ['title' => (string) __('Rules of madd'), 'measure' => 'topic'],
                ['title' => (string) __('Rules of waqf (stopping)'), 'measure' => 'topic'],
            ],
            default => [],
        };
    }

    /**
     * @param  list<string>  $titles
     * @return list<array{title: string, measure: string}>
     */
    private static function topics(array $titles): array
    {
        return array_map(fn (string $title): array => ['title' => $title, 'measure' => 'topic'], $titles);
    }
}
