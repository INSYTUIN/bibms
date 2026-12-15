<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ActivityParticipationController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AnnouncementImageController;
use App\Http\Controllers\BarangayProjectController;
use App\Http\Controllers\BarangayProjectProofImageController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\ConversationRequestController;
use App\Http\Controllers\DataImportController;
use App\Http\Controllers\EmergencyIncidentController;
use App\Http\Controllers\EmergencyIncidentUpdateController;
use App\Http\Controllers\EvacuationCenterController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\FinanceTransactionController;
use App\Http\Controllers\FinanceTransactionVoidController;
use App\Http\Controllers\HealthAppointmentController;
use App\Http\Controllers\HealthFollowUpController;
use App\Http\Controllers\HealthRecordController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HouseholdController;
use App\Http\Controllers\HouseholdOptionController;
use App\Http\Controllers\MessageBroadcastController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NewsThumbnailController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PortalAppointmentController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PortalEmergencyController;
use App\Http\Controllers\PortalEvacuationController;
use App\Http\Controllers\PortalNewsController;
use App\Http\Controllers\PortalProjectController;
use App\Http\Controllers\PurokController;
use App\Http\Controllers\RecordDeletionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ResidentAccessRequestController;
use App\Http\Controllers\ResidentAccountController;
use App\Http\Controllers\ResidentController;
use App\Http\Controllers\ResidentRegistrationController;
use App\Http\Controllers\StaffAccountAccessController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/home');

Route::prefix('notifications')->name('notifications.')->middleware(['auth', 'auth.session', 'can:access-notifications', 'cache.headers:private;no_store'])->group(function (): void {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::get('/feed', [NotificationController::class, 'feed'])->middleware('throttle:60,1,notification-feed')->name('feed');
    Route::post('/read-all', [NotificationController::class, 'readAll'])->middleware('throttle:20,1,notification-read-all')->name('read-all');
    Route::post('/{notification}/open', [NotificationController::class, 'open'])->whereUuid('notification')->name('open');
    Route::post('/{notification}/read', [NotificationController::class, 'update'])->whereUuid('notification')->name('read');
});

Route::prefix('messages')->name('messages.')->middleware(['auth', 'auth.session', 'can:access-messages', 'cache.headers:private;no_store'])->group(function (): void {
    Route::get('/', [ConversationController::class, 'index'])->name('index');
    Route::get('/create', [ConversationController::class, 'create'])->name('create');
    Route::post('/', [ConversationController::class, 'store'])->middleware('throttle:12,1,message-start')->name('store');
    Route::get('/unread', [MessageController::class, 'unread'])->middleware('throttle:60,1,message-unread')->name('unread');
    Route::get('/requests', [ConversationRequestController::class, 'index'])->name('requests.index');
    Route::get('/requests/{conversation}', [ConversationRequestController::class, 'show'])->whereUuid('conversation')->name('requests.show');
    Route::put('/requests/{conversation}', [ConversationRequestController::class, 'update'])->whereUuid('conversation')->middleware('throttle:20,1,message-review')->name('requests.update');
    Route::get('/broadcasts/create', [MessageBroadcastController::class, 'create'])->middleware('can:manage-users')->name('broadcasts.create');
    Route::post('/broadcasts', [MessageBroadcastController::class, 'store'])->middleware(['can:manage-users', 'throttle:3,1,message-broadcast'])->name('broadcasts.store');
    Route::get('/broadcasts/{broadcast}', [MessageBroadcastController::class, 'show'])->whereUuid('broadcast')->name('broadcasts.show');
    Route::post('/broadcasts/{broadcast}/reply', [MessageBroadcastController::class, 'reply'])->whereUuid('broadcast')->middleware('throttle:30,1,message-send')->name('broadcasts.reply');
    Route::get('/{conversation}', [ConversationController::class, 'show'])->whereUuid('conversation')->name('show');
    Route::get('/{conversation}/feed', [MessageController::class, 'index'])->whereUuid('conversation')->middleware('throttle:60,1,message-feed')->name('feed');
    Route::post('/{conversation}/send', [MessageController::class, 'store'])->whereUuid('conversation')->middleware('throttle:30,1,message-send')->name('send');
    Route::post('/{conversation}/read', [MessageController::class, 'update'])->whereUuid('conversation')->middleware('throttle:60,1,message-read')->name('read');
});

