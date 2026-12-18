<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\RfidCard;
use App\Models\RfidCardHistory;
use App\Models\Session;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RfidCardService
{
    public function register(string $cardNumber, User $doer): RfidCard
    {
        $cardNumber = trim($cardNumber);

        if ($cardNumber === '') {
            throw ValidationException::withMessages([
                'card_number' => 'Tap a card to read its number.',
            ]);
        }

        if (RfidCard::query()->where('card_number', $cardNumber)->exists()) {
            throw ValidationException::withMessages([
                'card_number' => 'This card is already registered.',
            ]);
        }

        try {
            return DB::transaction(function () use ($cardNumber, $doer) {
                $card = RfidCard::query()->create([
                    'card_number' => $cardNumber,
                    'status' => RfidCard::STATUS_FREE,
                ]);

                $this->writeHistory($card, $doer, RfidCardHistory::ACTION_REGISTERED);

                return $card;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'card_number' => 'This card is already registered.',
            ]);
        }
    }

    /**
     * @return array{card: ?RfidCard, error: string|null}
     */
    public function inspect(string $cardNumber): array
    {
        $cardNumber = trim($cardNumber);
        $card = RfidCard::query()->with('admission')->where('card_number', $cardNumber)->first();

        if (! $card) {
            return ['card' => null, 'error' => 'This card is not registered.'];
        }

        if ($card->isLostOrDamaged()) {
            return ['card' => $card, 'error' => 'This card is lost or damaged.'];
        }

        if ($card->isInUse() || $card->admission_id) {
            $name = $card->admission?->full_name ?? 'another member';

            return ['card' => $card, 'error' => 'This card is already assigned to '.$name.'.'];
        }

        return ['card' => $card, 'error' => null];
    }

    public function assign(RfidCard $card, Admission $admission, User $doer, string $errorKey = 'rfid_card_id'): void
    {
        DB::transaction(function () use ($card, $admission, $doer, $errorKey) {
            $admission = Admission::query()->lockForUpdate()->findOrFail($admission->id);
            $card = RfidCard::query()->lockForUpdate()->findOrFail($card->id);
            $admission->loadMissing('session');

            if ($admission->rfid_card_id) {
                throw ValidationException::withMessages([
                    $errorKey => 'This admission already has a card.',
                ]);
            }

            if (! in_array($admission->session?->status, [Session::STATUS_CURRENT, Session::STATUS_UPCOMING], true)) {
                throw ValidationException::withMessages([
                    $errorKey => 'A card can be assigned only for a current or upcoming session.',
                ]);
            }

            $this->assertFree($card, $errorKey);

            $admission->update(['rfid_card_id' => $card->id]);
            $card->update([
                'status' => RfidCard::STATUS_IN_USE,
                'admission_id' => $admission->id,
            ]);

            $this->writeHistory(
                $card,
                $doer,
                RfidCardHistory::ACTION_ASSIGNED,
                $admission,
            );
        });
    }

    public function release(Admission $admission, string $status, User $doer): void
    {
        if (! in_array($status, [RfidCard::STATUS_FREE, RfidCard::STATUS_LOST_OR_DAMAGED], true)) {
            throw ValidationException::withMessages([
                'status' => 'Choose Return or Lost or damaged.',
            ]);
        }

        DB::transaction(function () use ($admission, $status, $doer) {
            $admission = Admission::query()->lockForUpdate()->findOrFail($admission->id);
            $admission->loadMissing('session');

            if (! $admission->rfid_card_id) {
                throw ValidationException::withMessages([
                    'status' => 'This admission has no card.',
                ]);
            }

            $card = RfidCard::query()->lockForUpdate()->findOrFail($admission->rfid_card_id);

            $action = $status === RfidCard::STATUS_FREE
                ? RfidCardHistory::ACTION_RETURNED
                : RfidCardHistory::ACTION_LOST_OR_DAMAGED;

            $this->writeHistory($card, $doer, $action, $admission);

            $admission->update(['rfid_card_id' => null]);
            $card->update([
                'status' => $status,
                'admission_id' => null,
            ]);
        });
    }

    public function markFree(RfidCard $card, User $doer): void
    {
        DB::transaction(function () use ($card, $doer) {
            $card = RfidCard::query()->lockForUpdate()->findOrFail($card->id);

            if (! $card->isLostOrDamaged()) {
                throw ValidationException::withMessages([
                    'status' => 'Only a lost or damaged card can be marked free.',
                ]);
            }

            $card->update([
                'status' => RfidCard::STATUS_FREE,
                'admission_id' => null,
            ]);

            $this->writeHistory($card, $doer, RfidCardHistory::ACTION_RECOVERED);
        });
    }

    public function assertFree(RfidCard $card, string $errorKey = 'rfid_card_id'): void
    {
        if ($card->isLostOrDamaged()) {
            throw ValidationException::withMessages([
                $errorKey => 'This card is lost or damaged.',
            ]);
        }

        if (! $card->isFree() || $card->admission_id) {
            $card->loadMissing('admission');
            $name = $card->admission?->full_name ?? 'another member';

            throw ValidationException::withMessages([
                $errorKey => 'This card is already assigned to '.$name.'.',
            ]);
        }
    }

    private function writeHistory(RfidCard $card, User $doer, string $action, ?Admission $admission = null): void
    {
        RfidCardHistory::query()->create([
            'rfid_card_id' => $card->id,
            'user_id' => $doer->id,
            'action' => $action,
            'admission_id' => $admission?->id,
            'person_name' => $admission?->full_name,
            'session_name' => $admission?->session?->name,
            'created_at' => now(),
        ]);
    }
}
