<?php

namespace Tests\Feature;

use App\Models\AccountHead;
use App\Models\CashTransaction;
use App\Models\User;
use Database\Seeders\SystemAccountHeadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AmountOverflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_huge_cash_inflow_amount_is_rejected_without_a_server_error(): void
    {
        $this->seed(SystemAccountHeadSeeder::class);

        $admin = User::factory()->admin()->create(['balance' => 0]);
        $creditHead = AccountHead::factory()->credit()->create();

        $this->actingAs($admin)
            ->from(route('admin.cash-flow.inflow.create'))
            ->post(route('admin.cash-flow.inflow.store'), [
                'account_head_id' => $creditHead->id,
                'amount' => '99999999999999',
                'transaction_date' => now()->toDateString(),
            ])
            ->assertRedirect(route('admin.cash-flow.inflow.create'))
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, CashTransaction::query()->count());
        $this->assertEquals(0.0, $admin->freshBalance());
    }

    public function test_huge_bank_outflow_amount_is_rejected_without_a_server_error(): void
    {
        $this->seed(SystemAccountHeadSeeder::class);

        $admin = User::factory()->admin()->create();
        $bank = User::factory()->bank()->create(['balance' => 1000]);
        $debitHead = AccountHead::factory()->debit()->create();

        $this->actingAs($admin)
            ->from(route('admin.bank-flow.outflow.create'))
            ->post(route('admin.bank-flow.outflow.store'), [
                'bank_id' => $bank->id,
                'account_head_id' => $debitHead->id,
                'amount' => '99999999999999',
                'transaction_date' => now()->toDateString(),
                'transaction_id' => 'OVERFLOW-1',
            ])
            ->assertRedirect(route('admin.bank-flow.outflow.create'))
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, CashTransaction::query()->count());
        $this->assertEquals(1000.0, $bank->freshBalance());
    }

    public function test_huge_salary_amount_is_rejected_without_a_server_error(): void
    {
        $this->seed(SystemAccountHeadSeeder::class);

        $admin = User::factory()->admin()->create(['balance' => 100000]);
        $executive = User::factory()->executive()->create(['monthly_salary' => 20000]);

        $this->actingAs($admin)
            ->from(route('admin.salary-payment.executives.index'))
            ->post(route('admin.salary-payment.store'), [
                'payee_type' => CashTransaction::SALARY_TYPE_EXECUTIVE,
                'payee_id' => $executive->id,
                'salary_month' => now()->month,
                'salary_year' => now()->year,
                'amount' => '99999999999999',
                'mode' => CashTransaction::MODE_CASH,
            ])
            ->assertRedirect(route('admin.salary-payment.executives.index'))
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, CashTransaction::query()->count());
        $this->assertEquals(100000.0, $admin->freshBalance());
    }
}
