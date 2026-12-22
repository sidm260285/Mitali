<?php

use App\Models\User;
use App\Services\CashTransactionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

$base = dirname(__DIR__, 2);

require $base.'/vendor/autoload.php';

$app = require $base.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$action = $argv[1] ?? '';
$amount = (float) ($argv[4] ?? 0);
$narration = $argv[5] ?? 'concurrent-debit';

try {
    $service = $app->make(CashTransactionService::class);

    if ($action === 'outflow') {
        $user = User::query()->findOrFail((int) $argv[2]);
        $service->recordOutflow($user, (int) $argv[3], $amount, now()->toDateString(), $narration);
    } elseif ($action === 'bank-outflow') {
        $bank = User::query()->findOrFail((int) $argv[2]);
        $service->recordBankOutflow(
            $bank,
            (int) $argv[3],
            $amount,
            now()->toDateString(),
            $narration,
            $narration,
            $bank->id,
        );
    } elseif ($action === 'transfer') {
        $admin = User::query()->findOrFail((int) $argv[2]);
        $executive = User::query()->findOrFail((int) $argv[3]);
        $service->transferAdminToExecutive($admin, $executive, $amount, now()->toDateString(), $narration);
    } else {
        fwrite(STDERR, "Unknown action\n");
        exit(1);
    }

    fwrite(STDOUT, "OK\n");
    exit(0);
} catch (ValidationException $exception) {
    fwrite(STDOUT, "REJECTED\n");
    exit(2);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage()."\n");
    exit(1);
}
