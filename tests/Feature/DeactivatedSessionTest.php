<?php

namespace Tests\Feature;

use App\Models\AccountHead;
use App\Models\CashTransaction;
use App\Models\User;
use Database\Seeders\SystemAccountHeadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeactivatedSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_deactivated_executive_session_cannot_open_dashboard_or_record_inflow(): void
    {
        $this->seed(SystemAccountHeadSeeder::class);

        $admin = User::factory()->admin()->create();
        $executive = User::factory()->executive()->create(['balance' => 0]);
        $creditHead = AccountHead::factory()->credit()->create();

        DB::table('sessions')->insert([
            'id' => 'exec-session-1',
            'user_id' => $executive->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => 'payload',
            'last_activity' => time(),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.executives.deactivate', $executive))
            ->assertRedirect(route('admin.executives.index'));

        $this->assertFalse($executive->fresh()->is_active);
        $this->assertDatabaseMissing('sessions', ['id' => 'exec-session-1']);

        $this->actingAs($executive->fresh())
            ->get(route('executive.dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();

        $this->actingAs($executive->fresh())
            ->post(route('executive.cash-flow.inflow.store'), [
                'account_head_id' => $creditHead->id,
                'amount' => '1.00',
                'transaction_date' => now()->toDateString(),
                'narration' => 'Should not record',
            ])
            ->assertRedirect(route('login'));

        $this->assertEquals(0, (float) $executive->fresh()->balance);
        $this->assertSame(0, CashTransaction::query()->count());
    }

    public function test_deactivated_bank_session_cannot_open_dashboard(): void
    {
        $admin = User::factory()->admin()->create();
        $bank = User::factory()->bank()->create();

        $this->actingAs($admin)
            ->patch(route('admin.banks.deactivate', $bank))
            ->assertRedirect(route('admin.banks.index'));

        $this->actingAs($bank->fresh())
            ->get(route('bank.dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
