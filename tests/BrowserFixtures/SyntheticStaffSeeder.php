<?php

namespace Tests\BrowserFixtures;

use App\Models\User;
use Illuminate\Database\Seeder;
use LogicException;

class SyntheticStaffSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite') {
            throw new LogicException('The browser fixtures require a testing SQLite database.');
        }

        foreach (['desktop', 'tablet', 'mobile'] as $viewport) {
            $user = new User([
                'name' => 'Synthetic Administrator',
                'email' => "browser-{$viewport}@example.test",
                'password' => 'synthetic-browser-password',
            ]);
            $user->forceFill([
                'is_administrator' => true,
                'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
                'two_factor_recovery_codes' => encrypt(json_encode(['synthetic-browser-recovery'], JSON_THROW_ON_ERROR)),
                'two_factor_confirmed_at' => now(),
            ])->save();
        }
    }
}