Route::prefix('record-deletions')->name('deletions.')->middleware(['auth', 'can:delete-records', 'cache.headers:private;no_store'])->group(function (): void {
    Route::post('/{type}/review', [RecordDeletionController::class, 'review'])->middleware('throttle:20,1,deletion-review')->name('review');
    Route::get('/{type}/review', [RecordDeletionController::class, 'show'])->name('show');
    Route::delete('/{type}', [RecordDeletionController::class, 'destroy'])->middleware('throttle:6,1,record-delete')->name('destroy');
});

Route::prefix('imports')->name('imports.')->middleware(['auth', 'can:access-imports', 'cache.headers:private;no_store'])->group(function (): void {
    Route::get('/', [DataImportController::class, 'index'])->name('index');
    Route::get('/templates/{type}/{format}', [DataImportController::class, 'template'])->name('template');
    Route::post('/', [DataImportController::class, 'store'])->middleware('throttle:6,1,data-imports')->name('store');
    Route::get('/{import}', [DataImportController::class, 'show'])->name('show');
    Route::post('/{import}/confirm', [DataImportController::class, 'confirm'])->middleware('throttle:20,1,data-import-confirm')->name('confirm');
    Route::delete('/{import}', [DataImportController::class, 'destroy'])->name('destroy');
});

Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->middleware(['auth', 'can:delete-records', 'throttle:6,1,record-delete'])->name('announcements.destroy');
Route::resource('announcements', AnnouncementController::class)->except('destroy')->middleware(['auth', 'can:view-announcements', 'cache.headers:private;no_store']);
Route::get('/announcements/{announcement}/images/{image}', [AnnouncementImageController::class, 'show'])
    ->middleware(['auth', 'can:view-announcements'])->name('announcements.images.show');

Route::resource('activities', ActivityController::class)->only(['create', 'store'])
    ->middleware(['auth', 'can:manage-activities']);
Route::delete('/activities/{activity}', [ActivityController::class, 'destroy'])
    ->middleware(['auth', 'can:delete-records', 'throttle:6,1,record-delete'])->name('activities.destroy');
Route::patch('/activities/{activity}/headcount', [ActivityController::class, 'updateHeadcount'])
    ->middleware(['auth', 'can:manage-activities'])->name('activities.headcount.update');
Route::resource('activities', ActivityController::class)->only(['index', 'show'])
    ->middleware(['auth', 'can:view-activities', 'cache.headers:private;no_store']);

Route::get('/staff-account-access/{action}/{user?}', [StaffAccountAccessController::class, 'show'])
    ->where('action', 'create|edit')->whereNumber('user')
    ->middleware(['auth', 'can:manage-users', 'cache.headers:private;no_store'])->name('users.confirm');
Route::post('/staff-account-access/{action}/{user?}', [StaffAccountAccessController::class, 'store'])
    ->where('action', 'create|edit')->whereNumber('user')
    ->middleware(['auth', 'can:manage-users', 'cache.headers:private;no_store', 'throttle:6,1,staff-account-confirm'])->name('users.confirm.store');

Route::resource('users', UserController::class)
    ->only(['index', 'create', 'edit'])
    ->middleware(['auth', 'can:manage-users', 'cache.headers:private;no_store']);
Route::resource('users', UserController::class)
    ->only(['store', 'update'])
    ->middleware(['auth', 'can:manage-users', 'throttle:6,1,staff-account-writes']);

Route::resource('residents', ResidentController::class)
    ->only(['create', 'store', 'edit', 'update'])
    ->middleware(['auth', 'can:manage-residents']);

Route::resource('residents', ResidentController::class)
    ->only(['index', 'show'])
    ->middleware(['auth', 'can:view-residents']);

Auth::routes(['register' => false]);

Route::get('/home', [HomeController::class, 'index'])->name('home');

Route::resource('emergency', EmergencyIncidentController::class)
    ->parameters(['emergency' => 'incident'])
    ->only(['index', 'create', 'store', 'show', 'edit', 'update'])
    ->middleware(['auth', 'can:access-emergency']);

