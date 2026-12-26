<?php

use Illuminate\Support\Facades\Route;

// Phase 6-14 operational modules. Every route is authenticated except the public checks of cards and certificates.
Route::middleware('throttle:30,1,certificate')->group(function () {
    Route::get('/verify', [App\Certificates::class, 'check']);
    Route::get('/verify/certificate/{code}', [App\Certificates::class, 'verify'])->where('code', '[A-Za-z0-9-]{1,40}');
});
Route::get('/verify/{handle}', [App\Cards::class, 'verify'])->middleware('throttle:30,1')->where('handle', '[A-Za-z0-9]{1,64}');

Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    Route::view('/operations', 'operations.hub');
    Route::match(['get', 'post'], '/operations/settings', App\Http\OperationsSettings::class);
    Route::get('/cards', [App\Cards::class, 'index']);
    Route::post('/cards', [App\Cards::class, 'save']);
    Route::get('/cards/print', [App\Cards::class, 'print']);
    Route::get('/cards/mine', [App\Cards::class, 'mine']);
    Route::get('/cards/{id}/photo', [App\Cards::class, 'photo'])->whereNumber('id');
    Route::match(['get', 'post'], '/cards/designs', [App\Cards::class, 'designs']);
});

Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    Route::get('/attendance', [App\Attendance::class, 'index']);
    Route::post('/attendance', [App\Attendance::class, 'save']);
    Route::get('/attendance/reports', [App\Attendance::class, 'reports']);
});

Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    Route::get('/results', [App\Results::class, 'index']);
    Route::post('/results', [App\Results::class, 'save']);
    Route::get('/marks', [App\MarksPages::class, 'index']);
    Route::post('/marks/cells', [App\MarksPages::class, 'cells']);
    Route::match(['get', 'post'], '/marks/learner', [App\MarksPages::class, 'learner']);
    Route::get('/marks/remarks', [App\MarksPages::class, 'remarks']);
    Route::match(['get', 'post'], '/marks/options', [App\LearnerOptions::class, 'page']);
    Route::get('/marks/completion', [App\MarksPages::class, 'completion']);
    Route::get('/marks/excel', [App\MarksExcel::class, 'template']);
    Route::post('/marks/excel', [App\MarksExcel::class, 'upload']);
    Route::get('/marks/sheet', [App\MarksScan::class, 'print']);
    Route::post('/marks/scan', [App\MarksScan::class, 'upload']);
    Route::get('/marks/batch/{id}', [App\MarkBatches::class, 'show'])->whereNumber('id');
    Route::post('/marks/batch/{id}', [App\MarkBatches::class, 'save'])->whereNumber('id');
    Route::get('/marks/batch/{id}/image', [App\MarkBatches::class, 'image'])->whereNumber('id');
    Route::get('/results/card', [App\Results::class, 'card']);
    Route::get('/results/mine', [App\Results::class, 'mine']);
    Route::get('/results/session', [App\Results::class, 'session']);
    Route::match(['get', 'post'], '/results/schemes', [App\Results::class, 'schemes']);
    Route::get('/cbt', [App\Cbt::class, 'index']);
    Route::get('/cbt/tests/new', [App\Cbt::class, 'form']);
    Route::post('/cbt/tests', [App\Cbt::class, 'save']);
    Route::get('/cbt/tests/{id}', [App\Cbt::class, 'show'])->whereNumber('id');
    Route::post('/cbt/tests/{id}', [App\Cbt::class, 'act'])->whereNumber('id');
    Route::get('/cbt/tests/{id}/edit', [App\Cbt::class, 'form'])->whereNumber('id');
    Route::post('/cbt/tests/{id}/edit', [App\Cbt::class, 'save'])->whereNumber('id');
    Route::get('/cbt/tests/{id}/questions', [App\Cbt::class, 'picker'])->whereNumber('id');
    Route::post('/cbt/tests/{id}/questions', [App\Cbt::class, 'choose'])->whereNumber('id');
    Route::get('/cbt/tests/{id}/results', [App\Cbt::class, 'results'])->whereNumber('id');
    Route::post('/cbt/tests/{id}/extra', [App\Cbt::class, 'extraTime'])->whereNumber('id');
    Route::get('/cbt/tests/{id}/transfer/{class}', [App\Cbt::class, 'transferPage'])->whereNumber(['id', 'class']);
    Route::post('/cbt/tests/{id}/transfer/{class}', [App\Cbt::class, 'transfer'])->whereNumber(['id', 'class']);
});

