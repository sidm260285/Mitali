<?php

namespace Tests\Unit;

use App\Models\Admission;
use App\Models\AdmissionSlot;
use App\Models\Attendance;
use App\Models\RfidCard;
use App\Models\Session;
use App\Models\SessionAge;
use App\Models\SessionBatch;
use App\Models\SessionMembership;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_can_mark_attendance_for_later_api_reuse(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-18 07:15:00', 'Asia/Kolkata'));

        $admin = User::factory()->admin()->create();
        $session = Session::factory()->current()->create([
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
            'extended_date' => '2027-01-31',
        ]);
        $age = SessionAge::factory()->create(['session_id' => $session->id]);
        $batch = SessionBatch::factory()->create([
            'session_id' => $session->id,
            'start_time' => '07:00:00',
            'end_time' => '07:40:00',
            'buffer_time' => 10,
        ]);
        $membership = SessionMembership::factory()->create([
            'session_id' => $session->id,
            'no_of_slot' => 1,
        ]);
        $admission = Admission::query()->create([
            'session_id' => $session->id,
            'session_start_date' => '2026-12-01',
            'session_end_date' => '2026-12-31',
            'session_membership_id' => $membership->id,
            'session_age_id' => $age->id,
            'full_name' => 'Asha',
            'gender' => 'female',
            'date_of_birth' => '2010-01-01',
            'mobile_no' => '9876543210',
            'guardian_name' => 'Guardian',
            'relation' => 'father',
            'emergency_contact_no' => '9876543211',
            'address' => 'Address',
            'police_station' => 'PS',
            'pin_code' => '700001',
            'amount' => 3500,
            'payment_mode' => 'cash',
            'admitted_by' => $admin->id,
        ]);
        AdmissionSlot::query()->create([
            'admission_id' => $admission->id,
            'session_batch_id' => $batch->id,
        ]);
        $card = RfidCard::query()->create([
            'card_number' => 'API-CARD',
            'status' => RfidCard::STATUS_IN_USE,
            'admission_id' => $admission->id,
        ]);
        $admission->update(['rfid_card_id' => $card->id]);

        $result = app(AttendanceService::class)->mark('API-CARD', $admin, Attendance::SOURCE_API);

        $this->assertTrue($result['ok']);
        $this->assertSame(AttendanceService::CODE_ATTENDANCE_MARKED, $result['code']);
        $this->assertSame('Asha', $result['member_name']);
        $this->assertDatabaseHas('attendances', [
            'admission_id' => $admission->id,
            'source' => Attendance::SOURCE_API,
            'recorded_by' => $admin->id,
        ]);

        Carbon::setTestNow();
    }
}
