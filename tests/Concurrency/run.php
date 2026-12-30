<?php

/*
 * Real-database concurrency tests for gift vouchers. Not part of PHPUnit (SQLite has no
 * row locks). Each "worker" is a separate PHP process; all start at the same instant.
 *
 *   php tests/Concurrency/run.php <host:port> [InnoDB|MyISAM]
 *
 * It creates, and drops, its own database "nv_concurrency". MyISAM is the control run
 * that shows what happens without the storage engine conversion.
 */

use App\Models\IssuedVoucher;
use App\Models\Voucher;
use App\Models\VoucherOrder;
use App\Models\VoucherPaymentEvent;
use App\Models\VoucherRedemption;
use App\Services\Voucher\VoucherIssuer;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

[$host, $port] = explode(':', $argv[1] ?? '127.0.0.1:3306');
$isWorker = ($argv[2] ?? '') === '--worker';
$engine = $isWorker ? (getenv('NV_ENGINE') ?: 'InnoDB') : ($argv[2] ?? 'InnoDB');
const DATABASE = 'nv_concurrency';
const SECRET = 'concurrency-test-secret';
$mailLog = sys_get_temp_dir().DIRECTORY_SEPARATOR."nv-mail-$port.log";

foreach ([
    'APP_ENV' => 'local', 'APP_DEBUG' => 'true', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $host, 'DB_PORT' => $port,
    'DB_DATABASE' => DATABASE, 'DB_USERNAME' => 'root', 'DB_PASSWORD' => '', 'DB_URL' => '',
    'CACHE_STORE' => 'database', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'LOG_CHANNEL' => 'null',
    'VOUCHER_DOMAIN' => 'voucher.nandinibali.test', 'DISABLE_VOUCHER_FEATURE' => 'false',
    'FLYWIRE_ENABLED' => 'false', 'FLYWIRE_ENVIRONMENT' => 'demo', 'FLYWIRE_DEMO_SHARED_SECRET' => SECRET,
    'FLYWIRE_SHARED_SECRET' => SECRET, 'FLYWIRE_ISSUE_ON_STATUSES' => 'guaranteed',
    // Never a real relay: calls are faked below and counted.
    'MEMBERSHIP_EMAIL_RELAY_URL' => 'https://relay.invalid/send', 'MEMBERSHIP_EMAIL_RELAY_TOKEN' => 'x',
] as $key => $value) {
    putenv("$key=$value");
    $_ENV[$key] = $_SERVER[$key] = $value;
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';

if (! $isWorker) {
    $pdo = new PDO("mysql:host=$host;port=$port", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('drop database if exists '.DATABASE);
    $pdo->exec('create database '.DATABASE.' character set utf8mb4 collate utf8mb4_unicode_ci');
}

$app->make(ConsoleKernel::class)->bootstrap();
if ($app->configurationIsCached()) {
    exit("Run php artisan config:clear first.\n");
}

Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Http::fake(function ($request) use ($mailLog) {
    file_put_contents($mailLog, json_encode([$request['to'], $request['subject']])."\n", FILE_APPEND | LOCK_EX);
    usleep(300_000); // a relay is slow

    return Illuminate\Support\Facades\Http::response(['ok' => true]);
});

/* ---------------------------------------------------------------- worker */

if ($isWorker) {
    $job = json_decode(base64_decode($argv[3]), true);

    if ($job['now'] ?? null) {
        Carbon\Carbon::setTestNow(Carbon\CarbonImmutable::parse($job['now'], 'Asia/Makassar'));
        Carbon\CarbonImmutable::setTestNow(Carbon\CarbonImmutable::parse($job['now'], 'Asia/Makassar'));
    }

    // Widen the race window: hold each row lock for a while.
    DB::listen(function ($query): void {
        if (preg_match('/^select \* from `(voucher_orders|issued_vouchers|vouchers)`/i', $query->sql)) {
            usleep(250_000);
        }
    });

    if (($job['fail'] ?? null) === 'second-issue') {
        $made = 0;
        IssuedVoucher::creating(function () use (&$made): void {
            if (++$made === 2) {
                throw new RuntimeException('Simulated failure while issuing.');
            }
        });
    }
    if (($job['fail'] ?? null) === 'redeem-save') {
        IssuedVoucher::saving(fn () => throw new RuntimeException('Simulated failure while redeeming.'));
    }

    while (microtime(true) < $job['start']) {
        usleep(1000);
    }

    try {
        $result = match ($job['do']) {
            'callback' => (function () use ($job, $app) {
                $request = Illuminate\Http\Request::create('/api/flywire/notifications', 'POST', server: [
                    'CONTENT_TYPE' => 'application/json',
                    'HTTP_X_FLYWIRE_DIGEST' => $job['digest'],
                ], content: $job['body']);
                $response = $app->make(HttpKernel::class)->handle($request);

                return $response->getStatusCode().' '.$response->getContent();
            })(),
            'redeem' => tap('redeemed', fn () => app(App\Services\Voucher\VoucherRedemptionService::class)
                ->redeem(IssuedVoucher::findOrFail($job['id']), $job['data'])),
            'expire' => json_encode(app(App\Services\Voucher\GiftVoucherExpirationService::class)->expire()),
            'checkout' => (function () use ($job) {
                $voucher = Voucher::findOrFail($job['id']);
                app(App\Services\Voucher\Cart\VoucherCartService::class)->add($voucher, [
                    'quantity' => 1, 'purchase_for' => 'self', 'recipient_name' => 'R', 'recipient_email' => 'r@example.test', 'delivery_method' => 'email',
                ]);
                // The product changes between the cart and the payment.
                usleep($job['pause'] ?? 0);

                return app(App\Services\Voucher\VoucherCheckoutService::class)->createOrderAndPayment([
                    'purchaser_first_name' => 'A', 'purchaser_last_name' => 'B', 'purchaser_email' => 'a@example.test', 'billing_country_code' => 'ID',
                ])->order_number;
            })(),
            'admin' => tap('saved', function () use ($job): void {
                usleep($job['pause'] ?? 0);
                Voucher::findOrFail($job['id'])->fill($job['data'])->save();
            }),
        };
    } catch (Throwable $e) {
        $result = 'ERROR '.class_basename($e).': '.substr($e->getMessage(), 0, 160);
    }

    echo "\nRESULT ".$result;
    exit;
}

/* ---------------------------------------------------------------- master */

$fails = 0;
$check = function (string $label, bool $ok, mixed $detail = null) use (&$fails): void {
    echo ($ok ? '  PASS ' : '  FAIL ').$label.(! $ok && $detail !== null ? '  '.json_encode($detail) : '')."\n";
    $fails += $ok ? 0 : 1;
};

Artisan::call('migrate', ['--force' => true]);
if ($engine === 'InnoDB') {
    foreach (['vouchers', 'voucher_orders', 'voucher_order_items', 'voucher_payment_events', 'issued_vouchers', 'voucher_redemptions'] as $table) {
        DB::statement("alter table `$table` engine=InnoDB");
    }
}
echo 'Server '.DB::selectOne('select version() v')->v.", voucher tables: $engine\n";

$run = function (array $jobs) use ($host, $port, $engine): array {
    $start = microtime(true) + 3.5;
    $processes = [];

    foreach ($jobs as $job) {
        $command = [PHP_BINARY, '-d', 'xdebug.mode=off', __FILE__, "$host:$port", '--worker', base64_encode(json_encode($job + ['start' => $start]))];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, getenv() + ['NV_ENGINE' => $engine]);
        $processes[] = [$process, $pipes];
    }

    return array_map(function (array $entry): string {
        [$process, $pipes] = $entry;
        $out = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
        proc_close($process);

        return str_contains($out, 'RESULT ') ? substr($out, strpos($out, 'RESULT ') + 7) : 'NO RESULT '.substr($out, 0, 400);
    }, $processes);
};

$sequence = 0;
$order = function (int $quantity = 1, array $voucherAttributes = []) use (&$sequence): VoucherOrder {
    $sequence++;
    $voucher = Voucher::factory()->create($voucherAttributes);
    $order = VoucherOrder::create([
        'order_number' => "NDN-CONC-$sequence", 'access_token_hash' => hash('sha256', 'token'), 'purchaser_first_name' => 'A',
        'purchaser_last_name' => 'B', 'purchaser_email' => 'buyer@example.test', 'billing_country_code' => 'ID', 'currency' => 'IDR',
        'subtotal' => 1000000, 'total_amount' => 1000000, 'payment_status' => 'payment_session_created', 'order_status' => 'pending_payment',
    ]);
    $order->items()->create([
        'voucher_id' => $voucher->id, 'voucher_title' => $voucher->title, 'voucher_type' => 'spa', 'quantity' => $quantity,
        'unit_price' => 1000000, 'line_total' => 1000000, 'currency' => 'IDR', 'recipient_name' => 'R', 'recipient_email' => 'buyer@example.test',
        'voucher_snapshot' => array_merge(['validity_type' => $voucher->validity_type, 'validity_days' => 365], $voucher->fixedPeriod()?->toArray() ?? []),
    ]);

    return $order;
};

$callback = function (VoucherOrder $order, array $extra = [], string $amount = '100000000', string $status = 'guaranteed'): array {
    $body = json_encode(['event_type' => $status, 'data' => ['payment_id' => 'PAY-'.$order->order_number, 'external_reference' => $order->order_number, 'amount_to' => $amount, 'currency_to' => 'IDR']] + $extra);

    return ['do' => 'callback', 'body' => $body, 'digest' => base64_encode(hash_hmac('sha256', $body, SECRET, true))];
};
$issuedFor = fn (VoucherOrder $o): int => $o->issuedVouchers()->count();
$mails = function () use ($mailLog): int {
    $n = is_file($mailLog) ? count(file($mailLog)) : 0;
    @unlink($mailLog);

    return $n;
};
$mails();
$ok200 = fn (array $results): bool => count(array_filter($results, fn ($r) => str_starts_with($r, '200'))) === count($results);

echo "Payments\n";
foreach ([2 => 'two identical callbacks', 8 => 'eight identical callbacks'] as $n => $label) {
    $o = $order(3);
    $job = $callback($o);
    $r = $run(array_fill(0, $n, $job));
    $check("$label: all accepted", $ok200($r), $r);
    $check("$label: exactly 3 vouchers", $issuedFor($o) === 3, $issuedFor($o));
    $check("$label: one payment event", VoucherPaymentEvent::where('voucher_order_id', $o->id)->count() === 1);
    $check("$label: order paid and completed", $o->fresh()->payment_status === 'paid' && $o->fresh()->order_status === 'completed');
    $sent = $mails();
    $check("$label: each voucher emailed once", $sent === 3, $sent);
}
$o = $order(2);
$r = $run(array_map(fn ($i) => $callback($o, ['event_date' => "2027-01-01T00:00:0{$i}Z"]), range(0, 7)));
$check('eight distinct callbacks for one order: all accepted', $ok200($r), $r);
$check('eight distinct callbacks: exactly 2 vouchers', $issuedFor($o) === 2, $issuedFor($o));
$sent = $mails();
$check('eight distinct callbacks: each voucher emailed once', $sent === 2, $sent);

$o = $order(1);
$run([$callback($o), $callback($o, [], status: 'delivered'), $callback($o, [], status: 'initiated')]);
$check('mixed statuses at once: paid, one voucher', $o->fresh()->payment_status === 'paid' && $issuedFor($o) === 1, [$o->fresh()->payment_status, $issuedFor($o)]);

$job = $callback($o);
$before = [$o->fresh()->updated_at->toString(), $issuedFor($o)];
$r = $run([$job])[0];
$check('previously processed callback: reported duplicate, nothing changes', str_contains($r, 'duplicate') && $before === [$o->fresh()->updated_at->toString(), $issuedFor($o)], $r);

$o = $order(1);
$r = $run(array_fill(0, 4, $callback($o, [], '100000')));
$check('underpayment x4: no voucher, held for review', $ok200($r) && $issuedFor($o) === 0 && isset($o->fresh()->metadata['payment_review']), $r);

$o = $order(1);
$events = VoucherPaymentEvent::count();
$job = $callback($o);
$job['digest'] = 'forged';
$r = $run([$job])[0];
$check('invalid signature: 403 and nothing stored', str_starts_with($r, '403') && VoucherPaymentEvent::count() === $events && $issuedFor($o) === 0, $r);

$o = $order(3);
$job = $callback($o);
$r = $run([$job + ['fail' => 'second-issue']])[0];
$check('failure while issuing: 500 so Flywire retries', str_starts_with($r, '500'), $r);
$check('failure while issuing: no partial vouchers', $issuedFor($o) === 0, $issuedFor($o));
$check('failure while issuing: order left unpaid', $o->fresh()->payment_status === 'payment_session_created', $o->fresh()->payment_status);
$r = $run([$job])[0];
$check('retry of the same callback succeeds', str_starts_with($r, '200') && $issuedFor($o) === 3 && $o->fresh()->payment_status === 'paid', $r);
$mails();

$o = $order(1, ['validity_type' => 'fixed_period', 'booking_start_date' => '2027-01-01', 'booking_expiry_date' => '2027-03-29', 'stay_start_date' => '2027-01-01', 'stay_end_date' => '2027-03-31', 'minimum_stay_nights' => 3]);
$r = $run(array_fill(0, 3, $callback($o) + ['now' => '2027-04-02 10:00:00']));
$issued = $o->issuedVouchers()->first();
$check('payment confirmed after booking expiry: issued once', $ok200($r) && $issuedFor($o) === 1, $r);
$check('... with the original stay period, and flagged', $issued?->expires_at->toDateString() === '2027-03-31' && ($o->fresh()->metadata['confirmed_after_booking_closed'] ?? false) === true);
$mails();

echo "Redemption\n";
$issue = function (array $snapshot = []) use ($order): IssuedVoucher {
    $o = $order(1);
    if ($snapshot) {
        $item = $o->items()->first();
        $item->update(['voucher_snapshot' => array_merge($item->voucher_snapshot, $snapshot)]);
    }
    app(VoucherIssuer::class)->issueForOrder($o);

    return $o->issuedVouchers()->firstOrFail();
};
$v = $issue();
$mails();
$r = $run(array_fill(0, 8, ['do' => 'redeem', 'id' => $v->id, 'data' => []]));
$count = VoucherRedemption::where('issued_voucher_id', $v->id)->count();
$check('eight simultaneous redemptions: exactly one', $count === 1, $count);
$v = $issue(['allow_partial_redemption' => true]);
$r = $run(array_fill(0, 6, ['do' => 'redeem', 'id' => $v->id, 'data' => ['amount' => 300000]]));
$total = (int) VoucherRedemption::where('issued_voucher_id', $v->id)->sum('amount');
$left = (int) $v->fresh()->remaining_value;
$check('six simultaneous partial redemptions: never more than the value', $total === 900000 && $left === 100000, [$total, $left]);
$v = $issue();
$r = $run([['do' => 'redeem', 'id' => $v->id, 'data' => [], 'fail' => 'redeem-save']])[0];
$check('failure while redeeming: no redemption row, voucher untouched', VoucherRedemption::where('issued_voucher_id', $v->id)->count() === 0 && $v->fresh()->status === 'active', $r);
$mails();

echo "Expiry, administration and checkout\n";
$promo = ['validity_type' => 'fixed_period', 'booking_start_date' => '2027-01-01', 'booking_expiry_date' => '2027-03-29', 'stay_start_date' => '2027-01-01', 'stay_end_date' => '2027-03-31', 'minimum_stay_nights' => 3];
$many = Voucher::factory()->count(20)->create($promo);
$standard = Voucher::factory()->create();
$r = $run(array_fill(0, 6, ['do' => 'expire', 'now' => '2027-03-29 00:00:00']));
$deactivated = array_sum(array_map(fn ($x) => json_decode($x, true)['deactivated'] ?? 0, $r));
$already = Voucher::where('validity_type', 'fixed_period')->where('booking_expiry_date', '<=', '2027-03-29')->count();
$check('six simultaneous cron runs: each product deactivated once', $deactivated === $already && $already >= 20, [$deactivated, $already, $r]);
$check('... no errors, standard product untouched', ! array_filter($r, fn ($x) => str_starts_with($x, 'ERROR')) && $standard->fresh()->is_active, $r);

$a = Voucher::factory()->create($promo);
$r = $run([
    ['do' => 'expire', 'now' => '2027-03-29 00:00:01'],
    ['do' => 'admin', 'id' => $a->id, 'data' => ['title' => 'Renamed by admin'], 'now' => '2027-03-29 00:00:01'],
]);
$a->refresh();
$check('admin edit during expiry: both changes kept', $a->title === 'Renamed by admin' && ! $a->is_active && $a->deactivation_reason === 'expired', [$a->title, $a->is_active, $a->deactivation_reason]);
$r = $run([['do' => 'admin', 'id' => $a->id, 'data' => ['is_active' => true], 'now' => '2027-03-29 08:00:00']])[0];
$check('admin cannot re-activate an expired promotion', str_starts_with($r, 'ERROR') && ! $a->fresh()->is_active, $r);
$b = Voucher::factory()->create($promo);
$run([
    ['do' => 'admin', 'id' => $b->id, 'data' => ['is_active' => false], 'now' => '2027-03-29 00:00:01'],
    ['do' => 'expire', 'now' => '2027-03-29 00:00:01'],
]);
$check('manual disable racing expiry: inactive either way', ! $b->fresh()->is_active && in_array($b->fresh()->deactivation_reason, ['manual', 'expired'], true), $b->fresh()->deactivation_reason);

$c = Voucher::factory()->create($promo);
$orders = VoucherOrder::count();
$r = $run([['do' => 'checkout', 'id' => $c->id, 'now' => '2027-03-28 23:59:59']])[0];
$check('checkout at 28 March 23:59:59 succeeds', str_starts_with($r, 'NDN-') && VoucherOrder::count() === $orders + 1, $r);
$orders++;
$r = $run([['do' => 'checkout', 'id' => $c->id, 'now' => '2027-03-29 00:00:00']])[0];
$check('checkout at 29 March 00:00:00 refused, nothing stored', str_starts_with($r, 'ERROR') && VoucherOrder::count() === $orders, $r);
$d = Voucher::factory()->create($promo);
$r = $run([
    ['do' => 'checkout', 'id' => $d->id, 'now' => '2027-03-28 12:00:00', 'pause' => 1_500_000],
    ['do' => 'admin', 'id' => $d->id, 'data' => ['booking_expiry_date' => '2027-03-20'], 'now' => '2027-03-28 12:00:00', 'pause' => 300_000],
]);
$check('product expires during checkout: order refused, no orphan order', str_starts_with($r[0], 'ERROR') && VoucherOrder::count() === $orders, $r);

DB::disconnect();
$pdo->exec('drop database '.DATABASE);
@unlink($mailLog);
echo $fails ? "\n$fails FAILED\n" : "\nALL PASSED\n";
exit($fails ? 1 : 0);
