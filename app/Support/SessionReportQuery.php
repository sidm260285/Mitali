<?php

namespace App\Support;

use App\Models\Admission;
use App\Models\Attendance;
use App\Models\Session;
use App\Models\SessionAge;
use App\Models\SessionBatch;
use App\Models\SessionMembership;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class SessionReportQuery
{
    /**
     * @return Collection<int, Session>
     */
    public static function sessions(): Collection
    {
        return Session::query()
            ->orderByRaw("FIELD(status, 'current', 'upcoming', 'over')")
            ->orderBy('name')
            ->get();
    }

    public static function selectedSession(Request $request, Collection $sessions): ?Session
    {
        if ($sessions->isEmpty()) {
            return null;
        }

        if ($request->filled('session_id')) {
            $requested = $sessions->firstWhere('id', $request->integer('session_id'));

            if ($requested) {
                return $requested;
            }
        }

        return $sessions->firstWhere('status', Session::STATUS_CURRENT) ?? $sessions->first();
    }

    /**
     * @return array{
     *     training_days: int,
     *     possible_days: int,
     *     sections: array<int, array{title: string, label: string, rows: array<int, array<string, mixed>>}>
     * }
     */
    public static function build(Session $session): array
    {
        $from = $session->from_date?->toDateString();
        $to = $session->to_date?->toDateString();
        $possibleDays = self::possibleDays($session);
        $trainingDays = self::trainingDays($session, $from, $to);

        $admissions = Admission::query()
            ->where('session_id', $session->id)
            ->where('status', Admission::STATUS_ACTIVE)
            ->with('slots')
            ->get();

        $attendanceDays = self::attendanceDaysByAdmission($admissions->pluck('id'), $from, $to);

        $memberStats = $admissions->mapWithKeys(function (Admission $admission) use ($attendanceDays, $possibleDays) {
            $days = (int) ($attendanceDays[$admission->id] ?? 0);

            return [$admission->id => [
                'admission' => $admission,
                'percent' => self::percent($days, $possibleDays),
            ]];
        });

        return [
            'training_days' => $trainingDays,
            'possible_days' => $possibleDays,
            'sections' => [
                [
                    'title' => 'Card',
                    'label' => 'Card',
                    'rows' => self::cardRows($session, $memberStats, $trainingDays),
                ],
                [
                    'title' => 'Age group',
                    'label' => 'Age group',
                    'rows' => self::ageRows($session, $memberStats, $trainingDays),
                ],
                [
                    'title' => 'Time slot',
                    'label' => 'Time slot',
                    'rows' => self::slotRows($session, $memberStats, $trainingDays),
                ],
                [
                    'title' => 'Extended',
                    'label' => 'Extended',
                    'rows' => self::extendedRows($memberStats, $trainingDays),
                ],
            ],
        ];
    }

    public static function possibleDays(Session $session): int
    {
        if (! $session->from_date || ! $session->to_date) {
            return 0;
        }

        return (int) $session->from_date->copy()->startOfDay()
            ->diffInDays($session->to_date->copy()->startOfDay()) + 1;
    }

    /**
     * @param  Collection<int, array{admission: Admission, percent: float}>  $memberStats
     * @return array<int, array<string, mixed>>
     */
    private static function cardRows(Session $session, Collection $memberStats, int $trainingDays): array
    {
        return $session->memberships()
            ->get()
            ->sortBy(fn (SessionMembership $membership) => $membership->no_of_slot === -1 ? 99 : $membership->no_of_slot)
            ->values()
            ->map(function (SessionMembership $membership) use ($memberStats, $trainingDays) {
                $members = $memberStats->filter(
                    fn (array $row) => (int) $row['admission']->session_membership_id === (int) $membership->id
                );

                return self::row($membership->card_name, $members, $trainingDays);
            })
            ->all();
    }

    /**
     * @param  Collection<int, array{admission: Admission, percent: float}>  $memberStats
     * @return array<int, array<string, mixed>>
     */
    private static function ageRows(Session $session, Collection $memberStats, int $trainingDays): array
    {
        return $session->ages()
            ->get()
            ->map(function (SessionAge $age) use ($memberStats, $trainingDays) {
                $members = $memberStats->filter(
                    fn (array $row) => (int) $row['admission']->session_age_id === (int) $age->id
                );

                return self::row($age->from_age.'–'.$age->to_age, $members, $trainingDays);
            })
            ->all();
    }

    /**
     * @param  Collection<int, array{admission: Admission, percent: float}>  $memberStats
     * @return array<int, array<string, mixed>>
     */
    private static function slotRows(Session $session, Collection $memberStats, int $trainingDays): array
    {
        return $session->batches()
            ->get()
            ->map(function (SessionBatch $batch) use ($memberStats, $trainingDays) {
                $members = $memberStats->filter(function (array $row) use ($batch) {
                    return $row['admission']->slots->contains(
                        fn ($slot) => (int) $slot->session_batch_id === (int) $batch->id
                    );
                });

                $label = TimeHelper::format12Hour((string) $batch->start_time)
                    .' – '
                    .TimeHelper::format12Hour((string) $batch->end_time);

                return self::row($label, $members, $trainingDays);
            })
            ->all();
    }

    /**
     * @param  Collection<int, array{admission: Admission, percent: float}>  $memberStats
     * @return array<int, array<string, mixed>>
     */
    private static function extendedRows(Collection $memberStats, int $trainingDays): array
    {
        $extended = $memberStats->filter(fn (array $row) => (bool) $row['admission']->is_extended_membership);
        $regular = $memberStats->filter(fn (array $row) => ! $row['admission']->is_extended_membership);

        return [
            self::row('Extended', $extended, $trainingDays),
            self::row('Not extended', $regular, $trainingDays),
        ];
    }

    /**
     * @param  Collection<int, array{admission: Admission, percent: float}>  $members
     * @return array{
     *     name: string,
     *     total_admission: int,
     *     training_days: int,
     *     min: float,
     *     max: float,
     *     median: float,
     *     avg: float
     * }
     */
    private static function row(string $name, Collection $members, int $trainingDays): array
    {
        $stats = self::percentageStats($members->pluck('percent')->all());

        return [
            'name' => $name,
            'total_admission' => $members->count(),
            'training_days' => $trainingDays,
            'min' => $stats['min'],
            'max' => $stats['max'],
            'median' => $stats['median'],
            'avg' => $stats['avg'],
        ];
    }

    /**
     * @param  array<int, float>  $percentages
     * @return array{min: float, max: float, median: float, avg: float}
     */
    public static function percentageStats(array $percentages): array
    {
        if ($percentages === []) {
            return [
                'min' => 0.0,
                'max' => 0.0,
                'median' => 0.0,
                'avg' => 0.0,
            ];
        }

        sort($percentages, SORT_NUMERIC);
        $count = count($percentages);
        $middle = intdiv($count, 2);

        $median = $count % 2 === 1
            ? $percentages[$middle]
            : self::roundPercent(($percentages[$middle - 1] + $percentages[$middle]) / 2);

        return [
            'min' => self::roundPercent($percentages[0]),
            'max' => self::roundPercent($percentages[$count - 1]),
            'median' => self::roundPercent($median),
            'avg' => self::roundPercent(array_sum($percentages) / $count),
        ];
    }

    private static function trainingDays(Session $session, ?string $from, ?string $to): int
    {
        if (! $from || ! $to) {
            return 0;
        }

        return (int) Attendance::query()
            ->where('session_id', $session->id)
            ->whereDate('attendance_date', '>=', $from)
            ->whereDate('attendance_date', '<=', $to)
            ->selectRaw('COUNT(DISTINCT attendance_date) as training_days')
            ->value('training_days');
    }

    /**
     * @param  Collection<int, int>  $admissionIds
     * @return array<int, int>
     */
    private static function attendanceDaysByAdmission(Collection $admissionIds, ?string $from, ?string $to): array
    {
        if ($admissionIds->isEmpty() || ! $from || ! $to) {
            return [];
        }

        return Attendance::query()
            ->whereIn('admission_id', $admissionIds)
            ->whereDate('attendance_date', '>=', $from)
            ->whereDate('attendance_date', '<=', $to)
            ->selectRaw('admission_id, COUNT(*) as days')
            ->groupBy('admission_id')
            ->pluck('days', 'admission_id')
            ->map(fn ($days) => (int) $days)
            ->all();
    }

    private static function percent(int $attendedDays, int $possibleDays): float
    {
        if ($possibleDays <= 0) {
            return 0.0;
        }

        return self::roundPercent(($attendedDays / $possibleDays) * 100);
    }

    private static function roundPercent(float $value): float
    {
        return round($value, 2);
    }
}