Route::post('/emergency/{incident}/updates', [EmergencyIncidentUpdateController::class, 'store'])
    ->middleware(['auth', 'can:access-emergency'])
    ->name('emergency.updates.store');

Route::resource('health', HealthRecordController::class)
    ->parameters(['health' => 'record'])
    ->only(['index', 'create', 'store', 'show', 'edit', 'update'])
    ->middleware(['auth', 'can:access-health']);

Route::put('/health/{record}/follow-up', [HealthFollowUpController::class, 'update'])
    ->middleware(['auth', 'can:access-health'])
    ->name('health.follow-up.update');

Route::prefix('finance')->name('finance.')->middleware(['auth', 'can:access-finance'])->group(function (): void {
    Route::get('/', [FinanceController::class, 'index'])->name('index');
    Route::resource('budgets', BudgetController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::resource('transactions', FinanceTransactionController::class)->only(['index', 'create', 'store', 'show']);
    Route::post('transactions/{transaction}/void', [FinanceTransactionVoidController::class, 'store'])->name('transactions.void');
});
Route::resource('puroks', PurokController::class)
    ->only(['create', 'store', 'edit', 'update'])
    ->middleware(['auth', 'can:manage-households', 'cache.headers:private;no_store']);
Route::resource('puroks', PurokController::class)
    ->only(['index', 'show'])
    ->middleware(['auth', 'can:view-households', 'cache.headers:private;no_store']);

Route::get('/households', [HouseholdController::class, 'index'])
    ->middleware(['auth', 'can:view-households', 'cache.headers:private;no_store'])
    ->name('households.index');

Route::get('/households/options', [HouseholdOptionController::class, 'index'])
    ->middleware(['auth', 'can:manage-residents', 'cache.headers:private;no_store', 'throttle:90,1,household-options'])
    ->name('households.options');

Route::get('/households/{household}', [HouseholdController::class, 'show'])
    ->whereNumber('household')->middleware(['auth', 'can:view-households', 'cache.headers:private;no_store'])->name('households.show');

Route::get('/households/{household}/edit', [HouseholdController::class, 'edit'])
    ->middleware(['auth', 'can:manage-households', 'cache.headers:private;no_store'])->name('households.edit');
Route::put('/households/{household}/househead', [HouseholdController::class, 'updateHousehead'])
    ->middleware(['auth', 'can:manage-households'])->name('households.househead.update');
Route::put('/households/{household}', [HouseholdController::class, 'update'])
    ->middleware(['auth', 'can:manage-households'])->name('households.update');

Route::get('/households/create', [HouseholdController::class, 'create'])
    ->middleware(['auth', 'can:manage-households'])
    ->name('households.create');

Route::post('/households', [HouseholdController::class, 'store'])
    ->middleware(['auth', 'can:manage-households'])
    ->name('households.store');

Route::prefix('reports')->name('reports.')->middleware(['auth', 'can:view-reports'])->group(function (): void {
    Route::get('/', [ReportController::class, 'index'])->name('index');
    Route::get('/{report}/print', [ReportController::class, 'print'])->name('print');
    Route::get('/{report}/export', [ReportController::class, 'export'])->name('export');
    Route::get('/{report}', [ReportController::class, 'show'])->name('show');
});

Route::middleware(['guest', 'cache.headers:private;no_store'])->group(function (): void {
    Route::get('/resident-register', [ResidentRegistrationController::class, 'create'])->name('resident-register');
    Route::post('/resident-register/check', [ResidentRegistrationController::class, 'preview'])
        ->middleware('throttle:10,1,resident-registration-check')->name('resident-register.check');
    Route::post('/resident-register/scan', [ResidentRegistrationController::class, 'preview'])
        ->middleware('throttle:10,1,resident-registration-check')->name('resident-register.scan');
    Route::get('/resident-register/confirm', [ResidentRegistrationController::class, 'confirm'])->name('resident-register.confirm');
    Route::post('/resident-register', [ResidentRegistrationController::class, 'store'])
        ->middleware('throttle:8,1,resident-registration-create')->name('resident-register.store');
});
Route::get('/my-resident-access', [ResidentRegistrationController::class, 'show'])->middleware(['auth', 'cache.headers:private;no_store'])->name('resident-access.status');

Route::middleware(['auth', 'can:manage-users'])->group(function (): void {
    Route::get('/resident-access', [ResidentAccessRequestController::class, 'index'])->name('resident-access.index');
    Route::get('/resident-access/{accessRequest}', [ResidentAccessRequestController::class, 'show'])->name('resident-access.show');
    Route::put('/resident-access/{accessRequest}', [ResidentAccessRequestController::class, 'update'])->name('resident-access.update');
    Route::get('/residents/{resident}/account', [ResidentAccountController::class, 'edit'])
        ->middleware('cache.headers:private;no_store')->name('residents.account.edit');
    Route::post('/residents/{resident}/account/registration-id', [ResidentAccountController::class, 'issueRegistrationId'])
        ->middleware('throttle:30,1,resident-registration-issue')->name('residents.account.issue-registration');
    Route::post('/residents/{resident}/account', [ResidentAccountController::class, 'store'])->name('residents.account.store');
    Route::put('/residents/{resident}/account', [ResidentAccountController::class, 'update'])->name('residents.account.update');
});

Route::resource('appointments', HealthAppointmentController::class)->only(['index', 'show', 'update'])
    ->middleware(['auth', 'can:access-health']);
Route::resource('projects', BarangayProjectController::class)->only(['index', 'create', 'store', 'edit', 'update'])
    ->middleware(['auth', 'can:access-finance']);
Route::get('/projects/{project}/proof-image', [BarangayProjectProofImageController::class, 'show'])
    ->middleware(['auth', 'auth.session', 'can:access-finance', 'cache.headers:private;no_store'])
    ->name('projects.proof-image');

Route::middleware(['auth', 'auth.session', 'can:access-emergency', 'cache.headers:private;no_store'])->group(function (): void {
    Route::resource('evacuations', EvacuationCenterController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::post('/evacuations/{evacuation}/attendance', [EvacuationCenterController::class, 'record'])
        ->middleware('throttle:40,1,evacuation-staff-attendance')->name('evacuations.record');
    Route::post('/evacuations/{evacuation}/codes', [EvacuationCenterController::class, 'rotate'])
        ->middleware('throttle:10,1,evacuation-codes')->name('evacuations.rotate');
});

Route::prefix('portal')->name('portal.')->middleware(['auth', 'auth.session', 'can:access-portal', 'cache.headers:private;no_store'])->group(function (): void {
    Route::post('/activities/{activity}/join', [ActivityParticipationController::class, 'store'])->name('activities.join');
    Route::get('/', [PortalController::class, 'index'])->name('index');
    Route::view('/maps', 'portal.maps')->name('maps');
    Route::get('/evacuations', [PortalEvacuationController::class, 'index'])->name('evacuations.index');
    Route::get('/evacuations/review', [PortalEvacuationController::class, 'review'])
        ->middleware('throttle:30,1,evacuation-review')->name('evacuations.review');
    Route::post('/evacuations/attendance', [PortalEvacuationController::class, 'record'])
        ->middleware('throttle:12,1,evacuation-resident-attendance')->name('evacuations.record');
    Route::get('/news', [PortalNewsController::class, 'index'])->name('news');
    Route::get('/news/thumbnail', [NewsThumbnailController::class, 'index'])->middleware('throttle:60,1,news-thumbnails')->name('news.thumbnail');
    Route::get('/account', [PortalController::class, 'edit'])->name('account');
    Route::put('/password', [PortalController::class, 'update'])->middleware('throttle:6,1,portal-password')->name('password.update');

    Route::resource('emergencies', PortalEmergencyController::class)->parameters(['emergencies' => 'incident'])->only(['index', 'create', 'show']);
    Route::post('/emergencies', [PortalEmergencyController::class, 'store'])->middleware('throttle:6,1,portal-emergencies')->name('emergencies.store');
    Route::resource('appointments', PortalAppointmentController::class)->only(['index', 'create', 'show', 'update']);
    Route::post('/appointments', [PortalAppointmentController::class, 'store'])->middleware('throttle:6,1,portal-appointments')->name('appointments.store');
    Route::resource('projects', PortalProjectController::class)->only(['index', 'show']);
    Route::get('/projects/{project}/proof-image', [BarangayProjectProofImageController::class, 'show'])
        ->name('projects.proof-image');
});