// Marks and e-learning phase: question bank, central content, lessons for teachers, and reports.
Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    Route::get('/questions', [App\Questions::class, 'index']);
    Route::post('/questions', [App\Questions::class, 'save']);
    Route::get('/questions/new', [App\Questions::class, 'form']);
    Route::get('/questions/import', [App\QuestionImport::class, 'page']);
    Route::post('/questions/import', [App\QuestionImport::class, 'upload']);
    Route::get('/questions/import/{id}', [App\QuestionImport::class, 'show'])->whereNumber('id');
    Route::post('/questions/import/{id}', [App\QuestionImport::class, 'save'])->whereNumber('id');
    Route::get('/questions/sample.{kind}', [App\QuestionImport::class, 'sample'])->whereIn('kind', ['txt', 'docx']);
    Route::get('/questions/{id}', [App\Questions::class, 'show'])->whereNumber('id');
    Route::post('/questions/{id}/state', [App\Questions::class, 'state'])->whereNumber('id');
    Route::get('/questions/{id}/edit', [App\Questions::class, 'form'])->whereNumber('id');
    Route::post('/questions/{id}/edit', [App\Questions::class, 'save'])->whereNumber('id');
    Route::get('/content', [App\ContentPages::class, 'index']);
    Route::get('/content/plan', [App\ContentPages::class, 'plan']);
    Route::post('/content/submit', [App\ContentPages::class, 'submit']);
    Route::match(['get', 'post'], '/content/review', [App\ContentPages::class, 'review']);
    Route::match(['get', 'post'], '/content/developers', [App\ContentPages::class, 'developers']);
    Route::match(['get', 'post'], '/content/scheme', [App\ContentPages::class, 'scheme']);
    Route::get('/content/statistics', [App\Reports\QuestionStatistics::class, 'page']);
    Route::post('/content/picture', [App\LearningItems::class, 'picture']);
    Route::post('/content/video/{id}/upload', [App\LearningItems::class, 'upload'])->whereNumber('id');
    Route::post('/content/video/{id}/refresh', [App\LearningItems::class, 'refresh'])->whereNumber('id');
    Route::get('/content/{kind}/new', [App\LearningItems::class, 'form'])->whereIn('kind', ['lesson', 'video']);
    Route::post('/content/{kind}/new', [App\LearningItems::class, 'save'])->whereIn('kind', ['lesson', 'video']);
    Route::get('/content/{kind}/{id}/edit', [App\LearningItems::class, 'form'])->whereIn('kind', ['lesson', 'video'])->whereNumber('id');
    Route::post('/content/{kind}/{id}/edit', [App\LearningItems::class, 'save'])->whereIn('kind', ['lesson', 'video'])->whereNumber('id');
    Route::get('/content/{kind}/{id}', [App\ContentPages::class, 'show'])->whereIn('kind', ['question', 'test', 'lesson', 'video'])->whereNumber('id');
    Route::post('/content/{kind}/{id}', [App\ContentPages::class, 'move'])->whereIn('kind', ['question', 'test', 'lesson', 'video'])->whereNumber('id');
    Route::get('/teach', [App\LearningItems::class, 'teach']);
    Route::get('/teach/{class}/{item}', [App\LearningItems::class, 'topicPage'])->whereNumber(['class', 'item']);
    Route::post('/teach/{class}/{item}', [App\LearningItems::class, 'act'])->whereNumber(['class', 'item']);
    Route::get('/reports/learning/{kind?}', fn (Illuminate\Http\Request $r, string $kind = 'progress') => App\Reports\Screen::show(new App\Reports\LearningReport($kind), $r, ['tabs' => App\Reports\LearningReport::tabs()]))->whereIn('kind', array_keys(App\Reports\LearningReport::KINDS));
});

