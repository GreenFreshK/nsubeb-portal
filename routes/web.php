<?php

use App\Http\Account;
use App\Http\Directory;
use Illuminate\Support\Facades\Route;

require __DIR__.'/website.php';
require __DIR__.'/operations.php';
require __DIR__.'/support.php';
Route::middleware('guest')->group(function () {
    Route::view('/kemis', 'login', ['team' => true]);
    Route::view('/login', 'login')->name('login');
    Route::post('/login', [Account::class, 'login'])->middleware('throttle:20,1');
    Route::view('/forgot', 'login');
    Route::post('/forgot', [Account::class, 'forgot'])->middleware('throttle:4,1');
    Route::get('/reset/{token}', fn (string $token) => view('login', compact('token')))->name('password.reset');
    Route::post('/reset', [Account::class, 'reset'])->middleware('throttle:5,1');
});
Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::post('/logout', [Account::class, 'logout']);
    Route::get('/dashboard', [Directory::class, 'index'])->name('dashboard');
    Route::get('/units/{id}', [Directory::class, 'show'])->whereNumber('id');
    Route::post('/units/{id}', App\Http\OrganisationChange::class)->whereNumber('id');
    Route::post('/units', [Directory::class, 'store']);
    Route::get('/access', [Directory::class, 'access']);
    Route::post('/access/{type}', [Directory::class, 'change'])->whereIn('type', ['assignment', 'permission', 'role']);
});

Route::middleware(['auth', 'auth.session', 'throttle:30,1,access'])->group(function () {
    Route::post('/units/{unit}/images', [App\Http\PrivateImage::class, 'store'])->whereNumber('unit');
    Route::get('/images/{id}', [App\Http\PrivateImage::class, 'read'])->whereUuid('id');
});

if (app()->environment('local', 'testing')) {
    Route::get('/design-review/{concept}', function (string $concept) {
        abort_unless(app()->environment('local', 'testing'), 404);

        return response()->view('review.home', compact('concept'))
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
    })->whereIn('concept', ['a', 'b', 'c']);
}

Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    foreach (['get' => 'index', 'post' => 'save'] as $method => $action) {
        Route::$method('/registry/{kind}/{id?}', [App\Http\EducationAdmin::class, $action])->whereIn('kind', ['configuration', 'school', 'staff', 'learner'])->whereNumber('id');
    }
    Route::match(['get','post'],'/imports/{id}',[App\ImportQueue::class,'status'])->whereUuid('id');
    Route::get('/library',[App\Library::class,'index']);
    Route::post('/library',[App\Library::class,'save']);
    Route::match(['get','post'],'/scope',[App\Scope::class,'handle']);
    Route::post('/movements/{id}', [App\Http\EducationAdmin::class, 'move'])->whereNumber('id');
    Route::get('/registry-files/{id}', [App\Http\EducationAdmin::class, 'file'])->whereUuid('id');
    Route::match(['get', 'post'], '/sheets/{kind}/{batch?}', [App\Http\Sheets::class, 'handle'])->whereIn('kind', ['school', 'staff', 'learner', 'guardian', 'placement', 'school-update', 'staff-update', 'learner-update'])->whereUuid('batch');
});

