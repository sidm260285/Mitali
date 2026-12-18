<?php

namespace Tests\Feature;

use App\Models\AccountHead;
use App\Models\CashTransaction;
use App\Models\Session;
use App\Models\User;
use Database\Seeders\SystemAccountHeadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormSellTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $executive;

    private Session $current;

    private Session $upcoming;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SystemAccountHeadSeeder::class);

        $this->admin = User::factory()->admin()->create();
        $this->executive = User::factory()->executive()->create();
        $this->current = Session::factory()->current()->create([
            'name' => 'Current Season',
            'form_fee' => 100,
        ]);
        $this->upcoming = Session::factory()->create([
            'name' => 'Upcoming Season',
            'form_fee' => 150,
        ]);
    }

    public function test_admin_form_sell_page_lists_only_priced_current_and_upcoming_sessions(): void
    {
        Session::factory()->over()->create(['name' => 'Closed Season', 'form_fee' => 100]);
        Session::factory()->current()->create(['name' => 'Free Season', 'form_fee' => 0]);

        $this->actingAs($this->admin)
            ->get(route('admin.admission.form-sell'))
            ->assertOk()
            ->assertSee('Form sell')
            ->assertSee('Current Season')
            ->assertSee('Upcoming Season')
            ->assertSee('Buyer Name')
            ->assertDontSee('Closed Season')
            ->assertDontSee('Free Season')
            ->assertSee('readonly', false);

        $this->actingAs($this->executive)
            ->get(route('executive.admission.form-sell'))
            ->assertOk()
            ->assertSee('Current Season');

        $this->actingAs($this->executive)
            ->get(route('admin.admission.form-sell'))
            ->assertForbidden();
    }

    public function test_page_explains_when_no_form_can_be_sold(): void
    {
        $this->current->update(['form_fee' => 0]);
        $this->upcoming->update(['form_fee' => 0]);

        $this->actingAs($this->admin)
            ->get(route('admin.admission.form-sell'))
            ->assertOk()
            ->assertSee('No current or upcoming session with a form fee is available.')
            ->assertDontSee('Sell Form');
    }

    public function test_cash_sale_credits_the_logged_in_user_under_form_sell(): void
    {
        $this->actingAs($this->executive)
            ->post(route('executive.admission.form-sell.store'), [
                'session_id' => $this->upcoming->id,
                'buyer_name' => 'Rina Das',
                'payment_mode' => 'cash',
                'amount' => 1,
            ])
            ->assertRedirect(route('executive.admission.form-sell'))
            ->assertSessionHas('success', 'Form sold successfully.');

        $transaction = CashTransaction::query()->first();

        $this->assertNotNull($transaction);
        $this->assertSame(1, CashTransaction::query()->count());
        $this->assertSame(AccountHead::findSystem(AccountHead::SYSTEM_FORM_SELL)->id, $transaction->account_head_id);
        $this->assertSame(CashTransaction::TYPE_CREDIT, $transaction->type);
        $this->assertSame(CashTransaction::MODE_CASH, $transaction->mode);
        $this->assertSame('150.00', $transaction->amount);
        $this->assertSame($this->executive->id, $transaction->user_id);
        $this->assertSame($this->executive->id, (int) $transaction->entry_by);
        $this->assertSame('Form sell: Rina Das — Upcoming Season', $transaction->narration);
        $this->assertSame(now()->toDateString(), $transaction->transaction_date->toDateString());
        $this->assertNull($transaction->transfer_group_id);
        $this->assertEquals(150.0, $this->executive->freshBalance());
        $this->assertEquals(0.0, $this->admin->freshBalance());
    }

    public function test_bank_sale_credits_the_selected_bank(): void
    {
        $bank = User::factory()->bank()->create();

        $this->actingAs($this->admin)
            ->post(route('admin.admission.form-sell.store'), [
                'session_id' => $this->current->id,
                'buyer_name' => 'Amit Roy',
                'payment_mode' => 'bank',
                'bank_id' => $bank->id,
                'transaction_id' => 'BANK-9',
            ])
            ->assertRedirect(route('admin.admission.form-sell'))
            ->assertSessionHas('success');

        $transaction = CashTransaction::query()->first();

        $this->assertSame($bank->id, $transaction->user_id);
        $this->assertSame(CashTransaction::MODE_BANK, $transaction->mode);
        $this->assertSame('100.00', $transaction->amount);
        $this->assertSame('BANK-9', $transaction->transaction_id);
        $this->assertSame($this->admin->id, (int) $transaction->entry_by);
        $this->assertSame('Form sell: Amit Roy — Current Season', $transaction->narration);
        $this->assertEquals(100.0, $bank->freshBalance());
        $this->assertEquals(0.0, $this->admin->freshBalance());
    }

    public function test_bank_sale_requires_an_active_bank_and_a_reference(): void
    {
        $inactive = User::factory()->bank()->inactive()->create();
        $executive = User::factory()->executive()->create();

        $this->actingAs($this->admin)
            ->post(route('admin.admission.form-sell.store'), [
                'session_id' => $this->current->id,
                'buyer_name' => 'Amit Roy',
                'payment_mode' => 'bank',
            ])
            ->assertSessionHasErrors(['bank_id', 'transaction_id']);

        $this->actingAs($this->admin)
            ->post(route('admin.admission.form-sell.store'), [
                'session_id' => $this->current->id,
                'buyer_name' => 'Amit Roy',
                'payment_mode' => 'bank',
                'bank_id' => $inactive->id,
                'transaction_id' => 'BANK-9',
            ])
            ->assertSessionHasErrors('bank_id');

        $this->actingAs($this->admin)
            ->post(route('admin.admission.form-sell.store'), [
                'session_id' => $this->current->id,
                'buyer_name' => 'Amit Roy',
                'payment_mode' => 'bank',
                'bank_id' => $executive->id,
                'transaction_id' => 'BANK-9',
            ])
            ->assertSessionHasErrors('bank_id');

        $this->assertDatabaseCount('cash_transactions', 0);
    }

    public function test_buyer_name_is_required(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.admission.form-sell.store'), [
                'session_id' => $this->current->id,
                'buyer_name' => '   ',
                'payment_mode' => 'cash',
            ])
            ->assertSessionHasErrors('buyer_name');

        $this->assertDatabaseCount('cash_transactions', 0);
    }

    public function test_over_and_zero_fee_sessions_cannot_be_sold(): void
    {
        $over = Session::factory()->over()->create(['name' => 'Closed Season', 'form_fee' => 80]);
        $free = Session::factory()->current()->create(['name' => 'Free Season', 'form_fee' => 0]);

        $this->actingAs($this->admin)
            ->post(route('admin.admission.form-sell.store'), [
                'session_id' => $over->id,
                'buyer_name' => 'Amit Roy',
                'payment_mode' => 'cash',
            ])
            ->assertSessionHasErrors('session_id');

        $this->actingAs($this->admin)
            ->post(route('admin.admission.form-sell.store'), [
                'session_id' => $free->id,
                'buyer_name' => 'Amit Roy',
                'payment_mode' => 'cash',
            ])
            ->assertSessionHasErrors('session_id');

        $this->assertDatabaseCount('cash_transactions', 0);
    }

    public function test_bank_user_cannot_sell_a_form(): void
    {
        $bank = User::factory()->bank()->create();

        $this->actingAs($bank)
            ->get(route('admin.admission.form-sell'))
            ->assertForbidden();

        $this->actingAs($bank)
            ->post(route('executive.admission.form-sell.store'), [
                'session_id' => $this->current->id,
                'buyer_name' => 'Amit Roy',
                'payment_mode' => 'cash',
            ])
            ->assertForbidden();
    }
}
