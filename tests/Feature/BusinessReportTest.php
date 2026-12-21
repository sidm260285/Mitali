<?php

namespace Tests\Feature;

use App\Models\AccountHead;
use App\Models\CashTransaction;
use App\Models\User;
use App\Support\MoneyHelper;
use Carbon\Carbon;
use Database\Seeders\SystemAccountHeadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $executive;

    private User $bank;

    private AccountHead $donationHead;

    private AccountHead $expenseHead;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:00', 'Asia/Kolkata'));
        $this->seed(SystemAccountHeadSeeder::class);

        $this->admin = User::factory()->admin()->create([
            'name' => 'Alpha Admin',
            'balance' => 10000,
        ]);
        $this->executive = User::factory()->executive()->create([
            'name' => 'Beta Executive',
            'balance' => 5000,
        ]);
        $this->bank = User::factory()->bank()->create([
            'name' => 'City Bank',
            'balance' => 8000,
        ]);
        $this->donationHead = AccountHead::factory()->credit()->create(['name' => 'Donations']);
        $this->expenseHead = AccountHead::factory()->debit()->create(['name' => 'Office Expense']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_admin_can_open_business_report_from_menu(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Report')
            ->assertSee('Business')
            ->assertSeeInOrder(['Attendance', 'Report'], false);

        $this->actingAs($this->admin)
            ->get(route('admin.report.business'))
            ->assertOk()
            ->assertSee('Business Report')
            ->assertSee('Account Head')
            ->assertSee('Credit')
            ->assertSee('Debit')
            ->assertSee('Net')
            ->assertSee('Filter')
            ->assertSee('value="2026-12-01"', false)
            ->assertSee('value="2026-12-21"', false);
    }

    public function test_guest_executive_and_bank_cannot_open_business_report(): void
    {
        $this->get(route('admin.report.business'))->assertRedirect(route('login'));

        $this->actingAs($this->executive)
            ->get(route('admin.dashboard'))
            ->assertForbidden();

        $this->actingAs($this->executive)
            ->get(route('executive.dashboard'))
            ->assertOk()
            ->assertDontSee('>Report</a>', false)
            ->assertDontSee(route('admin.report.business'), false);

        $this->actingAs($this->executive)
            ->get(route('admin.report.business'))
            ->assertForbidden();

        $this->actingAs($this->bank)
            ->get(route('admin.report.business'))
            ->assertForbidden();
    }

    public function test_report_lists_every_head_alphabetically_with_zero_amounts(): void
    {
        AccountHead::factory()->credit()->create(['name' => 'Zebra Income']);
        AccountHead::factory()->debit()->create(['name' => 'Alpha Cost']);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.report.business'))
            ->assertOk()
            ->assertSee('Alpha Cost')
            ->assertSee('Donations')
            ->assertSee('Office Expense')
            ->assertSee('Zebra Income')
            ->assertSee('admission')
            ->assertSee(MoneyHelper::format(0));

        $response->assertSeeInOrder([
            'admission',
            'Alpha Cost',
            'Donations',
            'Office Expense',
            'Zebra Income',
        ]);
    }

    public function test_default_month_includes_only_current_month_through_today(): void
    {
        $this->record($this->admin, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_CASH, 100, '2026-11-30');
        $this->record($this->admin, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_CASH, 250.50, '2026-12-01');
        $this->record($this->admin, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_CASH, 40, '2026-12-21');
        $this->record($this->admin, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_CASH, 90, '2026-12-22');

        $this->actingAs($this->admin)
            ->get(route('admin.report.business'))
            ->assertOk()
            ->assertSee($this->rowHtml('Donations', 290.50, 0, 290.50), false)
            ->assertDontSee($this->rowHtml('Donations', 100, 0, 100), false)
            ->assertDontSee($this->rowHtml('Donations', 380.50, 0, 380.50), false);
    }

    public function test_date_range_is_inclusive(): void
    {
        $this->record($this->admin, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_CASH, 10, '2026-12-09');
        $this->record($this->admin, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_CASH, 20, '2026-12-10');
        $this->record($this->admin, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_CASH, 30, '2026-12-12');
        $this->record($this->admin, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_CASH, 40, '2026-12-13');

        $this->actingAs($this->admin)
            ->get(route('admin.report.business', [
                'from_date' => '2026-12-10',
                'to_date' => '2026-12-12',
            ]))
            ->assertOk()
            ->assertSee($this->rowHtml('Donations', 50, 0, 50), false);
    }

    public function test_credit_debit_net_and_totals_include_all_ledgers(): void
    {
        $this->record($this->admin, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_CASH, 1000.56, '2026-12-05');
        $this->record($this->executive, $this->expenseHead, CashTransaction::TYPE_DEBIT, CashTransaction::MODE_CASH, 200.10, '2026-12-06');
        $this->record($this->bank, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_BANK, 50.20, '2026-12-07');

        $this->actingAs($this->admin)
            ->get(route('admin.report.business'))
            ->assertOk()
            ->assertSee($this->rowHtml('Donations', 1050.76, 0, 1050.76), false)
            ->assertSee($this->rowHtml('Office Expense', 0, 200.10, -200.10), false)
            ->assertSee($this->totalHtml(1050.76, 200.10, 850.66), false);
    }

    public function test_transfer_counts_both_sides_so_totals_stay_balanced(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.cash-flow.transfer-to-executive.store'), [
                'executive_id' => $this->executive->id,
                'amount' => '300.00',
                'transaction_date' => '2026-12-08',
                'narration' => 'Float',
            ])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->get(route('admin.report.business'))
            ->assertOk()
            ->assertSee($this->rowHtml('admin to executive', 0, 300, -300), false)
            ->assertSee($this->rowHtml('receive from admin', 300, 0, 300), false)
            ->assertSee($this->totalHtml(300, 300, 0), false);
    }

    public function test_cash_filter_can_narrow_to_one_user_including_inactive(): void
    {
        $inactive = User::factory()->executive()->inactive()->create([
            'name' => 'Old Executive',
            'balance' => 1000,
        ]);

        $this->record($this->admin, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_CASH, 100, '2026-12-04');
        $this->record($this->executive, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_CASH, 70, '2026-12-04');
        $this->record($inactive, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_CASH, 25, '2026-12-04');
        $this->record($this->bank, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_BANK, 400, '2026-12-04');

        $this->actingAs($this->admin)
            ->get(route('admin.report.business', ['payment_method' => 'cash']))
            ->assertOk()
            ->assertSee('All users')
            ->assertSee('Old Executive (Inactive)')
            ->assertSee($this->rowHtml('Donations', 195, 0, 195), false);

        $this->actingAs($this->admin)
            ->get(route('admin.report.business', [
                'payment_method' => 'cash',
                'user_id' => $this->executive->id,
            ]))
            ->assertOk()
            ->assertSee($this->rowHtml('Donations', 70, 0, 70), false);

        $this->actingAs($this->admin)
            ->get(route('admin.report.business', [
                'payment_method' => 'cash',
                'user_id' => $inactive->id,
            ]))
            ->assertOk()
            ->assertSee($this->rowHtml('Donations', 25, 0, 25), false);
    }

    public function test_bank_filter_can_narrow_to_one_bank_including_inactive(): void
    {
        $otherBank = User::factory()->bank()->create([
            'name' => 'Town Bank',
            'balance' => 2000,
        ]);
        $inactiveBank = User::factory()->bank()->inactive()->create([
            'name' => 'Closed Bank',
            'balance' => 500,
        ]);

        $this->record($this->bank, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_BANK, 80, '2026-12-03');
        $this->record($otherBank, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_BANK, 15, '2026-12-03');
        $this->record($inactiveBank, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_BANK, 9, '2026-12-03');
        $this->record($this->admin, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_CASH, 500, '2026-12-03');

        $this->actingAs($this->admin)
            ->get(route('admin.report.business', ['payment_method' => 'bank']))
            ->assertOk()
            ->assertSee('All banks')
            ->assertSee('Closed Bank (Inactive)')
            ->assertSee($this->rowHtml('Donations', 104, 0, 104), false);

        $this->actingAs($this->admin)
            ->get(route('admin.report.business', [
                'payment_method' => 'bank',
                'bank_id' => $this->bank->id,
            ]))
            ->assertOk()
            ->assertSee($this->rowHtml('Donations', 80, 0, 80), false);
    }

    public function test_all_payment_method_ignores_user_and_bank_filters(): void
    {
        $this->record($this->admin, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_CASH, 60, '2026-12-02');
        $this->record($this->bank, $this->donationHead, CashTransaction::TYPE_CREDIT, CashTransaction::MODE_BANK, 40, '2026-12-02');

        $this->actingAs($this->admin)
            ->get(route('admin.report.business', [
                'payment_method' => 'all',
                'user_id' => $this->admin->id,
                'bank_id' => $this->bank->id,
            ]))
            ->assertOk()
            ->assertSee($this->rowHtml('Donations', 100, 0, 100), false)
            ->assertSee('id="cashUserFilter"', false)
            ->assertSee('d-none', false);
    }

    public function test_invalid_date_range_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->from(route('admin.report.business'))
            ->get(route('admin.report.business', [
                'from_date' => '2026-12-20',
                'to_date' => '2026-12-10',
            ]))
            ->assertRedirect(route('admin.report.business'))
            ->assertSessionHasErrors('to_date');
    }

    private function record(
        User $user,
        AccountHead $head,
        string $type,
        string $mode,
        float $amount,
        string $date,
    ): void {
        CashTransaction::create([
            'user_id' => $user->id,
            'account_head_id' => $head->id,
            'type' => $type,
            'mode' => $mode,
            'amount' => $amount,
            'transaction_date' => $date,
        ]);
    }

    private function rowHtml(string $name, float $credit, float $debit, float $net): string
    {
        return '<td>'.$name.'</td>'
            ."\n".'                            <td class="text-end">'.MoneyHelper::format($credit).'</td>'
            ."\n".'                            <td class="text-end">'.MoneyHelper::format($debit).'</td>'
            ."\n".'                            <td class="text-end">'.MoneyHelper::format($net).'</td>';
    }

    private function totalHtml(float $credit, float $debit, float $net): string
    {
        return '<td>Total</td>'
            ."\n".'                        <td class="text-end">'.MoneyHelper::format($credit).'</td>'
            ."\n".'                        <td class="text-end">'.MoneyHelper::format($debit).'</td>'
            ."\n".'                        <td class="text-end">'.MoneyHelper::format($net).'</td>';
    }
}
