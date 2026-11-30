<?php

use App\Models\User;
use App\Modules\Customer\CustomerValidation;
use App\Modules\Intelligence\AnalyzeFeedback;
use App\Modules\Intelligence\FeedbackAnalysis;
use App\Modules\Intelligence\ReviewedAspects;
use App\Modules\Operations\FeedbackRetention;
use App\Modules\Operations\IntegrationDeliveryHistory;
use App\Modules\Operations\OfflineLicence;
use App\Modules\Operations\OperationalHealth;
use App\Modules\Operations\ProductEdition;
use App\Modules\Reports\ScheduledReports;
use App\Modules\Workflow\TicketWorkflow;
use App\Modules\Workflow\WorkflowNotices;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('yaandu:bootstrap-admin', function (): int {
    $email = strtolower(trim((string) $this->ask('Administrator email')));
    $name = $this->ask('Administrator name');
    $password = $this->secret('Password');

    Validator::make(compact('email', 'name', 'password'), [
        'email' => ['required', 'email', 'max:255'],
        'name' => ['required', 'string', 'max:255'],
        'password' => ['required', Password::min(12)],
    ])->validate();

    $created = DB::transaction(function () use ($email, $name, $password): bool {
        DB::table('organisation_settings')->where('id', 1)->lockForUpdate()->firstOrFail();
        if (User::exists()) {
            return false;
        }

        $user = new User(compact('email', 'name', 'password'));
        $user->forceFill(['is_administrator' => true])->save();

        return true;
    });

    if (! $created) {
        $this->error('Initial account setup has already been completed.');

        return 1;
    }

    $this->info('Administrator created. Sign in to enrol in multi-factor authentication.');

    return 0;
})->purpose('Create the first installation administrator interactively');

Artisan::command('feedback:purge-expired', function (FeedbackRetention $retention): void {
    $result = $retention->run();
    $this->info('Expired feedback deleted: '.$result['deleted'].'; deferred for private evidence: '.$result['deferred']);
})->purpose('Purge expired feedback and record aggregate deletion evidence');

Schedule::command('feedback:purge-expired')->daily()->withoutOverlapping();

Schedule::call(fn () => DB::table('feedback_email_challenges')->where('expires_at', '<=', now())->delete())
    ->name('feedback:expire-email-challenges')->everyTenMinutes()->withoutOverlapping();

Schedule::call(fn () => app(IntegrationDeliveryHistory::class)->prune())
    ->name('integrations:prune-delivery-history')->daily()->withoutOverlapping();

Artisan::command('reports:backfill-reviewed-aspects', function (ReviewedAspects $aspects): int {
    $result = $aspects->backfill();
    $this->line(json_encode($result, JSON_THROW_ON_ERROR));

    return $result['unreadable'] === 0 ? 0 : 1;
})->purpose('Rebuild report topic counters from historical staff feedback reviews');

Artisan::command('feedback:retention-preview', function (FeedbackRetention $retention): void {
    $this->line(json_encode($retention->preview(), JSON_THROW_ON_ERROR));
})->purpose('Show aggregate impact of the feedback purge without changing data');

Artisan::command('feedback:queue-analysis {--backfill : Include pre-existing eligible feedback}', function (FeedbackAnalysis $analysis): void {
    if (! config('feedback_ai.enabled')) {
        return;
    }

    if ($this->option('backfill')) {
        $eligible = DB::table('feedback')->whereIn('source', config('feedback_ai.sources'))->where('expires_at', '>', now())
            ->whereNotExists(fn ($query) => $query->from('feedback_analyses')->whereColumn('feedback_analyses.feedback_id', 'feedback.id'));
        foreach ($eligible->orderBy('id')->limit(500)->get(['id', 'source', 'message']) as $row) {
            $analysis->enqueue($row->id, $row->source, Crypt::decryptString($row->message));
        }
    }

    $ids = DB::table('feedback_analyses as analysis')->join('feedback', 'feedback.id', '=', 'analysis.feedback_id')
        ->where('feedback.expires_at', '>', now())->whereIn('feedback.source', config('feedback_ai.sources'))
        ->where(fn ($query) => $query->where('analysis.state', 'pending')->orWhere(
            fn ($stale) => $stale->where('analysis.state', 'processing')->where('analysis.claimed_at', '<=', now()->subMinutes(2))
        ))
        ->orderByDesc('analysis.critical_hint')->orderBy('analysis.id')->limit(60)->pluck('analysis.id');

    foreach ($ids as $id) {
        dispatch(new AnalyzeFeedback($id));
    }

    $this->info('Feedback analysis candidates: '.$ids->count());
})->purpose('Queue eligible first-party feedback for private classification');

Schedule::command('feedback:queue-analysis')->everyMinute()->withoutOverlapping();

