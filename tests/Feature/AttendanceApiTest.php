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

class AttendanceApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Session $session;

    private SessionAge $age;

    private SessionBatch $morning;

    private SessionMembership $membership;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-18 07:15:00', 'Asia/Kolkata'));

        $this->admin = User::factory()->admin()->create([
            'username' => 'admin',
        ]);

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

    public function test_api_token_is_configured(): void
    {
        $this->assertSame('647357034933', config('app.attendance.api_token'));
        $this->assertMatchesRegularExpression('/^[0-9]+$/', (string) config('app.attendance.api_token'));
    }

    public function test_valid_token_marks_attendance_as_api_by_admin(): void
    {
        [$admission, $card] = $this->member('Asha');

        $this->postApi($card->card_number)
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
            'recorded_by' => $this->admin->id,
            'source' => Attendance::SOURCE_API,
        ]);

        $this->assertSame(1, $admission->fresh()->attendance_count);
        $this->assertSame(1, $this->session->fresh()->attendance_count);
        $this->assertSame(1, $this->age->fresh()->attendance_counter);
        $this->assertSame(1, $this->membership->fresh()->attendance_counter);
        $this->assertSame(1, $this->morning->fresh()->attendance_counter);
    }

    public function test_api_does_not_need_browser_login(): void
    {
        [, $card] = $this->member('Asha');

        $this->postApi($card->card_number)
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_card_number_field_is_accepted(): void
    {
        [, $card] = $this->member('Asha');

        $this->postJson($this->apiUrl(), ['card_number' => $card->card_number], $this->tokenHeaders())
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_missing_or_wrong_token_is_rejected(): void
    {
        [, $card] = $this->member('Asha');
        $token = (string) config('app.attendance.api_token');

        $this->postJson('/api/attendance/'.$token, ['rfid' => $card->card_number])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthorized');

        $this->postJson('/api/attendance/'.$token, ['rfid' => $card->card_number], [
            'X-Attendance-Token' => '000000000000',
        ])->assertUnauthorized();

        $this->postJson('/api/attendance/000000000000', ['rfid' => $card->card_number], $this->tokenHeaders())
            ->assertUnauthorized();

        $this->postJson('/api/attendance/not-a-token', ['rfid' => $card->card_number], $this->tokenHeaders())
            ->assertNotFound();

        $this->assertSame(0, Attendance::query()->count());
    }

    public function test_api_uses_the_same_attendance_rules(): void
    {
        $this->postApi('NO-SUCH-CARD')
            ->assertOk()
            ->assertJsonPath('code', AttendanceService::CODE_INVALID_CARD)
            ->assertJsonPath('message', 'Invalid Card')
            ->assertJsonPath('wait_seconds', 5);

        [$admission, $card] = $this->member('Asha');
        $admission->update(['status' => Admission::STATUS_BLOCKED]);

        $this->postApi($card->card_number)
            ->assertJsonPath('code', AttendanceService::CODE_ACCESS_BLOCKED);

        $admission->update(['status' => Admission::STATUS_ACTIVE]);
        $this->postApi($card->card_number)->assertJsonPath('ok', true);

        $this->postApi($card->card_number)
            ->assertJsonPath('code', AttendanceService::CODE_ALREADY_ATTENDED)
            ->assertJsonPath('message', 'You already completed your practice');

        $this->assertSame(1, Attendance::query()->count());
        $this->assertSame(Attendance::SOURCE_API, Attendance::query()->value('source'));
    }

    public function test_api_prefers_username_admin_when_several_admins_exist(): void
    {
        $otherAdmin = User::factory()->admin()->create();
        [, $card] = $this->member('Asha');

        $this->postApi($card->card_number)->assertJsonPath('ok', true);

        $this->assertDatabaseHas('attendances', [
            'recorded_by' => $this->admin->id,
            'source' => Attendance::SOURCE_API,
        ]);
        $this->assertDatabaseMissing('attendances', [
            'recorded_by' => $otherAdmin->id,
        ]);
    }

    public function test_api_returns_unavailable_when_no_active_admin_exists(): void
    {
        $this->admin->update(['is_active' => false]);
        [, $card] = $this->member('Asha');

        $this->postApi($card->card_number)
            ->assertStatus(503)
            ->assertJsonPath('code', 'server_unavailable');

        $this->assertSame(0, Attendance::query()->count());
    }

    public function test_browser_attendance_still_records_logged_in_user(): void
    {
        $executive = User::factory()->executive()->create();
        [, $card] = $this->member('Asha');

        $this->actingAs($executive)
            ->postJson(route('admin.attendance.store'), ['rfid' => $card->card_number])
            ->assertForbidden();

        $this->actingAs($executive)
            ->postJson(route('executive.attendance.store'), ['rfid' => $card->card_number])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('attendances', [
            'recorded_by' => $executive->id,
            'source' => Attendance::SOURCE_BROWSER,
        ]);
    }

    private function postApi(string $cardNumber)
    {
        return $this->postJson($this->apiUrl(), ['rfid' => $cardNumber], $this->tokenHeaders());
    }

    private function apiUrl(): string
    {
        return '/api/attendance/'.config('app.attendance.api_token');
    }

    /**
     * @return array<string, string>
     */
    private function tokenHeaders(): array
    {
        return [
            'X-Attendance-Token' => (string) config('app.attendance.api_token'),
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{0: Admission, 1: RfidCard}
     */
    private function member(string $name, array $overrides = []): array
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

        AdmissionSlot::query()->create([
            'admission_id' => $admission->id,
            'session_batch_id' => $this->morning->id,
        ]);

        $card = RfidCard::query()->create([
            'card_number' => 'CARD-'.$admission->id,
            'status' => RfidCard::STATUS_IN_USE,
            'admission_id' => $admission->id,
        ]);
        $admission->update(['rfid_card_id' => $card->id]);

        return [$admission->fresh(), $card];
    }
}
