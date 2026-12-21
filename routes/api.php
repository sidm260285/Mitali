<?php

use App\Http\Controllers\Attendance\AttendanceApiController;
use Illuminate\Support\Facades\Route;

Route::post('/attendance/{token}', [AttendanceApiController::class, 'store'])
    ->middleware('attendance.api')
    ->where('token', '[0-9]+')
    ->name('api.attendance.store');
