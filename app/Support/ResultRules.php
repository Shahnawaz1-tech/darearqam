<?php

namespace App\Support;

/**
 * How one madrasa turns marks into grades, pass or fail, and positions.
 *
 * @phpstan-type Rules array{grades: list<array{name: string, min: float}>, pass_percentage: float, position_basis: string}
 */
final class ResultRules
{
    public const POSITION_BASES = ['class', 'section'];

    /**
     * The values used before a madrasa sets its own.
     *
     * @return Rules
     */
    public static function defaults(): array
    {
        return [
            'grades' => [
                ['name' => 'A+', 'min' => 90.0],
                ['name' => 'A', 'min' => 80.0],
                ['name' => 'B', 'min' => 70.0],
                ['name' => 'C', 'min' => 60.0],
                ['name' => 'D', 'min' => 50.0],
                ['name' => 'F', 'min' => 0.0],
            ],
            // 0 means only each paper's pass marks decide.
            'pass_percentage' => 0.0,
            'position_basis' => 'class',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $stored
     * @return Rules
     */
    public static function from(?array $stored): array
    {
        $rules = self::defaults();
        if ($stored === null) {
            return $rules;
        }

        $grades = [];
        foreach ((array) ($stored['grades'] ?? []) as $grade) {
            if (is_array($grade) && isset($grade['name'], $grade['min'])) {
                $grades[] = ['name' => (string) $grade['name'], 'min' => (float) $grade['min']];
            }
        }
        if ($grades !== []) {
            usort($grades, fn (array $a, array $b): int => $b['min'] <=> $a['min']);
            $rules['grades'] = $grades;
        }
        if (isset($stored['pass_percentage'])) {
            $rules['pass_percentage'] = (float) $stored['pass_percentage'];
        }
        if (in_array($stored['position_basis'] ?? null, self::POSITION_BASES, true)) {
            $rules['position_basis'] = (string) $stored['position_basis'];
        }

        return $rules;
    }

    /** @param Rules $rules */
    public static function grade(float $percentage, array $rules): string
    {
        foreach ($rules['grades'] as $grade) {
            if ($percentage >= $grade['min']) {
                return $grade['name'];
            }
        }

        $grades = $rules['grades'];
        $lowest = end($grades);

        return $lowest === false ? '' : $lowest['name'];
    }
}
