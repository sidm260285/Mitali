<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    public const SOURCE_BROWSER = 'browser';

    public const SOURCE_API = 'api';

    protected $fillable = [
        'admission_id',
        'session_id',
        'rfid_card_id',
        'session_batch_id',
        'attendance_date',
        'attendance_time',
        'recorded_by',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
        ];
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class);
    }

    public function rfidCard(): BelongsTo
    {
        return $this->belongsTo(RfidCard::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(SessionBatch::class, 'session_batch_id');
    }

    public function recordedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