// Learners. Saving answers has its own, wider limit, so quick answering never stops the rest of the portal.
Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->prefix('learn')->group(function () {
    Route::get('/', [App\Learn::class, 'home']);
    Route::get('/practice', [App\Learn::class, 'practice']);
    Route::get('/lessons', [App\Learn::class, 'lessons']);
    Route::get('/course/{subject}/{term}', [App\Learn::class, 'course'])->whereNumber(['subject', 'term']);
    Route::get('/progress', [App\Learn::class, 'progress']);
    Route::get('/offline', [App\Learn::class, 'offline']);
    Route::post('/offline/{id}', [App\Attempts::class, 'offline'])->whereNumber('id');
    Route::get('/{kind}/{root}', [App\Learn::class, 'show'])->whereIn('kind', ['lesson', 'video'])->whereNumber('root');
    Route::post('/{kind}/{root}', [App\Learn::class, 'mark'])->whereIn('kind', ['lesson', 'video'])->whereNumber('root');
    Route::get('/attempt/{id}', [App\Attempts::class, 'page'])->whereNumber('id');
    Route::get('/attempt/{id}/result', [App\Attempts::class, 'result'])->whereNumber('id');
    Route::post('/attempt/{id}/submit', [App\Attempts::class, 'submit'])->whereNumber('id');
    Route::post('/test/{id}/start', [App\Attempts::class, 'start'])->whereNumber('id')->middleware('throttle:20,1,cbt-start');
});
Route::middleware(['auth', 'auth.session', 'throttle:240,1,cbt-answer'])->prefix('learn')->group(function () {
    Route::get('/file/{id}', [App\Learn::class, 'file'])->whereUuid('id');
    Route::get('/read/{id}', [App\Learn::class, 'reader'])->whereUuid('id');
    Route::post('/attempt/{id}/answer', [App\Attempts::class, 'answer'])->whereNumber('id');
    Route::post('/attempt/{id}/left', [App\Attempts::class, 'left'])->whereNumber('id');
    Route::post('/video/{root}/watched', [App\Learn::class, 'watched'])->whereNumber('root');
    Route::get('/video/{root}/offline', [App\Learn::class, 'offlineVideo'])->whereNumber('root');
});
// The video storage calls this itself: no session or form token, only its signature (checked in the method).
Route::post('/webhooks/video', [App\LearningItems::class, 'webhook'])->withoutMiddleware(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)->middleware('throttle:120,1,video-hook');

Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    Route::get('/curriculum', [App\Curriculum::class, 'index']);
    Route::post('/curriculum', [App\Curriculum::class, 'save']);
    Route::post('/curriculum/week', [App\Curriculum::class, 'week']);
    Route::get('/lessons', [App\Lessons::class, 'index']);
    Route::post('/lessons', [App\Lessons::class, 'save']);
    Route::get('/lessons/coverage', [App\Lessons::class, 'report']);
    Route::get('/lessons/files/{id}', [App\Lessons::class, 'file'])->whereUuid('id');
    // Lesson notes shared with the whole state.
    Route::get('/shared-notes', [App\SharedNotes::class, 'index']);
    Route::post('/shared-notes', [App\SharedNotes::class, 'share']);
    Route::get('/shared-notes/{id}', [App\SharedNotes::class, 'show'])->whereNumber('id');
    Route::post('/shared-notes/{id}', [App\SharedNotes::class, 'act'])->whereNumber('id');
    Route::get('/shared-notes/{id}/edit', [App\SharedNotes::class, 'edit'])->whereNumber('id');
    Route::get('/shared-notes/{id}/file/{file}', [App\SharedNotes::class, 'file'])->whereNumber('id')->whereUuid('file');
});

