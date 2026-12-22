<?php

namespace Tests\Feature;

use App\Models\AccountHead;
use App\Models\CashTransaction;
use App\Models\User;
use App\Services\CashTransactionService;
use Database\Seeders\SystemAccountHeadSeeder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentOverdraftTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh');
        $this->seed(SystemAccountHeadSeeder::class);
    }

    protected function tearDown(): void
    {
        $this->artisan('migrate:fresh');
        parent::tearDown();
    }

    public function test_concurrent_cash_outflows_cannot_overdraw_the_same_account(): void
    {
        $admin = User::factory()->admin()->create(['balance' => 0]);
        $debitHead = AccountHead::factory()->debit()->create();

        $this->credit($admin, 6100);

        [$first, $second] = $this->runTogether([
            $this->debitProcess(['outflow', (string) $admin->id, (string) $debitHead->id, '3500', 'RACE-CASH-1']),
            $this->debitProcess(['outflow', (string) $admin->id, (string) $debitHead->id, '3500', 'RACE-CASH-2']),
        ]);

        $this->assertConcurrentDebitResult($first, $second);
        $this->assertEquals(2600.0, $admin->freshBalance());
        $this->assertSame(1, CashTransaction::query()->where('type', CashTransaction::TYPE_DEBIT)->count());
        $this->assertEquals(2600.0, (float) CashTransaction::query()->where('type', CashTransaction::TYPE_DEBIT)->value('current_balance'));
        $this->assertGreaterThanOrEqual(0, $admin->freshBalance());
    }

    public function test_concurrent_bank_outflows_cannot_overdraw_the_same_bank(): void
    {
        $bank = User::factory()->bank()->create(['balance' => 0]);
        $creditHead = AccountHead::factory()->credit()->create();
        $debitHead = AccountHead::factory()->debit()->create();

        app(CashTransactionService::class)->recordBankInflow(
            $bank,
            $creditHead->id,
            6100,
            now()->toDateString(),
            'RACE-BANK-IN',
            'seed bank',
            $bank->id,
        );

        [$first, $second] = $this->runTogether([
            $this->debitProcess(['bank-outflow', (string) $bank->id, (string) $debitHead->id, '3500', 'RACE-BANK-1']),
            $this->debitProcess(['bank-outflow', (string) $bank->id, (string) $debitHead->id, '3500', 'RACE-BANK-2']),
        ]);

        $this->assertConcurrentDebitResult($first, $second);
        $this->assertEquals(2600.0, $bank->freshBalance());
        $this->assertSame(1, CashTransaction::query()->where('user_id', $bank->id)->where('type', CashTransaction::TYPE_DEBIT)->count());
        $this->assertEquals(
            2600.0,
            (float) CashTransaction::query()->where('user_id', $bank->id)->where('type', CashTransaction::TYPE_DEBIT)->value('current_balance')
        );
    }

    public function test_concurrent_admin_transfers_cannot_overdraw_admin_cash(): void
    {
        $admin = User::factory()->admin()->create(['balance' => 0]);
        $executive = User::factory()->executive()->create(['balance' => 0]);

        $this->credit($admin, 19000);

        [$first, $second] = $this->runTogether([
            $this->debitProcess(['transfer', (string) $admin->id, (string) $executive->id, '10000', 'RACE-TR-1']),
            $this->debitProcess(['transfer', (string) $admin->id, (string) $executive->id, '10000', 'RACE-TR-2']),
        ]);

        $this->assertConcurrentDebitResult($first, $second);
        $this->assertEquals(9000.0, $admin->freshBalance());
        $this->assertEquals(10000.0, $executive->freshBalance());
        $this->assertSame(1, CashTransaction::query()->where('user_id', $admin->id)->where('type', CashTransaction::TYPE_DEBIT)->count());
        $this->assertEquals(
            9000.0,
            (float) CashTransaction::query()->where('user_id', $admin->id)->where('type', CashTransaction::TYPE_DEBIT)->value('current_balance')
        );
    }

    private function credit(User $user, float $amount): void
    {
        $creditHead = AccountHead::factory()->credit()->create();

        app(CashTransactionService::class)->recordInflow(
            $user,
            $creditHead->id,
            $amount,
            now()->toDateString(),
            'seed cash',
        );
    }

    /**
     * @param  list<string>  $arguments
     */
    private function debitProcess(array $arguments): Process
    {
        $process = new Process(
            array_merge([PHP_BINARY, base_path('tests/Support/concurrent_money_debit.php')], $arguments),
            base_path(),
            $this->childProcessEnv(),
        );
        $process->setTimeout(30);

        return $process;
    }

    /**
     * @param  list<Process>  $processes
     * @return list<Process>
     */
    private function runTogether(array $processes): array
    {
        foreach ($processes as $process) {
            $process->start();
        }

        foreach ($processes as $process) {
            $process->wait();
        }

        return $processes;
    }

    private function assertConcurrentDebitResult(Process $first, Process $second): void
    {
        $codes = [$first->getExitCode(), $second->getExitCode()];
        sort($codes);

        $this->assertSame([0, 2], $codes, $first->getOutput().$first->getErrorOutput().$second->getOutput().$second->getErrorOutput());
    }

    /**
     * @return array<string, string>
     */
    private function childProcessEnv(): array
    {
        $env = [];

        foreach (getenv() ?: [] as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $env[$key] = $value;
            }
        }

        $connection = config('database.connections.'.config('database.default'));

        return array_merge($env, [
            'APP_ENV' => 'testing',
            'APP_KEY' => (string) config('app.key'),
            'DB_CONNECTION' => (string) config('database.default'),
            'DB_HOST' => (string) ($connection['host'] ?? '127.0.0.1'),
            'DB_PORT' => (string) ($connection['port'] ?? '3306'),
            'DB_DATABASE' => (string) ($connection['database'] ?? ''),
            'DB_USERNAME' => (string) ($connection['username'] ?? ''),
            'DB_PASSWORD' => (string) ($connection['password'] ?? ''),
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
        ]);
    }
}
