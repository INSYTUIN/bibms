<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AnnouncementImageController;
use App\Http\Controllers\BarangayProjectController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\EmergencyIncidentController;
use App\Http\Controllers\EmergencyIncidentUpdateController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\FinanceTransactionController;
use App\Http\Controllers\FinanceTransactionVoidController;
use App\Http\Controllers\HealthAppointmentController;
use App\Http\Controllers\HealthFollowUpController;
use App\Http\Controllers\HealthRecordController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HouseholdController;
use App\Http\Controllers\NewsThumbnailController;
use App\Http\Controllers\PortalAppointmentController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PortalEmergencyController;
use App\Http\Controllers\PortalNewsController;
use App\Http\Controllers\PortalProjectController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ResidentAccessRequestController;
use App\Http\Controllers\ResidentAccountController;
use App\Http\Controllers\ResidentController;
use App\Http\Controllers\ResidentRegistrationController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/home');

Route::resource('announcements', AnnouncementController::class)->middleware(['auth', 'can:view-announcements', 'cache.headers:private;no_store']);
Route::get('/announcements/{announcement}/images/{image}', [AnnouncementImageController::class, 'show'])
    ->middleware(['auth', 'can:view-announcements'])->name('announcements.images.show');

Route::resource('activities', ActivityController::class)->only(['create', 'store', 'destroy'])
    ->middleware(['auth', 'can:manage-activities']);
Route::resource('activities', ActivityController::class)->only(['index'])
    ->middleware(['auth', 'can:view-activities']);

Route::resource('users', UserController::class)
    ->only(['index', 'create', 'store', 'edit', 'update'])
    ->middleware(['auth', 'can:manage-users']);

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
Route::get('/households', [HouseholdController::class, 'index'])
    ->middleware(['auth', 'can:view-households'])
    ->name('households.index');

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

Route::get('/resident-register', [ResidentRegistrationController::class, 'create'])->middleware('guest')->name('resident-register');
Route::post('/resident-register', [ResidentRegistrationController::class, 'store'])->middleware(['guest', 'throttle:5,60'])->name('resident-register.store');
Route::get('/my-resident-access', [ResidentRegistrationController::class, 'show'])->middleware(['auth', 'cache.headers:private;no_store'])->name('resident-access.status');

Route::middleware(['auth', 'can:manage-users'])->group(function (): void {
    Route::get('/resident-access', [ResidentAccessRequestController::class, 'index'])->name('resident-access.index');
    Route::get('/resident-access/{accessRequest}', [ResidentAccessRequestController::class, 'show'])->name('resident-access.show');
    Route::put('/resident-access/{accessRequest}', [ResidentAccessRequestController::class, 'update'])->name('resident-access.update');
    Route::get('/residents/{resident}/account', [ResidentAccountController::class, 'edit'])->name('residents.account.edit');
    Route::post('/residents/{resident}/account', [ResidentAccountController::class, 'store'])->name('residents.account.store');
    Route::put('/residents/{resident}/account', [ResidentAccountController::class, 'update'])->name('residents.account.update');
});

Route::resource('appointments', HealthAppointmentController::class)->only(['index', 'show', 'update'])
    ->middleware(['auth', 'can:access-health']);
Route::resource('projects', BarangayProjectController::class)->only(['index', 'create', 'store', 'edit', 'update'])
    ->middleware(['auth', 'can:access-finance']);

Route::prefix('portal')->name('portal.')->middleware(['auth', 'auth.session', 'can:access-portal', 'cache.headers:private;no_store'])->group(function (): void {
    Route::get('/', [PortalController::class, 'index'])->name('index');
    Route::get('/news', [PortalNewsController::class, 'index'])->name('news');
    Route::get('/news/thumbnail', [NewsThumbnailController::class, 'index'])->middleware('throttle:60,1,news-thumbnails')->name('news.thumbnail');
    Route::get('/account', [PortalController::class, 'edit'])->name('account');
    Route::put('/password', [PortalController::class, 'update'])->middleware('throttle:6,1,portal-password')->name('password.update');

    Route::resource('emergencies', PortalEmergencyController::class)->parameters(['emergencies' => 'incident'])->only(['index', 'create', 'show']);
    Route::post('/emergencies', [PortalEmergencyController::class, 'store'])->middleware('throttle:6,1,portal-emergencies')->name('emergencies.store');
    Route::resource('appointments', PortalAppointmentController::class)->only(['index', 'create', 'show', 'update']);
    Route::post('/appointments', [PortalAppointmentController::class, 'store'])->middleware('throttle:6,1,portal-appointments')->name('appointments.store');
    Route::resource('projects', PortalProjectController::class)->only(['index', 'show']);
});
