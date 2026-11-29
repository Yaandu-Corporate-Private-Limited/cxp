<?php

namespace App\Modules\Customer;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendCustomerCode implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(private int $case, private string $email, private string $code) {}

    public function handle(CustomerAccess $access): void
    {
        if (! config('customer.otp_enabled') || config('mail.default') === 'log' || ! $access->cases()->where('cases.id', $this->case)->exists()
            || ! DB::table('customer_challenges')->where('case_id', $this->case)
                ->where('digest', CustomerAccess::digest('customer-otp', $this->case.':'.$this->code))
                ->where('expires_at', '>', now())->exists()) {
            return;
        }

        Mail::raw('Your Yaandu CX sign-in code is '.$this->code.'. It expires in ten minutes.',
            fn ($message) => $message->to($this->email)->subject('Your Yaandu CX sign-in code'));
    }
}
