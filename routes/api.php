<?php

use App\Http\Middleware\CustomerSameOrigin;
use App\Http\Middleware\RequireEditionFeature;
use App\Modules\Access\StaffAccess;
use App\Modules\Access\StaffController;
use App\Modules\Cases\CaseController;
use App\Modules\Cases\EvidenceController;
use App\Modules\Cases\TicketController;
use App\Modules\Customer\CustomerCaseController;
use App\Modules\Customer\CustomerSignInController;
use App\Modules\Feedback\ChannelController;
use App\Modules\Feedback\FeedbackAttachmentController;
use App\Modules\Feedback\FeedbackTranslationController;
use App\Modules\Feedback\InboxController;
use App\Modules\Feedback\IntakeController;
use App\Modules\Identity\ChangeStaffPassword;
use App\Modules\Improvement\ImprovementController;
use App\Modules\Intelligence\ReviewController;
use App\Modules\Management\ManagementAssistantController;
use App\Modules\Operations\FeedbackWebhook;
use App\Modules\Operations\IntegrationConnectionController;
use App\Modules\Operations\OperationsConsoleController;
use App\Modules\Operations\ProductEdition;
use App\Modules\Organisation\SettingsController;
use App\Modules\Organisation\StructureController;
use App\Modules\Recognition\RecognitionController;
use App\Modules\Reports\ReportBuilderController;
use App\Modules\Reports\ReportController;
use App\Modules\Reports\ReportQueries;
use App\Modules\Reports\ReportScheduleController;
use App\Modules\Reports\RoleDashboardController;
use App\Modules\Resolution\CaseResponseController;
use App\Modules\Workflow\NoticeController;
use App\Modules\Workflow\NotificationTemplateController;
use App\Modules\Workflow\TicketSlaController;
use App\Modules\Workflow\WorkflowPolicyController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::post('/v1/staff/invitations/accept', [StaffController::class, 'accept'])->middleware('throttle:10,1');

Route::post('/v1/integrations/feedback/events', FeedbackWebhook::class)
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->middleware('throttle:30,1');

Route::post('/v1/integrations/feedback/{connection}/events', [FeedbackWebhook::class, 'connection'])->whereUlid('connection')->middleware(RequireEditionFeature::class.':managed_connections')
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->middleware('throttle:30,1');

Route::prefix('v1/public/feedback')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->group(function (): void {
    Route::post('/email-code', [IntakeController::class, 'requestEmailCode'])
        ->middleware([CustomerSameOrigin::class, 'throttle:6,1,feedback-email-code']);
    Route::get('/{key?}', [IntakeController::class, 'form'])->where('key', '[0-9A-Z]{26}')->middleware('throttle:60,1');
    Route::post('/{key?}', [IntakeController::class, 'submit'])->where('key', '[0-9A-Z]{26}')->middleware('throttle:10,1');
});

Route::prefix('v1/customer')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
    ->middleware(CustomerSameOrigin::class)->group(function (): void {
        Route::post('/code', [CustomerSignInController::class, 'requestCode'])->middleware('throttle:6,1');
        Route::post('/session', [CustomerSignInController::class, 'signIn'])->middleware('throttle:12,1');
        Route::delete('/session', [CustomerSignInController::class, 'signOut']);
        Route::get('/case', [CustomerCaseController::class, 'show'])->middleware('throttle:60,1');
        Route::post('/replies', [CustomerCaseController::class, 'reply'])->middleware('throttle:15,1');
        Route::post('/decision', [CustomerCaseController::class, 'decide'])->middleware('throttle:15,1');
    });

