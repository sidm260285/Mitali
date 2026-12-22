<?php

namespace Tests\Feature;

use App\Models\AccountHead;
use App\Models\CashTransaction;
use App\Models\User;
use App\Support\FormToken;
use Database\Seeders\SystemAccountHeadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DuplicateSubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_reusing_the_same_inflow_form_token_records_only_one_credit(): void
    {
        $this->seed(SystemAccountHeadSeeder::class);

        $executive = User::factory()->executive()->create(['balance' => 0]);
        $creditHead = AccountHead::factory()->credit()->create();
        $token = FormToken::issue($executive->id);

        $payload = [
            'account_head_id' => $creditHead->id,
            'amount' => '10.00',
            'transaction_date' => now()->toDateString(),
            'narration' => 'QA-DoubleSubmit-Test',
            '_form_token' => $token,
        ];

        $this->actingAs($executive)
            ->post(route('executive.cash-flow.inflow.store'), $payload)
            ->assertRedirect(route('executive.cash-flow.inflow.create'))
            ->assertSessionHas('success');

        $this->actingAs($executive)
            ->from(route('executive.cash-flow.inflow.create'))
            ->post(route('executive.cash-flow.inflow.store'), $payload)
            ->assertRedirect(route('executive.cash-flow.inflow.create'))
            ->assertSessionHasErrors('form');

        $this->assertSame(1, CashTransaction::query()->count());
        $this->assertEquals(10.00, (float) $executive->fresh()->balance);
    }

    public function test_inflow_page_includes_a_one_time_form_token(): void
    {
        $executive = User::factory()->executive()->create();

        $this->actingAs($executive)
            ->get(route('executive.cash-flow.inflow.create'))
            ->assertOk()
            ->assertSee('name="_form_token"', false);
    }

    public function test_validation_failure_keeps_the_same_form_token_usable(): void
    {
        $this->seed(SystemAccountHeadSeeder::class);

        $executive = User::factory()->executive()->create(['balance' => 0]);
        $creditHead = AccountHead::factory()->credit()->create();
        $token = FormToken::issue($executive->id);

        $this->actingAs($executive)
            ->from(route('executive.cash-flow.inflow.create'))
            ->post(route('executive.cash-flow.inflow.store'), [
                'account_head_id' => $creditHead->id,
                'amount' => '',
                'transaction_date' => now()->toDateString(),
                '_form_token' => $token,
            ])
            ->assertRedirect(route('executive.cash-flow.inflow.create'))
            ->assertSessionHasErrors('amount');

        $this->actingAs($executive)
            ->post(route('executive.cash-flow.inflow.store'), [
                'account_head_id' => $creditHead->id,
                'amount' => '10.00',
                'transaction_date' => now()->toDateString(),
                '_form_token' => $token,
            ])
            ->assertRedirect(route('executive.cash-flow.inflow.create'))
            ->assertSessionHas('success');

        $this->assertSame(1, CashTransaction::query()->count());
        $this->assertEquals(10.00, (float) $executive->fresh()->balance);
    }

    public function test_inflow_without_a_form_token_is_rejected(): void
    {
        $this->seed(SystemAccountHeadSeeder::class);

        $executive = User::factory()->executive()->create(['balance' => 0]);
        $creditHead = AccountHead::factory()->credit()->create();

        $this->actingAs($executive)
            ->from(route('executive.cash-flow.inflow.create'))
            ->post(route('executive.cash-flow.inflow.store'), [
                'account_head_id' => $creditHead->id,
                'amount' => '10.00',
                'transaction_date' => now()->toDateString(),
                '_form_token' => '',
            ])
            ->assertRedirect(route('executive.cash-flow.inflow.create'))
            ->assertSessionHasErrors('form');

        $this->assertSame(0, CashTransaction::query()->count());
    }
}