Artisan::command('workflow:tick', function (TicketWorkflow $workflow): void {
    $uninitialised = DB::table('tickets')->where('status', '<>', 'resolved')->whereNotExists(
        fn ($query) => $query->from('ticket_workflows')->whereColumn('ticket_workflows.ticket_id', 'tickets.id')
    )->orderBy('id')->limit(80)->pluck('id');
    foreach ($uninitialised as $id) {
        DB::transaction(function () use ($workflow, $id): void {
            $ticket = DB::table('tickets')->where('id', $id)->lockForUpdate()->first();
            if ($ticket !== null && $ticket->status !== 'resolved') {
                $workflow->attach($ticket);
            }
        });
    }

    $due = DB::table('ticket_sla_timers')->where('state', 'running')->where(fn ($query) => $query->where('next_escalation_at', '<=', now())->orWhere(
        fn ($reminder) => $reminder->whereNull('reminded_at')->where('remind_at', '<=', now())
    )
    )->orderBy('id')->limit(200)->pluck('id');
    foreach ($due as $id) {
        $workflow->tick($id);
    }
})->purpose('Initialise workflows and produce idempotent SLA reminders and escalations');

Artisan::command('workflow:deliver', function (WorkflowNotices $notices): void {
    $notices->deliver();
})->purpose('Deliver persisted workflow notices');

Schedule::command('workflow:tick')->everyMinute()->withoutOverlapping();
Schedule::command('workflow:deliver')->everyMinute()->withoutOverlapping();

Artisan::command('customer:follow-up', function (CustomerValidation $validation): void {
    $validation->tick();
})->purpose('Record customer follow-ups and unverified closure');

Schedule::command('customer:follow-up')->everyMinute()->withoutOverlapping();

Artisan::command('yaandu:health', function (OperationalHealth $health): int {
    $checks = $health->checks();
    foreach ($checks as $name => $healthy) {
        $this->line($name.' '.($healthy ? 'ok' : 'unavailable'));
    }

    return in_array(false, $checks, true) ? 1 : 0;
})->purpose('Check deployment schema and queue connectivity');

Artisan::command('reports:scheduled', function (ScheduledReports $reports): void {
    $reports->generate();
    $reports->deliver();
})->purpose('Generate approved scheduled reports and deliver eligible notifications');

Schedule::command('reports:scheduled')->everyMinute()->withoutOverlapping();

Artisan::command('yaandu:sso-link {--unlink : Remove the current issuer binding}', function (): int {
    if (! $this->option('unlink') && ! app(ProductEdition::class)->includes('enterprise_sso')) {
        $this->error('Enterprise sign-in is unavailable in this edition.');

        return 1;
    }
    $issuer = config('enterprise_sso.issuer');
    if (! is_string($issuer) || strlen($issuer) > 255 || ! str_starts_with($issuer, 'https://')) {
        $this->error('Configure a valid enterprise issuer first.');

        return 1;
    }
    $email = strtolower(trim((string) $this->ask('Existing staff email')));
    $user = User::where('email', $email)->first();
    if ($user === null) {
        $this->error('Staff account unavailable.');

        return 1;
    }
    $bindings = DB::table('staff_sso_links');
    if ($this->option('unlink')) {
        $bindings->where('issuer', $issuer)->where('user_id', $user->id)->delete();
        $this->info('Enterprise identity binding removed.');

        return 0;
    }
    if (! $user->active || ! $user->hasEnabledTwoFactorAuthentication()) {
        $this->error('Use an active staff account with a confirmed authenticator.');

        return 1;
    }
    $subject = $this->secret('Verified provider subject');
    if (! is_string($subject) || ! preg_match('/^[\x21-\x7e]{1,255}$/D', $subject)) {
        $this->error('Enter a valid provider subject.');

        return 1;
    }
    if (! $bindings->insertOrIgnore(['issuer' => $issuer, 'subject' => $subject, 'user_id' => $user->id, 'created_at' => now()])) {
        $this->error('The provider identity or staff binding already exists.');

        return 1;
    }
    $this->info('Enterprise identity bound to the existing staff account.');

    return 0;
})->purpose('Bind a verified enterprise identity to an existing staff account');

Artisan::command('yaandu:licence-check {manifest} {signature} {public-key} {installation-id}', function (OfflineLicence $licence): int {
    try {
        $edition = $licence->evaluate(
            $this->argument('manifest'),
            $this->argument('signature'),
            $this->argument('public-key'),
            $this->argument('installation-id'),
        );
    } catch (RuntimeException $exception) {
        $this->line(json_encode(['status' => 'rejected', 'reason' => $exception->getMessage()], JSON_THROW_ON_ERROR));

        return 1;
    }

    $this->line(json_encode(['status' => 'valid', 'edition' => $edition], JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Verify a signed licence locally for evaluation');
