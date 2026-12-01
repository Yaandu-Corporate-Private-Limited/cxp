<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require 'vendor/autoload.php';
(require 'bootstrap/app.php')->make(Kernel::class)->bootstrap();

if (! app()->environment('testing') || config('database.connections.pgsql.database') !== 'yaandu_workload'
    || ! str_starts_with((string) config('database.connections.pgsql.host'), '/tmp/yaandu-workload.')) {
    throw new RuntimeException('The HTTP workload fixtures require the disposable workload cluster.');
}

$cookieName = config('session.cookie');
$encryptor = app('encrypter');
$sessionKey = auth('web')->getName();
$store = app('session')->driver();
$sessions = [];
foreach (range(1, 50) as $number) {
    $branch = ($number - 1) % 20 + 1;
    $user = new User([
        'name' => 'Synthetic staff '.$number,
        'email' => 'load-'.$number.'@example.test',
        'password' => Str::random(48),
    ]);
    $user->forceFill(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now()])->save();
    DB::table('staff_grants')->insert(['user_id' => $user->id, 'role' => 'branch_manager', 'branch_id' => $branch]);
    $session = Str::random(40);
    $csrf = Str::random(40);
    $store->setId($session);
    $store->setExists(false);
    $store->replace([$sessionKey => $user->id, '_token' => $csrf, 'staff.mfa_fingerprint' => $user->mfaFingerprint()]);
    $store->save();
    $encoded = $encryptor->encrypt(CookieValuePrefix::create($cookieName, $encryptor->getKey()).$session, false);
    $sessions[] = ['cookie' => $cookieName.'='.rawurlencode($encoded), 'csrf' => $csrf, 'branch' => $branch];
}

if (DB::table('sessions')->count() !== count($sessions)) {
    throw new RuntimeException('The workload session count did not match the fixture count.');
}

DB::table('feedback')->update(['message' => Crypt::encryptString('Synthetic feedback for HTTP workload.')]);

echo json_encode($sessions, JSON_THROW_ON_ERROR);
