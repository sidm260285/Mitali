<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RfidCard extends Model
{
    public const STATUS_FREE = 'free';

    public const STATUS_IN_USE = 'in_use';

    public const STATUS_LOST_OR_DAMAGED = 'lost_or_damaged';

    protected $fillable = [
        'card_number',
        'status',
        'admission_id',
    ];

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(RfidCardHistory::class)->orderByDesc('id');
    }

    public function isFree(): bool
    {
        return $this->status === self::STATUS_FREE;
    }

    public function isInUse(): bool
    {
        return $this->status === self::STATUS_IN_USE;
    }

    public function isLostOrDamaged(): bool
    {
        return $this->status === self::STATUS_LOST_OR_DAMAGED;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_FREE => 'Free',
            self::STATUS_IN_USE => 'In use',
            self::STATUS_LOST_OR_DAMAGED => 'Lost or damaged',
            default => ucfirst($this->status),
        };
    }

    public static function statuses(): array
    {
        return [
            self::STATUS_FREE,
            self::STATUS_IN_USE,
            self::STATUS_LOST_OR_DAMAGED,
        ];
    }
}