Route::prefix('v1')->middleware('auth:sanctum')->group(function (): void {
    Route::get('/staff/me', function (Request $request): array {
        $user = $request->user();

        $access = app(StaffAccess::class);
        $verified = $access->verified($user);
        $branding = DB::table('organisation_settings')->where('id', 1)->first(['display_name', 'accent_colour', 'logo', 'font', 'timezone']);

        return ['data' => [
            'id' => $user->id,
            'realtime' => config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key')
                ? ['key' => config('broadcasting.connections.reverb.key'), 'port' => config('broadcasting.reverb_browser_port')]
                : null,
            'name' => $user->name, 'email' => $user->email,
            'administrator' => (bool) $user->is_administrator,
            'branding' => $branding,
            'features' => app(ProductEdition::class)->features(),
            'canViewCapa' => app(StaffAccess::class)->allows($user, 'capa.view')
                || app(StaffAccess::class)->scope($user, DB::table('departments'), 'branch_id', 'id', 'capa.view')->exists(),
            'canViewReports' => app(ReportQueries::class)->allowed($request),
            'verified' => $verified,
            'branches' => $verified && $request->boolean('navigation')
                ? $access->scope($user, DB::table('branches'), 'id', null, 'structure.view')
                    ->where('active', true)->orderBy('name')->get(['id', 'name', 'active'])
                : [],
            'preferred_locale' => $user->preferred_locale,
            'email_notifications' => $user->email_notifications,
            'mfaEnabled' => $user->hasEnabledTwoFactorAuthentication(),
            'canManageOrganisation' => Gate::allows('manage-organisation'),
        ]];
    });

    Route::get('/organisation/settings', [SettingsController::class, 'show'])
        ->can('manage-organisation');
    Route::put('/organisation/settings', [SettingsController::class, 'update'])
        ->can('manage-organisation');

    Route::get('/organisation/structure/export', [StructureController::class, 'export']);
    Route::get('/organisation/structure', [StructureController::class, 'index']);
    Route::get('/branches/{id}', [StructureController::class, 'showBranch'])->whereNumber('id');
    Route::get('/departments/{id}', [StructureController::class, 'showDepartment'])->whereNumber('id');
    Route::post('/branches', [StructureController::class, 'saveBranch']);
    Route::put('/branches/{id}', [StructureController::class, 'saveBranch'])->whereNumber('id');
    Route::post('/branches/{branch}/departments', [StructureController::class, 'saveDepartment'])->whereNumber('branch');
    Route::put('/branches/{branch}/departments/{id}', [StructureController::class, 'saveDepartment'])->whereNumber(['branch', 'id']);
    Route::post('/branches/{branch}/categories', [StructureController::class, 'saveCategory'])->whereNumber('branch');
    Route::put('/branches/{branch}/categories/{id}', [StructureController::class, 'saveCategory'])->whereNumber(['branch', 'id']);
    Route::get('/organisation/templates', [StructureController::class, 'templates'])->can('manage-organisation');
    Route::post('/branches/{branch}/template', [StructureController::class, 'applyTemplate'])->whereNumber('branch')->can('manage-organisation');

    Route::get('/recognition', [RecognitionController::class, 'index']);
    Route::get('/recognition/{suggestion}', [RecognitionController::class, 'show'])->whereNumber('suggestion');
    Route::post('/recognition/{suggestion}/nomination', [RecognitionController::class, 'nominate'])->whereNumber('suggestion');
    Route::post('/recognition/{suggestion}/decision', [RecognitionController::class, 'decide'])->whereNumber('suggestion');

    Route::get('/improvement-plans', [ImprovementController::class, 'index']);
    Route::post('/improvement-plans', [ImprovementController::class, 'create']);
    Route::prefix('/improvement-plans/{reference}')->whereUlid('reference')->group(function (): void {
        Route::get('/', [ImprovementController::class, 'show']);
        Route::put('/', [ImprovementController::class, 'revise']);
        Route::post('/tickets', [ImprovementController::class, 'link']);
        Route::post('/actions', [ImprovementController::class, 'action']);
        Route::put('/actions/{action}', [ImprovementController::class, 'complete'])->whereNumber('action');
        Route::post('/monitor', [ImprovementController::class, 'monitor']);
        Route::post('/review', [ImprovementController::class, 'review']);
    });

    Route::get('/management-assistant', [ManagementAssistantController::class, 'index'])->middleware(RequireEditionFeature::class.':management_assistant');
    Route::post('/management-assistant/answer', [ManagementAssistantController::class, 'answer'])->middleware('throttle:30,1')->middleware(RequireEditionFeature::class.':management_assistant');
    Route::get('/report-schedules', [ReportScheduleController::class, 'index'])->middleware(RequireEditionFeature::class.':scheduled_reports');
    Route::post('/report-schedules', [ReportScheduleController::class, 'create'])->middleware('throttle:15,1')->middleware(RequireEditionFeature::class.':scheduled_reports');
    Route::put('/report-schedules/{schedule}', [ReportScheduleController::class, 'decide'])->whereNumber('schedule')->middleware('throttle:30,1')->middleware(RequireEditionFeature::class.':scheduled_reports');
    Route::prefix('report-builder')->middleware([RequireEditionFeature::class.':report_builder', 'throttle:30,1'])->group(function (): void {
        Route::get('/', [ReportBuilderController::class, 'index']);
        Route::post('/', [ReportBuilderController::class, 'save']);
        Route::post('/preview', [ReportBuilderController::class, 'preview']);
        Route::put('/{reference}', [ReportBuilderController::class, 'save'])->whereUlid('reference');
        Route::delete('/{reference}', [ReportBuilderController::class, 'delete'])->whereUlid('reference');
    });
    Route::get('/role-dashboards', RoleDashboardController::class)->middleware('throttle:30,1');
    Route::get('/reports', [ReportController::class, 'index'])->middleware('throttle:60,1');
    Route::get('/reports/charts/{chart}', [ReportController::class, 'chart'])->where('chart', '[a-z_]+')->middleware('throttle:30,1');
    Route::get('/reports/comparison/{metric}', [ReportController::class, 'comparison'])->where('metric', '[a-z_]+')->middleware('throttle:30,1')->middleware(RequireEditionFeature::class.':report_comparisons');
    Route::get('/reports/{metric}', [ReportController::class, 'detail'])->where('metric', '[a-z_]+')->middleware('throttle:60,1');
    Route::get('/reports/{metric}/export', [ReportController::class, 'export'])->where('metric', '[a-z_]+')->middleware('throttle:15,1');
    Route::get('/operations/setup', [OperationsConsoleController::class, 'setup'])
        ->can('manage-organisation')->middleware('throttle:30,1,organisation-setup');
    Route::prefix('operations')->middleware(['can:manage-organisation', 'throttle:30,1'])->group(function (): void {
        Route::get('/status', [OperationsConsoleController::class, 'status']);
        Route::post('/reviews', [OperationsConsoleController::class, 'submitPolicy']);
        Route::put('/reviews/{review}', [OperationsConsoleController::class, 'decidePolicy'])->whereNumber('review');
        Route::post('/audit/export', [OperationsConsoleController::class, 'export'])->middleware('throttle:5,1,audit-export');
        Route::get('/audit', [OperationsConsoleController::class, 'audit']);
        Route::get('/retention', [OperationsConsoleController::class, 'retention']);
    });
    Route::get('/integration-connections/{reference}/delivery-history', [IntegrationConnectionController::class, 'history'])
        ->whereUlid('reference')->can('manage-organisation')->middleware([RequireEditionFeature::class.':managed_connections', 'throttle:30,1']);
    Route::get('/integration-connections', [IntegrationConnectionController::class, 'index'])->can('manage-organisation')->middleware(RequireEditionFeature::class.':managed_connections');
    Route::post('/integration-connections', [IntegrationConnectionController::class, 'create'])->can('manage-organisation')->middleware(RequireEditionFeature::class.':managed_connections');
    Route::put('/integration-connections/{reference}', [IntegrationConnectionController::class, 'update'])->whereUlid('reference')->can('manage-organisation')->middleware(RequireEditionFeature::class.':managed_connections');
    Route::prefix('notification-templates')->middleware(['can:manage-organisation', 'throttle:30,1'])->group(function (): void {
        Route::get('/', [NotificationTemplateController::class, 'index']);
        Route::put('/{template}', [NotificationTemplateController::class, 'publish'])->where('template', '[a-z_]+');
    });
    Route::get('/workflow-policies', [WorkflowPolicyController::class, 'index'])->can('manage-organisation');
    Route::post('/workflow-policies/validate', [WorkflowPolicyController::class, 'validateDraft'])->can('manage-organisation');
    Route::post('/workflow-policies', [WorkflowPolicyController::class, 'publish'])->can('manage-organisation');
    Route::get('/tickets/{reference}/sla', [TicketSlaController::class, 'show'])->where('reference', '[0-9A-Z]{26}');
    Route::post('/tickets/{reference}/sla/milestones', [TicketSlaController::class, 'milestone'])->where('reference', '[0-9A-Z]{26}');
    Route::post('/tickets/{reference}/sla/exceptions', [TicketSlaController::class, 'requestException'])->where('reference', '[0-9A-Z]{26}');
    Route::put('/tickets/{reference}/sla/exceptions/{exception}', [TicketSlaController::class, 'decideException'])->where('reference', '[0-9A-Z]{26}')->whereNumber('exception');
    Route::put('/tickets/{reference}/sla/events/{event}', [TicketSlaController::class, 'acknowledge'])->where('reference', '[0-9A-Z]{26}')->whereNumber('event');
    Route::get('/workflow-notices', [NoticeController::class, 'index']);
    Route::put('/workflow-notices/{notice}', [NoticeController::class, 'read'])->whereNumber('notice');

    Route::get('/cases', [CaseController::class, 'index']);
    Route::post('/cases', [CaseController::class, 'store']);
    Route::get('/cases/options/{branch}', [CaseController::class, 'options'])->whereNumber('branch');
    Route::get('/cases/suggestions/{reference}', [CaseController::class, 'suggestions'])->where('reference', '[0-9A-Z]{26}');
    Route::get('/cases/{reference}', [CaseController::class, 'show'])->where('reference', '[0-9A-Z]{26}');
    Route::put('/cases/{reference}/routing-decision', [CaseController::class, 'routingDecision'])->whereUlid('reference');
    Route::put('/cases/{reference}', [CaseController::class, 'update'])->where('reference', '[0-9A-Z]{26}');
    Route::post('/cases/{reference}/customer/close', [CustomerCaseController::class, 'close'])->whereUlid('reference');
    Route::post('/tickets/{reference}/escalate', [TicketController::class, 'escalate'])->whereUlid('reference')->middleware('throttle:10,1,manual-escalation');
    Route::get('/cases/{reference}/customer/evidence/{validation}', [CustomerCaseController::class, 'evidence'])->whereUlid('reference')->whereNumber('validation');
    Route::get('/cases/{reference}/customer', [CustomerCaseController::class, 'staff'])->whereUlid('reference');
    Route::get('/cases/{reference}/response-suggestion', [CaseResponseController::class, 'suggest'])
        ->whereUlid('reference')->middleware('throttle:20,1');
    Route::get('/cases/{reference}/responses', [CaseResponseController::class, 'show'])->whereUlid('reference');
    Route::post('/cases/{reference}/responses', [CaseResponseController::class, 'draft'])->whereUlid('reference');
    Route::put('/cases/{reference}/responses/{response}', [CaseResponseController::class, 'transition'])->whereUlid('reference')->whereNumber('response');
    Route::get('/cases/{reference}/resolution-preview', [CaseResponseController::class, 'preview'])->whereUlid('reference');
    Route::post('/cases/{reference}/tickets', [TicketController::class, 'create'])->where('reference', '[0-9A-Z]{26}');
    Route::post('/tickets/deadline-summary', [TicketController::class, 'deadlineSummary']);
    Route::get('/tickets', [TicketController::class, 'index']);
    Route::get('/tickets/{reference}', [TicketController::class, 'show'])->where('reference', '[0-9A-Z]{26}');
    Route::put('/tickets/{reference}/routing-decision', [TicketController::class, 'routingDecision'])->whereUlid('reference');
    Route::post('/tickets/{reference}/assignment/reject', [TicketController::class, 'rejectAssignment'])->where('reference', '[0-9A-Z]{26}');
    Route::put('/tickets/bulk-assignment', [TicketController::class, 'bulkAssignment'])->middleware('throttle:10,1,bulk-assignment');
    Route::put('/tickets/{reference}/assignment', [TicketController::class, 'assignment'])->where('reference', '[0-9A-Z]{26}');
    Route::put('/tickets/{reference}/investigation', [TicketController::class, 'investigation'])->where('reference', '[0-9A-Z]{26}');
    Route::post('/tickets/{reference}/comments', [TicketController::class, 'comment'])->where('reference', '[0-9A-Z]{26}');
    Route::post('/tickets/{reference}/dependencies', [TicketController::class, 'addDependency'])->where('reference', '[0-9A-Z]{26}');
    Route::delete('/tickets/{reference}/dependencies/{required}', [TicketController::class, 'removeDependency'])
        ->where(['reference' => '[0-9A-Z]{26}', 'required' => '[0-9A-Z]{26}']);
    Route::post('/tickets/{reference}/transition', [TicketController::class, 'transition'])->where('reference', '[0-9A-Z]{26}');
    Route::get('/tickets/{reference}/attachments', [EvidenceController::class, 'index'])->where('reference', '[0-9A-Z]{26}');
    Route::post('/tickets/{reference}/attachments', [EvidenceController::class, 'upload'])->where('reference', '[0-9A-Z]{26}')->middleware('throttle:15,1');
    Route::get('/tickets/{reference}/attachments/{attachment}/link', [EvidenceController::class, 'link'])->where(['reference' => '[0-9A-Z]{26}', 'attachment' => '[0-9A-Z]{26}']);
    Route::get('/tickets/{reference}/attachments/{attachment}/download', [EvidenceController::class, 'download'])
        ->where(['reference' => '[0-9A-Z]{26}', 'attachment' => '[0-9A-Z]{26}'])->middleware('signed:relative')->name('casework.evidence.download');
    Route::get('/ticket-assignment/{department}', [TicketController::class, 'options'])->whereNumber('department');
    Route::put('/ticket-assignment/{department}', [TicketController::class, 'saveRule'])->whereNumber('department');
    Route::get('/feedback-analysis', [ReviewController::class, 'index']);
    Route::get('/feedback-analysis/{reference}', [ReviewController::class, 'show'])->where('reference', '[0-9A-Z]{26}');
    Route::put('/feedback-analysis/{reference}/review', [ReviewController::class, 'review'])->where('reference', '[0-9A-Z]{26}');
    Route::post('/feedback-analysis/{reference}/retry', [ReviewController::class, 'retry'])->where('reference', '[0-9A-Z]{26}');
    Route::get('/feedback', [InboxController::class, 'index']);
    Route::post('/feedback/staff', [IntakeController::class, 'staff'])->middleware('throttle:40,1');
    Route::put('/feedback/bulk', [InboxController::class, 'bulk']);
    Route::post('/feedback/{reference}/translation', FeedbackTranslationController::class)
        ->whereUlid('reference')->middleware('throttle:10,1');
    Route::get('/feedback/{reference}/attachment/link', [FeedbackAttachmentController::class, 'link'])
        ->whereUlid('reference')->middleware('throttle:20,1');
    Route::get('/feedback/{reference}/attachment/download', [FeedbackAttachmentController::class, 'download'])
        ->whereUlid('reference')->middleware(['signed:relative', 'throttle:20,1'])->name('feedback.attachment.download');
    Route::get('/feedback/{reference}', [InboxController::class, 'show'])->where('reference', '[0-9A-Z]{26}');
    Route::put('/feedback/{reference}/triage', [InboxController::class, 'triage'])->where('reference', '[0-9A-Z]{26}');
    Route::post('/feedback/{reference}/notes', [InboxController::class, 'note'])->where('reference', '[0-9A-Z]{26}');
    Route::get('/feedback-channels', [ChannelController::class, 'index']);
    Route::post('/feedback-channels', [ChannelController::class, 'create']);
    Route::put('/feedback-channels/{id}', [ChannelController::class, 'update'])->whereNumber('id');

    Route::put('/staff/password', ChangeStaffPassword::class)->middleware('throttle:6,1');
    Route::put('/staff/preferences', [StaffController::class, 'preferences']);
    Route::middleware('can:manage-organisation')->group(function (): void {
        Route::get('/staff', [StaffController::class, 'index']);
        Route::post('/staff/directory', [StaffController::class, 'directory']);
        Route::post('/staff', [StaffController::class, 'create'])->middleware('throttle:20,1');
        Route::post('/staff/bulk', [StaffController::class, 'bulkCreate'])->middleware('throttle:5,1');
        Route::delete('/staff/roles/{role}', [StaffController::class, 'deleteRole'])->where('role', '[a-z][a-z0-9_]{0,47}');
        Route::post('/staff/roles', [StaffController::class, 'saveRole']);
        Route::put('/staff/roles/{role}', [StaffController::class, 'saveRole'])->where('role', '[a-z][a-z0-9_]{0,47}');
        Route::post('/staff/invitations', [StaffController::class, 'invite'])->middleware('throttle:20,1');
        Route::put('/staff/{user}', [StaffController::class, 'update'])->whereNumber('user');
        Route::put('/staff/{user}/password', [StaffController::class, 'resetPassword'])->whereNumber('user')->middleware('throttle:6,1');
        Route::put('/staff/{user}/status', [StaffController::class, 'status'])->whereNumber('user');
        Route::post('/staff/{user}/grants', [StaffController::class, 'grant'])->whereNumber('user');
        Route::post('/staff/grants/{grant}/delegations', [StaffController::class, 'delegate'])->whereNumber('grant');
        Route::delete('/staff/grants/{grant}', [StaffController::class, 'revoke'])->whereNumber('grant');
    });

    Route::delete('/staff/other-sessions', function (Request $request) {
        abort_unless(app(StaffAccess::class)->verified($request->user()), 403);
        DB::table('sessions')
            ->where('user_id', $request->user()->id)
            ->where('id', '<>', $request->session()->getId())
            ->delete();

        return response()->noContent();
    });
});