// Phase 3B directories. Each page and its PDF, Excel and CSV exports come from one ReportResult.
Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    Route::get('/transfers', [App\Transfers::class, 'index']);
    Route::post('/transfers', [App\Transfers::class, 'save']);
    Route::get('/learners/{id}/record', [App\Transfers::class, 'record'])->whereNumber('id');
    Route::get('/my-record', [App\Transfers::class, 'mine']);
    Route::get('/promotions', [App\Promotion::class, 'index']);
    Route::post('/promotions', [App\Promotion::class, 'save']);
    Route::get('/graduates', [App\Certificates::class, 'index']);
    Route::post('/graduates', [App\Certificates::class, 'save']);
    Route::get('/certificates/pdf', [App\Certificates::class, 'pdf'])->middleware('throttle:20,1,poster');
    Route::get('/certificates/{id}', [App\Certificates::class, 'show'])->whereNumber('id');
    Route::get('/certificates/{id}/image', [App\Certificates::class, 'image'])->whereNumber('id');
    Route::get('/certificate-design', [App\Certificates::class, 'design']);
    Route::post('/certificate-design', [App\Certificates::class, 'saveDesign']);
    Route::get('/certificate-design/{code}/preview', [App\Certificates::class, 'preview'])->where('code', '[a-z-]{1,60}');
    Route::get('/promotion-reasons', [App\PromotionReasons::class, 'index']);
    Route::post('/promotion-reasons', [App\PromotionReasons::class, 'save']);
    Route::get('/staff-lists', [App\StaffLists::class, 'index']);
    Route::post('/staff-lists', [App\StaffLists::class, 'save']);
    Route::get('/staff/logins', [App\StaffLogin::class, 'index']);
    Route::post('/staff/logins', [App\StaffLogin::class, 'save']);
    Route::get('/staff/logins/cards', [App\StaffLogin::class, 'cards']);
    Route::get('/staff/transfers', [App\StaffTransfers::class, 'index']);
    Route::post('/staff/transfers', [App\StaffTransfers::class, 'save']);
    Route::get('/staff/bulk', [App\BulkStaff::class, 'index']);
    Route::post('/staff/bulk', [App\BulkStaff::class, 'save']);
    Route::get('/staff/bulk/template', [App\BulkStaff::class, 'excel']);
    Route::get('/staff/bulk/sheet', [App\BulkStaff::class, 'paper']);
    Route::post('/staff/bulk/scan', [App\BulkStaff::class, 'scan'])->middleware('throttle:30,1,scan');
    Route::get('/office-staff', fn (Illuminate\Http\Request $r) => (new App\Reports\OfficeStaffReport)->page($r));
    Route::get('/office-staff/departments', fn (Illuminate\Http\Request $r) => (new App\Reports\OfficeStaffReport(true))->page($r));
    Route::post('/office-staff/move', [App\OfficeStaff::class, 'move']);
    Route::get('/office-staff/bulk', [App\OfficeStaff::class, 'index']);
    Route::post('/office-staff/bulk', [App\OfficeStaff::class, 'save']);
    Route::get('/office-staff/bulk/template', [App\OfficeStaff::class, 'excel']);
    Route::get('/office-staff/bulk/sheet', [App\OfficeStaff::class, 'paper']);
    Route::post('/office-staff/bulk/scan', [App\OfficeStaff::class, 'scan'])->middleware('throttle:30,1,scan');
    Route::get('/staff/{id}', [App\StaffRecord::class, 'show'])->whereNumber('id');
    Route::post('/staff/{id}', [App\StaffRecord::class, 'saveOffice'])->whereNumber('id');
    Route::get('/staff/{id}/photo', [App\StaffRecord::class, 'photo'])->whereNumber('id');
    Route::get('/my-profile', [App\StaffRecord::class, 'own']);
    Route::post('/my-profile', [App\StaffRecord::class, 'saveOwn']);
    Route::post('/staff-service', [App\StaffRecord::class, 'service']);
    Route::get('/enrolment', [App\Enrolment::class, 'index']);
    Route::get('/enrolment/staffing', [App\Enrolment::class, 'staffing']);
    Route::get('/enrolment/staffing/poster', [App\Enrolment::class, 'staffingPoster'])->middleware('throttle:20,1,poster');
    Route::get('/enrolment/trends', [App\Enrolment::class, 'trends']);
    Route::get('/enrolment/trends/poster', [App\Enrolment::class, 'trendPoster'])->middleware('throttle:20,1,poster');
    Route::get('/enrolment/charts', [App\Enrolment::class, 'charts']);
    Route::get('/enrolment/poster', [App\Enrolment::class, 'poster'])->middleware('throttle:20,1,poster');
    Route::get('/wards', [App\Zones::class, 'index']);
    Route::post('/wards', [App\Zones::class, 'save']);
    Route::redirect('/zones', '/wards');
    Route::get('/enrolment/details', [App\Enrolment::class, 'details']);
    Route::post('/enrolment/details', [App\Enrolment::class, 'save']);
    Route::get('/learners/logins', [App\LearnerLogin::class, 'index']);
    Route::post('/learners/logins', [App\LearnerLogin::class, 'save']);
    Route::get('/learners/logins/cards', [App\LearnerLogin::class, 'cards']);
    Route::get('/learners/bulk', [App\BulkAdmission::class, 'index']);
    Route::post('/learners/bulk', [App\BulkAdmission::class, 'save']);
    Route::get('/learners/bulk/template', [App\BulkAdmission::class, 'excel']);
    Route::get('/learners/bulk/sheet', [App\BulkAdmission::class, 'paper']);
    Route::post('/learners/bulk/scan', [App\BulkAdmission::class, 'scan'])->middleware('throttle:30,1,scan');
    Route::get('/schools', [App\Http\Directories::class, 'schools']);
    Route::get('/lgeas', [App\Http\Directories::class, 'lgeas']);
    Route::get('/{kind}', [App\Http\Directories::class, 'people'])->where('kind', 'learners|staff')->name('people-directory');
});

