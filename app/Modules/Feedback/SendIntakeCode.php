<?php

namespace App\Modules\Feedback;

use App\Modules\Customer\CustomerAccess;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendIntakeCode implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(private string $reference, private string $email, private string $code) {}

    public function handle(): void
    {
        if (! config('feedback.intake_otp_enabled') || config('mail.default') === 'log'
            || ! DB::table('feedback_email_challenges')->where('reference', $this->reference)
                ->where('code_digest', CustomerAccess::digest('feedback-intake-code', $this->reference.':'.$this->code))
                ->where('email_digest', CustomerAccess::digest('feedback-intake-email', $this->email))->whereNull('submission_digest')->where('expires_at', '>', now())->exists()) {
            return;
        }

        Mail::raw('Your Yaandu CX feedback verification code is '.$this->code.'. It expires in ten minutes.',
            fn ($message) => $message->to($this->email)->subject('Yaandu CX feedback verification'));
    }
}
