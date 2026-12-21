<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\AdmissionSlot;
use App\Models\Attendance;
use App\Models\Session;
use App\Models\SessionAge;
use App\Models\SessionBatch;
use App\Models\SessionMembership;
use App\Models\User;
use App\Support\SessionReportQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $executive;

    private Session $current;

    private SessionAge $juniorAge;

    private SessionAge $seniorAge;

    private SessionBatch $morning;

    private SessionBatch $evening;

    private SessionMembership $silver;

    private SessionMembership $gold;

    private SessionMembership $platinum;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->executive = User::factory()->executive()->create();

        $this->current = Session::factory()->current()->create([
            'name' => 'Current Batch',
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-10',
            'extended_date' => '2026-12-20',
        ]);
        $this->juniorAge = SessionAge::factory()->create([
            'session_id' => $this->current->id,
            'from_age' => 1,
            'to_age' => 30,
        ]);
        $this->seniorAge = SessionAge::factory()->create([
            'session_id' => $this->current->id,
            'from_age' => 31,
            'to_age' => 150,
        ]);
        $this->morning = SessionBatch::factory()->create([
            'session_id' => $this->current->id,
            'start_time' => '05:00:00',
            'end_time' => '06:00:00',
        ]);
        $this->evening = SessionBatch::factory()->create([
            'session_id' => $this->current->id,
            'start_time' => '17:00:00',
            'end_time' => '18:00:00',
        ]);
        $this->silver = SessionMembership::factory()->create([
            'session_id' => $this->current->id,
            'card_name' => 'Silver',
            'no_of_slot' => 1,
        ]);
        $this->gold = SessionMembership::factory()->create([
            'session_id' => $this->current->id,
            'card_name' => 'Gold',
            'no_of_slot' => 2,
        ]);
        $this->platinum = SessionMembership::factory()->create([
            'session_id' => $this->current->id,
            'card_name' => 'Platinum',
            'no_of_slot' => -1,
        ]);
    }

    public function test_admin_can_open_session_report_from_menu(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Report')
            ->assertSee('Business')
            ->assertSee('Session');

        $this->actingAs($this->admin)
            ->get(route('admin.report.session'))
            ->assertOk()
            ->assertSee('Session Report')
            ->assertSee('Current Batch (Current)')
            ->assertSee('Card')
            ->assertSee('Age group')
            ->assertSee('Time slot')
            ->assertSee('Extended')
            ->assertSee('Total admission')
            ->assertSee('Total training days')
            ->assertSee('Min %')
            ->assertSee('Max %')
            ->assertSee('Median %')
            ->assertSee('Avg %')
            ->assertSee('Filter');
    }

    public function test_guest_executive_and_bank_cannot_open_session_report(): void
    {
        $this->get(route('admin.report.session'))->assertRedirect(route('login'));

        $this->actingAs($this->executive)
            ->get(route('admin.report.session'))
            ->assertForbidden();

        $bank = User::factory()->bank()->create();

        $this->actingAs($bank)
            ->get(route('admin.report.session'))
            ->assertForbidden();
    }

    public function test_default_session_is_current_and_dropdown_order_is_current_upcoming_over(): void
    {
        Session::factory()->create([
            'name' => 'Upcoming Batch',
            'from_date' => '2027-01-01',
            'to_date' => '2027-06-01',
            'extended_date' => '2027-07-01',
        ]);
        Session::factory()->over()->create([
            'name' => 'Old Batch',
            'from_date' => '2025-01-01',
            'to_date' => '2025-06-01',
            'extended_date' => '2025-07-01',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.report.session'))
            ->assertOk()
            ->assertSeeInOrder([
                'Current Batch (Current)',
                'Upcoming Batch (Upcoming)',
                'Old Batch (Over)',
            ])
            ->assertSee('Silver');
    }

    public function test_when_no_session_is_current_the_first_dropdown_session_is_used(): void
    {
        $this->current->update(['status' => Session::STATUS_OVER, 'admission_count' => 1]);
        $upcoming = Session::factory()->create([
            'name' => 'Alpha Upcoming',
            'from_date' => '2027-01-01',
            'to_date' => '2027-06-01',
            'extended_date' => '2027-07-01',
        ]);
        SessionMembership::factory()->create([
            'session_id' => $upcoming->id,
            'card_name' => 'Upcoming Silver',
            'no_of_slot' => 1,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.report.session'))
            ->assertOk()
            ->assertSee('Upcoming Silver')
            ->assertDontSee('>Silver<', false);
    }

    public function test_filter_can_open_another_session(): void
    {
        $other = Session::factory()->create([
            'name' => 'Other Batch',
            'from_date' => '2027-01-01',
            'to_date' => '2027-06-01',
            'extended_date' => '2027-07-01',
        ]);
        SessionMembership::factory()->create([
            'session_id' => $other->id,
            'card_name' => 'Other Card',
            'no_of_slot' => 1,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.report.session', ['session_id' => $other->id]))
            ->assertOk()
            ->assertSee('Other Card')
            ->assertDontSee('>Silver<', false);
    }

    public function test_empty_groups_are_listed_with_zero_admission_and_session_training_days(): void
    {
        $member = $this->member('Asha', $this->gold, $this->seniorAge, [$this->morning->id, $this->evening->id]);
        $this->attend($member, '2026-12-02');
        $this->attend($member, '2026-12-03');

        $response = $this->actingAs($this->admin)
            ->get(route('admin.report.session'))
            ->assertOk()
            ->assertSee($this->rowHtml('Silver', 0, 2, 0, 0, 0, 0), false)
            ->assertSee($this->rowHtml('1–30', 0, 2, 0, 0, 0, 0), false)
            ->assertSee($this->rowHtml('Extended', 0, 2, 0, 0, 0, 0), false);

        $response->assertSeeInOrder(['Silver', 'Gold', 'Platinum']);
        $response->assertSeeInOrder(['1–30', '31–150']);
        $response->assertSeeInOrder(['5:00 AM – 6:00 AM', '5:00 PM – 6:00 PM']);
        $response->assertSeeInOrder(['Extended', 'Not extended']);
    }

    public function test_blocked_members_are_excluded_and_percentages_use_session_end(): void
    {
        $active = $this->member('Asha', $this->silver, $this->juniorAge, [$this->morning->id]);
        $idle = $this->member('Bina', $this->silver, $this->juniorAge, [$this->morning->id]);
        $blocked = $this->member('Chitra', $this->silver, $this->juniorAge, [$this->morning->id], [
            'status' => Admission::STATUS_BLOCKED,
        ]);

        $this->attend($active, '2026-12-01');
        $this->attend($active, '2026-12-02');
        $this->attend($active, '2026-12-11');
        $this->attend($blocked, '2026-12-03');
        $this->attend($idle, '2026-11-30');

        $this->actingAs($this->admin)
            ->get(route('admin.report.session'))
            ->assertOk()
            ->assertSee($this->rowHtml('Silver', 2, 3, 0, 20, 10, 10), false)
            ->assertSee($this->rowHtml('1–30', 2, 3, 0, 20, 10, 10), false)
            ->assertSee($this->rowHtml('Not extended', 2, 3, 0, 20, 10, 10), false);
    }

    public function test_slot_rows_use_each_assigned_members_full_attendance_including_wildcard(): void
    {
        $gold = $this->member('Asha', $this->gold, $this->seniorAge, [$this->morning->id, $this->evening->id]);
        $wildcard = $this->member('Diya', $this->platinum, $this->seniorAge, [$this->morning->id, $this->evening->id], [
            'is_wildcard' => true,
        ]);

        $this->attend($gold, '2026-12-02', $this->morning);
        $this->attend($gold, '2026-12-04', $this->evening);
        $this->attend($wildcard, '2026-12-05', $this->evening);

        $this->actingAs($this->admin)
            ->get(route('admin.report.session'))
            ->assertOk()
            ->assertSee($this->rowHtml('5:00 AM – 6:00 AM', 2, 3, 10, 20, 15, 15), false)
            ->assertSee($this->rowHtml('5:00 PM – 6:00 PM', 2, 3, 10, 20, 15, 15), false)
            ->assertSee($this->rowHtml('Gold', 1, 3, 20, 20, 20, 20), false)
            ->assertSee($this->rowHtml('Platinum', 1, 3, 10, 10, 10, 10), false);
    }

    public function test_even_member_count_uses_average_median(): void
    {
        $first = $this->member('Asha', $this->silver, $this->juniorAge, [$this->morning->id]);
        $second = $this->member('Bina', $this->silver, $this->juniorAge, [$this->morning->id]);
        $this->attend($second, '2026-12-02');
        $this->attend($second, '2026-12-03');
        $this->attend($second, '2026-12-04');
        $this->attend($second, '2026-12-05');

        $this->actingAs($this->admin)
            ->get(route('admin.report.session'))
            ->assertOk()
            ->assertSee($this->rowHtml('Silver', 2, 4, 0, 40, 20, 20), false);
    }

    public function test_possible_days_are_inclusive(): void
    {
        $this->assertSame(10, SessionReportQuery::possibleDays($this->current));
        $this->assertSame(3, SessionReportQuery::possibleDays(new Session([
            'from_date' => '2026-01-01',
            'to_date' => '2026-01-03',
        ])));
    }

    public function test_percentage_stats_handle_empty_odd_and_even_sets(): void
    {
        $this->assertSame(
            ['min' => 0.0, 'max' => 0.0, 'median' => 0.0, 'avg' => 0.0],
            SessionReportQuery::percentageStats([]),
        );
        $this->assertSame(
            ['min' => 0.0, 'max' => 50.0, 'median' => 20.0, 'avg' => 23.33],
            SessionReportQuery::percentageStats([20.0, 0.0, 50.0]),
        );
        $this->assertSame(
            ['min' => 0.0, 'max' => 40.0, 'median' => 20.0, 'avg' => 20.0],
            SessionReportQuery::percentageStats([0.0, 40.0]),
        );
    }

    /**
     * @param  array<int, int>  $batchIds
     * @param  array<string, mixed>  $overrides
     */
    private function member(
        string $name,
        SessionMembership $membership,
        SessionAge $age,
        array $batchIds,
        array $overrides = [],
    ): Admission {
        $admission = Admission::query()->create(array_merge([
            'session_id' => $this->current->id,
            'session_start_date' => '2026-12-01',
            'session_end_date' => '2026-12-10',
            'is_extended_membership' => false,
            'session_membership_id' => $membership->id,
            'session_age_id' => $age->id,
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

        foreach ($batchIds as $batchId) {
            AdmissionSlot::query()->create([
                'admission_id' => $admission->id,
                'session_batch_id' => $batchId,
            ]);
        }

        return $admission;
    }

    private function attend(Admission $admission, string $date, ?SessionBatch $batch = null): void
    {
        Attendance::query()->create([
            'admission_id' => $admission->id,
            'session_id' => $admission->session_id,
            'rfid_card_id' => null,
            'session_batch_id' => $batch?->id ?? $this->morning->id,
            'attendance_date' => $date,
            'attendance_time' => '07:15:00',
            'recorded_by' => $this->admin->id,
            'source' => Attendance::SOURCE_BROWSER,
        ]);
    }

    private function rowHtml(
        string $name,
        int $admission,
        int $trainingDays,
        float $min,
        float $max,
        float $median,
        float $avg,
    ): string {
        return '<td>'.$name.'</td>'
            ."\n".'                                    <td class="text-end">'.$admission.'</td>'
            ."\n".'                                    <td class="text-end">'.$trainingDays.'</td>'
            ."\n".'                                    <td class="text-end">'.number_format($min, 2).'%</td>'
            ."\n".'                                    <td class="text-end">'.number_format($max, 2).'%</td>'
            ."\n".'                                    <td class="text-end">'.number_format($median, 2).'%</td>'
            ."\n".'                                    <td class="text-end">'.number_format($avg, 2).'%</td>';
    }
}
