<?php

namespace App\Services\Attendance;

/** The words of an alert, in the language of the madrasa. */
class AlertText
{
    /** One short sentence for a parent: who, what and when. */
    public static function message(string $type, string $student, string $date, string $session, int $occurrences, int $days, string $locale): string
    {
        $words = ['name' => $student, 'date' => $date, 'session' => $session, 'count' => $occurrences, 'days' => $days];

        return (string) match ($type) {
            'absent_today' => __(':name was marked absent on :date (:session).', $words, $locale),
            'late_today' => __(':name came late on :date (:session).', $words, $locale),
            'leave_today' => __(':name is on leave on :date (:session).', $words, $locale),
            'left_early' => __(':name left early on :date (:session).', $words, $locale),
            'late' => __(':name was late :count times in the last :days days. Latest: :date (:session).', $words, $locale),
            'consecutive' => __(':name has been absent :count days in a row, up to :date.', $words, $locale),
            'low' => __('The attendance of :name is :count percent over the last :days days.', $words, $locale),
            default => __(':name was absent :count times in the last :days days. Latest: :date (:session).', $words, $locale),
        };
    }

    /**
     * Parents read first what happened that day, and only then how often that was.
     *
     * @return array{title: string, text: string, day: string} The day is the type without the counting.
     */
    public static function family(string $type, bool $isToday, string $student, string $date, string $session, int $occurrences, int $days, string $locale): array
    {
        $day = ['absent' => 'absent_today', 'late' => 'late_today'][$type] ?? $type;
        $often = ['count' => $occurrences, 'days' => $days];

        return [
            'day' => $day,
            'title' => $day === 'absent_today' && ! $isToday ? (string) __('Absent', [], $locale) : self::title($day, $locale),
            'text' => self::message($day, $student, $date, $session, $occurrences, $days, $locale).match ($type) {
                'absent' => ' '.__('Absences in the last :days days: :count.', $often, $locale),
                'late' => ' '.__('Late arrivals in the last :days days: :count.', $often, $locale),
                default => '',
            },
        ];
    }

    /**
     * The same as a short letter, for the ways that have room for it.
     *
     * @param  string  $place  The class, with the section where there is one.
     */
    public static function letter(string $type, string $student, string $place, string $date, string $session, string $madrasa, string $locale): ?string
    {
        $words = ['name' => $student, 'class' => $place, 'date' => $date, 'session' => $session, 'madrasa' => $madrasa];

        return $place === '' ? null : match ($type) {
            'absent_today' => (string) __("Assalamu Alaikum,\n\nYour child :name, studying in :class, was marked absent today (:date) during :session.\n\nIf your child is on approved leave, please ignore this message.\n\n:madrasa", $words, $locale),
            'late_today' => (string) __("Assalamu Alaikum,\n\nYour child :name, studying in :class, came late today (:date) to :session.\n\n:madrasa", $words, $locale),
            default => null,
        };
    }

    public static function title(string $type, string $locale): string
    {
        return (string) match ($type) {
            'absent_today' => __('Absent today', [], $locale),
            'late_today' => __('Came late', [], $locale),
            'leave_today' => __('On leave today', [], $locale),
            'left_early' => __('Left early', [], $locale),
            'consecutive' => __('Absent several days in a row', [], $locale),
            'low' => __('Low attendance', [], $locale),
            default => __('Repeated attendance issue', [], $locale),
        };
    }

    /** What a WhatsApp template gets as "status". */
    public static function status(string $type, int $occurrences, string $locale): string
    {
        return (string) match ($type) {
            'late', 'late_today' => __('Late', [], $locale),
            'leave_today' => __('Leave', [], $locale),
            'left_early' => __('Left early', [], $locale),
            'low' => __('Low attendance', [], $locale)." ({$occurrences}%)",
            default => __('Absent', [], $locale),
        };
    }
}
