<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RfidCardHistory extends Model
{
    public const ACTION_REGISTERED = 'registered';

    public const ACTION_ASSIGNED = 'assigned';

    public const ACTION_RETURNED = 'returned';

    public const ACTION_LOST_OR_DAMAGED = 'lost_or_damaged';

    public const ACTION_RECOVERED = 'recovered';

    public $timestamps = false;

    protected $fillable = [
        'rfid_card_id',
        'user_id',
        'action',
        'admission_id',
        'person_name',
        'session_name',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(RfidCard::class, 'rfid_card_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            self::ACTION_REGISTERED => 'Registered',
            self::ACTION_ASSIGNED => 'Assigned',
            self::ACTION_RETURNED => 'Returned',
            self::ACTION_LOST_OR_DAMAGED => 'Lost or damaged',
            self::ACTION_RECOVERED => 'Marked free',
            default => ucfirst($this->action),
        };
    }
}
