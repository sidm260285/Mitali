<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\Attendance;
use App\Models\RfidCard;
use App\Models\Session;
use App\Models\SessionBatch;
use App\Models\User;
use App\Support\AttendanceWindow;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    public const CODE_INVALID_CARD = 'invalid_card';

    public const CODE_WRONG_SESSION = 'wrong_session';

    public const CODE_ACCESS_BLOCKED = 'access_blocked';

    public const CODE_SESSION_NOT_STARTED = 'session_not_started';

    public const CODE_SESSION_ENDED = 'session_ended';

    public const CODE_WRONG_TIME = 'wrong_time';

    public const CODE_ALREADY_ATTENDED = 'already_attended';

    public const CODE_ATTENDANCE_MARKED = 'attendance_marked';

    /**
     * @return array{ok: bool, code: string, message: string, member_name: ?string, wait_seconds: int}
     */
    public function mark(string $cardNumber, User $doer, string $source = Attendance::SOURCE_BROWSER): array
    {
        $cardNumber = trim($cardNumber);

        try {
            return DB::transaction(function () use ($cardNumber, $doer, $source) {
                return $this->markLocked($cardNumber, $doer, $source);
            });
        } catch (UniqueConstraintViolationException) {
            return $this->failure(self::CODE_ALREADY_ATTENDED);
        }
    }

    /**
     * @return array{ok: bool, code: string, message: string, member_name: ?string, wait_seconds: int}
     */
    private function markLocked(string $cardNumber, User $doer, string $source): array
    {
        if ($cardNumber === '') {
            return $this->failure(self::CODE_INVALID_CARD);
        }

        $card = RfidCard::query()
            ->where('card_number', $cardNumber)
            ->lockForUpdate()
            ->first();

        if (! $card || ! $card->isInUse() || ! $card->admission_id) {
            return $this->failure(self::CODE_INVALID_CARD);
        }

        $admission = Admission::query()
            ->with(['session', 'slots.batch', 'sessionAge', 'membership'])
            ->lockForUpdate()
            ->find($card->admission_id);

        if (! $admission) {
            return $this->failure(self::CODE_INVALID_CARD);
        }

        if (! $admission->session?->isCurrent()) {
            return $this->failure(self::CODE_WRONG_SESSION);
        }

        if ($admission->status !== Admission::STATUS_ACTIVE) {
            return $this->failure(self::CODE_ACCESS_BLOCKED);
        }

        $today = now()->toDateString();

        if (! $admission->session_start_date || $today < $admission->session_start_date->toDateString()) {
            return $this->failure(self::CODE_SESSION_NOT_STARTED);
        }

        if (! $admission->session_end_date || $today > $admission->session_end_date->toDateString()) {
            return $this->failure(self::CODE_SESSION_ENDED);
        }

        $matchedBatch = $this->matchingBatch($admission, AttendanceWindow::nowMinutes());

        if (! $matchedBatch) {
            return $this->failure(self::CODE_WRONG_TIME);
        }

        $alreadyAttended = Attendance::query()
            ->where('admission_id', $admission->id)
            ->whereDate('attendance_date', $today)
            ->lockForUpdate()
            ->exists();

        if ($alreadyAttended) {
            return $this->failure(self::CODE_ALREADY_ATTENDED);
        }

        Attendance::query()->create([
            'admission_id' => $admission->id,
            'session_id' => $admission->session_id,
            'rfid_card_id' => $card->id,
            'session_batch_id' => $matchedBatch->id,
            'attendance_date' => $today,
            'attendance_time' => now()->format('H:i:s'),
            'recorded_by' => $doer->id,
            'source' => $source,
        ]);

        $admission->increment('attendance_count');
        Session::query()->whereKey($admission->session_id)->increment('attendance_count');

        if ($admission->session_age_id) {
            $admission->sessionAge()->increment('attendance_counter');
        }

        if ($admission->session_membership_id) {
            $admission->membership()->increment('attendance_counter');
        }

        SessionBatch::query()->whereKey($matchedBatch->id)->increment('attendance_counter');

        return $this->success($admission->full_name);
    }

    private function matchingBatch(Admission $admission, int $nowMinutes): ?SessionBatch
    {
        $batches = $admission->slots
            ->map(fn ($slot) => $slot->batch)
            ->filter()
            ->sortBy(fn (SessionBatch $batch) => (string) $batch->start_time)
            ->values();

        foreach ($batches as $batch) {
            if (AttendanceWindow::contains(
                (string) $batch->start_time,
                (string) $batch->end_time,
                (int) $batch->buffer_time,
                $nowMinutes,
            )) {
                return $batch;
            }
        }

        return null;
    }

    /**
     * @return array{ok: bool, code: string, message: string, member_name: ?string, wait_seconds: int}
     */
    private function success(string $memberName): array
    {
        return [
            'ok' => true,
            'code' => self::CODE_ATTENDANCE_MARKED,
            'message' => 'Attendance marked',
            'member_name' => $memberName,
            'wait_seconds' => (int) config('app.attendance.success_wait_seconds', 2),
        ];
    }

    /**
     * @return array{ok: bool, code: string, message: string, member_name: ?string, wait_seconds: int}
     */
    private function failure(string $code): array
    {
        return [
            'ok' => false,
            'code' => $code,
            'message' => $this->messageFor($code),
            'member_name' => null,
            'wait_seconds' => (int) config('app.attendance.fail_wait_seconds', 5),
        ];
    }

    private function messageFor(string $code): string
    {
        return match ($code) {
            self::CODE_INVALID_CARD => 'Invalid Card',
            self::CODE_WRONG_SESSION => 'you are not allowed in this session',
            self::CODE_ACCESS_BLOCKED => 'Your access is blocked.',
            self::CODE_SESSION_NOT_STARTED => 'your assigned session not started.',
            self::CODE_SESSION_ENDED => 'your assigned session has ended',
            self::CODE_WRONG_TIME => 'you are not allowed in this time',
            self::CODE_ALREADY_ATTENDED => 'You already completed your practice',
            default => 'Invalid Card',
        };
    }
}