// The installable app and its use without internet. The app's name and icon are public, as the sign-in page is.
Route::middleware('throttle:120,1,app')->group(function () {
    Route::get('/app.webmanifest', [App\Offline::class, 'manifest']);
    Route::get('/app-icon/{size}.png', [App\Offline::class, 'icon'])->whereNumber('size');
    Route::get('/app-icon/{size}-{full}.png', [App\Offline::class, 'icon'])->whereNumber('size')->whereIn('full', ['full']);
});
Route::middleware(['auth', 'auth.session', 'throttle:120,1,offline'])->group(function () {
    Route::get('/offline', [App\Offline::class, 'page']);
    Route::get('/offline/hello', [App\Offline::class, 'hello']);
    Route::get('/offline/pack', [App\Offline::class, 'pack']);
});

Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    Route::get('/elibrary', [App\ELibrary::class, 'index']);
    Route::post('/elibrary', [App\ELibrary::class, 'save']);
    Route::get('/elibrary/manage', [App\ELibrary::class, 'manage']);
    Route::get('/elibrary/new', [App\ELibrary::class, 'form']);
    Route::get('/elibrary/{id}', [App\ELibrary::class, 'show'])->whereNumber('id');
    Route::get('/elibrary/{id}/book', [App\ELibrary::class, 'reader'])->whereNumber('id');
    Route::get('/elibrary/{id}/edit', [App\ELibrary::class, 'form'])->whereNumber('id');
    Route::get('/elibrary/{id}/{mode}', [App\ELibrary::class, 'open'])->whereNumber('id')->whereIn('mode', ['read', 'download']);
    Route::get('/elearning', [App\ELearning::class, 'index']);
    Route::post('/elearning', [App\ELearning::class, 'save']);
    Route::get('/elearning/course/{id}', [App\ELearning::class, 'show'])->whereNumber('id');
    Route::get('/elearning/course/{id}/progress', [App\ELearning::class, 'progress'])->whereNumber('id');
});

Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    Route::get('/store', [App\Store::class, 'index']);
    Route::post('/store', [App\Store::class, 'save']);
    Route::get('/store/report', [App\Store::class, 'report']);
});

Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    Route::get('/inspections', [App\Inspection::class, 'index']);
    Route::post('/inspections', [App\Inspection::class, 'save']);
    Route::get('/inspections/report', [App\Inspection::class, 'report']);
    Route::match(['get', 'post'], '/inspections/checklists', [App\Inspection::class, 'checklists']);
    Route::get('/inspections/evidence/{id}', [App\Inspection::class, 'evidence'])->whereUuid('id');
    Route::get('/inspections/{id}', [App\Inspection::class, 'show'])->whereNumber('id');
});

Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    Route::get('/intelligence', [App\Intelligence::class, 'index']);
    Route::post('/intelligence', [App\Intelligence::class, 'configure']);
});

// Phase 2: own account and impersonation. Start and stop are POST only (CSRF protected).
Route::middleware(['auth', 'auth.session', 'throttle:30,1,strict'])->group(function () {
    Route::view('/account', 'account');
    Route::post('/account/password', [App\Http\Account::class, 'password']);
    Route::post('/impersonation', [App\Impersonation::class, 'start']);
    Route::post('/impersonation/stop', [App\Impersonation::class, 'stop']);
    Route::get('/impersonation', [App\Impersonation::class, 'index']);
});

// Phase 3A: admin shell support. Branding assets and CSS are public because the sign-in page uses them.
Route::get('/brand.css', [App\Branding::class, 'stylesheet']);
Route::get('/brand/asset/{id}', [App\Branding::class, 'asset'])->whereUuid('id');
Route::middleware(['auth', 'auth.session', 'throttle:120,1'])->group(function () {
    Route::post('/preferences', App\Http\Preferences::class);
    Route::match(['get', 'post'], '/configuration/branding', [App\Branding::class, 'manage']);
    Route::match(['get', 'post'], '/configuration/ai', [App\Ai::class, 'manage'])->middleware('throttle:30,1,ai');
    Route::get('/ui-kit', function () {
        abort_unless(App\Ops::root('branding.manage'), 403);

        return view('operations.ui-kit');
    });
});
