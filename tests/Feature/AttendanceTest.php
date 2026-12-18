<?php

namespace Tests\Feature;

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

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $executive;

    private Session $session;

    private SessionAge $age;

    private SessionBatch $morning;

    private SessionBatch $evening;

    private SessionMembership $membership;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-18 07:15:00', 'Asia/Kolkata'));

        $this->admin = User::factory()->admin()->create();
        $this->executive = User::factory()->executive()->create();

        $this->session = Session::factory()->current()->create([
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
            'extended_date' => '2027-01-31',
        ]);
        $this->age = SessionAge::factory()->create([
            'session_id' => $this->session->id,
            'from_age' => 1,
            'to_age' => 150,
        ]);
        $this->morning = SessionBatch::factory()->create([
            'session_id' => $this->session->id,
            'start_time' => '07:00:00',
            'end_time' => '07:40:00',
            'buffer_time' => 10,
        ]);
        $this->evening = SessionBatch::factory()->create([
            'session_id' => $this->session->id,
            'start_time' => '18:00:00',
            'end_time' => '18:40:00',
            'buffer_time' => 15,
        ]);
        $this->membership = SessionMembership::factory()->create([
            'session_id' => $this->session->id,
            'no_of_slot' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_admin_and_executive_can_open_attendance_page(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.attendance.index'))
            ->assertOk()
            ->assertSee('Attendance')
            ->assertSee('RFID')
            ->assertSee('Start Attendance');

        $this->actingAs($this->executive)
            ->get(route('executive.attendance.index'))
            ->assertOk()
            ->assertSee('Attendance');
    }

    public function test_guest_and_bank_cannot_open_attendance(): void
    {
        $this->get(route('admin.attendance.index'))->assertRedirect(route('login'));

        $bank = User::factory()->bank()->create();

        $this->actingAs($bank)
            ->get(route('admin.attendance.index'))
            ->assertForbidden();

        $this->actingAs($bank)
            ->get(route('executive.attendance.index'))
            ->assertForbidden();
    }

    public function test_unknown_free_and_lost_cards_are_invalid(): void
    {
        $this->postAttendance($this->admin, 'NO-SUCH-CARD')
            ->assertJsonPath('code', AttendanceService::CODE_INVALID_CARD)
            ->assertJsonPath('message', 'Invalid Card');

        RfidCard::query()->create([
            'card_number' => 'FREE-1',
            'status' => RfidCard::STATUS_FREE,
        ]);

        $this->postAttendance($this->admin, 'FREE-1')
            ->assertJsonPath('code', AttendanceService::CODE_INVALID_CARD);

        RfidCard::query()->create([
            'card_number' => 'LOST-1',
            'status' => RfidCard::STATUS_LOST_OR_DAMAGED,
        ]);

        $this->postAttendance($this->admin, 'LOST-1')
            ->assertJsonPath('code', AttendanceService::CODE_INVALID_CARD);
    }

    public function test_upcoming_and_over_sessions_are_rejected(): void
    {
        $this->session->update(['status' => Session::STATUS_UPCOMING]);
        [$admission, $card] = $this->member('Asha');

        $this->postAttendance($this->admin, $card->card_number)
            ->assertJsonPath('code', AttendanceService::CODE_WRONG_SESSION)
            ->assertJsonPath('message', 'you are not allowed in this session');

        $this->session->update(['status' => Session::STATUS_OVER]);

        $this->postAttendance($this->admin, $card->card_number)
            ->assertJsonPath('code', AttendanceService::CODE_WRONG_SESSION);

        $this->assertSame(0, Attendance::query()->count());
        $this->assertSame(0, $admission->fresh()->attendance_count);
    }

    public function test_blocked_and_deregistered_members_are_rejected(): void
    {
        [$admission, $card] = $this->member('Asha');
        $admission->update(['status' => Admission::STATUS_BLOCKED]);

        $this->postAttendance($this->admin, $card->card_number)
            ->assertJsonPath('code', AttendanceService::CODE_ACCESS_BLOCKED)
            ->assertJsonPath('message', 'Your access is blocked.');

        $admission->update(['status' => Admission::STATUS_DEREGISTERED]);

        $this->postAttendance($this->admin, $card->card_number)
            ->assertJsonPath('code', AttendanceService::CODE_ACCESS_BLOCKED);
    }

    public function test_date_range_is_inclusive_and_reports_start_and_end(): void
    {
        [$admission, $card] = $this->member('Asha', [
            'session_start_date' => '2026-12-18',
            'session_end_date' => '2026-12-18',
        ]);

        $this->postAttendance($this->admin, $card->card_number)
            ->assertJsonPath('ok', true);

        Attendance::query()->delete();
        $admission->update(['attendance_count' => 0, 'session_start_date' => '2026-12-19']);

        $this->postAttendance($this->admin, $card->card_number)
            ->assertJsonPath('code', AttendanceService::CODE_SESSION_NOT_STARTED)
            ->assertJsonPath('message', 'your assigned session not started.');

        $admission->update([
            'session_start_date' => '2026-12-01',
            'session_end_date' => '2026-12-17',
        ]);

        $this->postAttendance($this->admin, $card->card_number)
            ->assertJsonPath('code', AttendanceService::CODE_SESSION_ENDED)
            ->assertJsonPath('message', 'your assigned session has ended');
    }

    public function test_slot_window_edges_are_inclusive_and_cutoff_is_applied(): void
    {
        [, $card] = $this->member('Asha');

        Carbon::setTestNow(Carbon::parse('2026-12-18 06:50:00', 'Asia/Kolkata'));
        $this->postAttendance($this->admin, $card->card_number)->assertJsonPath('ok', true);

        Attendance::query()->delete();

        Carbon::setTestNow(Carbon::parse('2026-12-18 07:30:00', 'Asia/Kolkata'));
        $this->postAttendance($this->admin, $card->card_number)->assertJsonPath('ok', true);

        Attendance::query()->delete();

        Carbon::setTestNow(Carbon::parse('2026-12-18 06:49:00', 'Asia/Kolkata'));
        $this->postAttendance($this->admin, $card->card_number)
            ->assertJsonPath('code', AttendanceService::CODE_WRONG_TIME)
            ->assertJsonPath('message', 'you are not allowed in this time');

        Carbon::setTestNow(Carbon::parse('2026-12-18 07:31:00', 'Asia/Kolkata'));
        $this->postAttendance($this->admin, $card->card_number)
            ->assertJsonPath('code', AttendanceService::CODE_WRONG_TIME);
    }

    public function test_wildcard_must_tap_inside_a_session_slot(): void
    {
        $wildcard = SessionMembership::factory()->create([
            'session_id' => $this->session->id,
            'card_name' => 'Any Card',
            'no_of_slot' => -1,
        ]);
        [, $card] = $this->member('Wildcard', [
            'session_membership_id' => $wildcard->id,
            'is_wildcard' => true,
        ], [$this->morning->id, $this->evening->id]);

        $this->postAttendance($this->admin, $card->card_number)
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('attendances', [
            'session_batch_id' => $this->morning->id,
        ]);

        Attendance::query()->delete();

        Carbon::setTestNow(Carbon::parse('2026-12-18 13:00:00', 'Asia/Kolkata'));
        $this->postAttendance($this->admin, $card->card_number)
            ->assertJsonPath('code', AttendanceService::CODE_WRONG_TIME);

        Carbon::setTestNow(Carbon::parse('2026-12-18 17:45:00', 'Asia/Kolkata'));
        $this->postAttendance($this->admin, $card->card_number)
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('attendances', [
            'session_batch_id' => $this->evening->id,
        ]);
    }

    public function test_member_cannot_attend_twice_in_one_day_even_with_another_slot(): void
    {
        $twoSlot = SessionMembership::factory()->create([
            'session_id' => $this->session->id,
            'card_name' => 'Two Slot',
            'no_of_slot' => 2,
        ]);
        [, $card] = $this->member('Asha', [
            'session_membership_id' => $twoSlot->id,
        ], [$this->morning->id, $this->evening->id]);

        $this->postAttendance($this->admin, $card->card_number)->assertJsonPath('ok', true);

        Carbon::setTestNow(Carbon::parse('2026-12-18 18:00:00', 'Asia/Kolkata'));
        $this->postAttendance($this->admin, $card->card_number)
            ->assertJsonPath('code', AttendanceService::CODE_ALREADY_ATTENDED)
            ->assertJsonPath('message', 'You already completed your practice');

        $this->assertSame(1, Attendance::query()->count());
    }

    public function test_successful_attendance_increments_related_counters(): void
    {
        [$admission, $card] = $this->member('Asha');

        $this->actingAs($this->executive)
            ->postJson(route('executive.attendance.store'), ['rfid' => $card->card_number])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('code', AttendanceService::CODE_ATTENDANCE_MARKED)
            ->assertJsonPath('message', 'Attendance marked')
            ->assertJsonPath('member_name', 'Asha')
            ->assertJsonPath('wait_seconds', 2);

        $this->assertDatabaseHas('attendances', [
            'admission_id' => $admission->id,
            'session_id' => $this->session->id,
            'rfid_card_id' => $card->id,
            'session_batch_id' => $this->morning->id,
            'attendance_date' => '2026-12-18',
            'recorded_by' => $this->executive->id,
            'source' => Attendance::SOURCE_BROWSER,
        ]);

        $this->assertSame(1, $admission->fresh()->attendance_count);
        $this->assertSame(1, $this->session->fresh()->attendance_count);
        $this->assertSame(1, $this->age->fresh()->attendance_counter);
        $this->assertSame(1, $this->membership->fresh()->attendance_counter);
        $this->assertSame(1, $this->morning->fresh()->attendance_counter);
        $this->assertSame(0, $this->evening->fresh()->attendance_counter);
    }

    public function test_first_failing_check_wins(): void
    {
        [$admission, $card] = $this->member('Asha');
        $admission->update([
            'status' => Admission::STATUS_BLOCKED,
            'session_end_date' => '2026-12-01',
        ]);
        $this->session->update(['status' => Session::STATUS_OVER]);

        $this->postAttendance($this->admin, $card->card_number)
            ->assertJsonPath('code', AttendanceService::CODE_WRONG_SESSION);
    }

    public function test_app_timezone_is_india(): void
    {
        $this->assertSame('Asia/Kolkata', config('app.timezone'));
        $this->assertSame(10, config('app.attendance.end_cutoff_minutes'));
        $this->assertSame(5, config('app.attendance.fail_wait_seconds'));
        $this->assertSame(2, config('app.attendance.success_wait_seconds'));
    }

    private function postAttendance(User $user, string $cardNumber)
    {
        return $this->actingAs($user)
            ->postJson(route('admin.attendance.store'), ['rfid' => $cardNumber]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  array<int, int>|null  $batchIds
     * @return array{0: Admission, 1: RfidCard}
     */
    private function member(string $name, array $overrides = [], ?array $batchIds = null): array
    {
        $admission = Admission::query()->create(array_merge([
            'session_id' => $this->session->id,
            'session_start_date' => '2026-12-01',
            'session_end_date' => '2026-12-31',
            'is_extended_membership' => false,
            'session_membership_id' => $this->membership->id,
            'session_age_id' => $this->age->id,
            'full_name' => $name,
            'physically_disabled' => false,
            'gender' => 'female',
            'date_of_birth' => '2010-01-01',
            'mobile_no' => '9876543210',
            'guardian_name' => 'Guardian',
            'relation' => 'father',
            'emergency_contact_no' => '9876543211',
            'address' => 'Address',
            'police_station' => 'PS',
            'pin_code' => '700001',
            'is_wildcard' => false,
            'amount' => 3500,
            'payment_mode' => 'cash',
            'status' => Admission::STATUS_ACTIVE,
            'admitted_by' => $this->admin->id,
        ], $overrides));

        foreach ($batchIds ?? [$this->morning->id] as $batchId) {
            AdmissionSlot::query()->create([
                'admission_id' => $admission->id,
                'session_batch_id' => $batchId,
            ]);
        }

        $card = RfidCard::query()->create([
            'card_number' => 'CARD-'.$admission->id,
            'status' => RfidCard::STATUS_IN_USE,
            'admission_id' => $admission->id,
        ]);
        $admission->update(['rfid_card_id' => $card->id]);

        return [$admission->fresh(), $card];
    }
}
