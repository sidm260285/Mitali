<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class FormToken
{
    public static function issue(?int $userId = null): string
    {
        $userId ??= auth()->id();
        $token = Str::random(40);

        Cache::put(self::tokenKey($token), (int) $userId, now()->addHours(2));

        return $token;
    }

    public static function consume(?string $token, ?int $userId): bool
    {
        if (! is_string($token) || $token === '' || ! $userId) {
            return false;
        }

        if (! Cache::add(self::lockKey($token), 1, 15)) {
            return false;
        }

        $owner = Cache::pull(self::tokenKey($token));

        return (int) $owner === (int) $userId;
    }

    public static function restore(string $token, int $userId): void
    {
        Cache::forget(self::lockKey($token));
        Cache::put(self::tokenKey($token), $userId, now()->addHours(2));
    }

    private static function tokenKey(string $token): string
    {
        return 'form-token:'.$token;
    }

    private static function lockKey(string $token): string
    {
        return 'form-token-lock:'.$token;
    }
}