// Phase 4A HQ academic standards. Each page checks its right at an HQ unit (App\Standards::PAGES).
Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    Route::get('/standards/{page}', [App\Standards::class, 'show'])->where('page', '[a-z-]+');
    Route::post('/standards/{page}', [App\Standards::class, 'save'])->where('page', '[a-z-]+');
});

// Class subjects (owner request, 18 December 2026). Schools assign; HQ and LGEA see read-only (App\ClassSubjects).
Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    Route::post('/schools/{unit}/code', [App\LearnerNumber::class, 'save'])->whereNumber('unit');
    Route::get('/class-arms', [App\ClassArms::class, 'index']);
    Route::post('/class-arms', [App\ClassArms::class, 'save']);
    Route::get('/class-subjects', [App\ClassSubjects::class, 'index']);
    Route::get('/class-subjects/bulk', [App\ClassSubjects::class, 'bulk']);
    Route::get('/class-subjects/level/{level}', [App\ClassSubjects::class, 'level'])->whereNumber('level');
    Route::get('/class-subjects/{class}', [App\ClassSubjects::class, 'show'])->whereNumber('class');
    Route::get('/class-subjects/{class}/assign', [App\ClassSubjects::class, 'assign'])->whereNumber('class');
    Route::post('/class-subjects', [App\ClassSubjects::class, 'save']);
});

// Term and session comparison (owner request, 18 December 2026). Figures from App\Intelligence::measure.
Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->get('/compare', [App\Http\Comparison::class, 'show']);

// Messages and emails to staff (owner request, 20 December 2026). Pictures and the logo are open, for mail programs.
Route::get('/mail-media/{name}', [App\StaffMail::class, 'media'])->where('name', '[0-9a-f-]{36}|logo-[0-9a-f-]{36}\.png');
Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    Route::get('/mail', [App\StaffMail::class, 'index']);
    Route::get('/mail/write/{id?}', [App\StaffMail::class, 'write'])->whereNumber('id');
    Route::post('/mail/write', [App\StaffMail::class, 'save']);
    Route::post('/mail/preview', [App\StaffMail::class, 'preview']);
    Route::post('/mail/image', [App\StaffMail::class, 'image'])->middleware('throttle:60,1,mail-image');
    Route::get('/mail/people', [App\StaffMail::class, 'people']);
    Route::match(['get', 'post'], '/mail/settings', [App\StaffMail::class, 'settings']);
    Route::get('/mail/settings/{code}', [App\StaffMail::class, 'sample'])->where('code', '[a-z]+');
    Route::get('/mail/{id}', [App\StaffMail::class, 'show'])->whereNumber('id');
    Route::get('/mail/{id}/view', [App\StaffMail::class, 'view'])->whereNumber('id');
    Route::post('/mail/{id}', [App\StaffMail::class, 'act'])->whereNumber('id');
    Route::get('/messages', [App\StaffMail::class, 'inbox']);
    Route::get('/messages/{id}', [App\StaffMail::class, 'read'])->whereNumber('id');
    Route::get('/messages/{id}/view', [App\StaffMail::class, 'open'])->whereNumber('id');
});
