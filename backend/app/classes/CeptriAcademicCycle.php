<?php

final class CeptriAcademicCycle
{
    public static function startYearFromPeriod(string $period): int
    {
        if (preg_match('/\A(20[0-9]{2})-([1-3])\z/', $period, $matches) !== 1) {
            throw new InvalidArgumentException('El cuatrimestre no tiene un formato válido.');
        }

        $year = (int) $matches[1];
        $term = (int) $matches[2];
        return $year - ($term < 3 ? 1 : 0);
    }

    public static function label(int|string $startYear): string
    {
        $startYear = (int) $startYear;
        return sprintf('%d-%d', $startYear, $startYear + 1);
    }

    public static function startYearFromLabel(string $cycle): ?int
    {
        if (preg_match('/\A(20[0-9]{2})-(20[0-9]{2})\z/', $cycle, $matches) !== 1) {
            return null;
        }

        $startYear = (int) $matches[1];
        return (int) $matches[2] === $startYear + 1 ? $startYear : null;
    }
}
