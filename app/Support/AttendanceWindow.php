<?php

namespace App\Support;

class AttendanceWindow
{
    public static function cutoffMinutes(): int
    {
        return max(0, (int) config('app.attendance.end_cutoff_minutes', 10));
    }

    public static function startMinutes(string $startTime, int $bufferMinutes): int
    {
        return TimeHelper::toMinutes($startTime) - max(0, $bufferMinutes);
    }

    public static function endMinutes(string $endTime): int
    {
        return TimeHelper::toMinutes($endTime) - self::cutoffMinutes();
    }

    public static function durationMinutes(string $startTime, string $endTime): int
    {
        return TimeHelper::toMinutes($endTime) - TimeHelper::toMinutes($startTime);
    }

    public static function contains(string $startTime, string $endTime, int $bufferMinutes, int $nowMinutes): bool
    {
        $start = self::startMinutes($startTime, $bufferMinutes);
        $end = self::endMinutes($endTime);

        return $nowMinutes >= $start && $nowMinutes <= $end;
    }

    public static function overlaps(
        string $startTimeA,
        string $endTimeA,
        int $bufferA,
        string $startTimeB,
        string $endTimeB,
        int $bufferB,
    ): bool {
        $startA = self::startMinutes($startTimeA, $bufferA);
        $endA = self::endMinutes($endTimeA);
        $startB = self::startMinutes($startTimeB, $bufferB);
        $endB = self::endMinutes($endTimeB);

        return $startA <= $endB && $startB <= $endA;
    }

    public static function label(string $startTime, string $endTime, int $bufferMinutes): string
    {
        $start = self::minutesToTime(self::startMinutes($startTime, $bufferMinutes));
        $end = self::minutesToTime(self::endMinutes($endTime));

        return TimeHelper::format12Hour($start).' – '.TimeHelper::format12Hour($end);
    }

    public static function nowMinutes(): int
    {
        $now = now();

        return ((int) $now->format('G') * 60) + (int) $now->format('i');
    }

    private static function minutesToTime(int $minutes): string
    {
        $minutes = max(0, $minutes);
        $hour = intdiv($minutes, 60) % 24;
        $minute = $minutes % 60;

        return sprintf('%02d:%02d:00', $hour, $minute);
    }
}
