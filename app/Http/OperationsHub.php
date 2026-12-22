<?php

namespace App\Http;

use App\Ops;
use Illuminate\Support\Facades\DB;

class OperationsHub
{
    // [url, title, description, any of these rights]
    const MODULES = [
        ['/cards', 'Identity cards', 'Issue, print, replace and revoke staff and learner cards.', ['cards.view', 'cards.issue']],
        ['/cards/designs', 'Card designs', 'Versioned card layouts, fields and validity.', ['cards.manage']],
        ['/attendance', 'Attendance', 'Daily staff and learner registers, leave and corrections.', ['attendance.view', 'attendance.mark']],
        ['/attendance/reports', 'Attendance reports', 'Weekly, monthly, term and session summaries and missing registers.', ['attendance.view']],
        ['/results', 'Results', 'Score entry, approval, release, report cards and broadsheets.', ['results.view', 'results.enter']],
        ['/results/mine', 'My results', 'Released report cards.', ['results.self']],
        ['/results/schemes', 'Assessment schemes', 'Components, grade bands and behaviour ratings.', ['results.manage']],
        ['/cbt', 'Question bank and CBT', 'Questions, computer-based tests and automatic marking.', ['cbt.manage', 'cbt.take']],
        ['/curriculum', 'Schemes of work', 'Central schemes and local adaptations.', ['scheme.manage', 'scheme.adapt', 'lesson.write', 'lesson.view']],
        ['/lessons', 'Lesson notes and diary', 'Lesson notes, diary entries, review and coverage.', ['lesson.write', 'lesson.review', 'lesson.view']],
        ['/elibrary', 'E-library', 'Approved books, curriculum, audio and video.', ['library.read', 'library.manage']],
        ['/elearning', 'E-learning', 'Courses, lessons, assignments, quizzes and progress.', ['elearning.author', 'elearning.approve', 'elearning.learn']],
        ['/store', 'Store and inventory', 'Stock, requisitions, issues, transfers and counts.', ['store.view', 'store.request', 'store.manage']],
        ['/inspections', 'Inspection and supervision', 'Schedules, checklists, findings and follow-up.', ['inspection.view', 'inspection.conduct', 'inspection.manage']],
        ['/intelligence', 'Educational intelligence', 'Statewide indicators with denominators and filters.', ['intelligence.view']],
        ['/impersonation', 'Impersonation log', 'Impersonation sessions, reasons and actions.', ['impersonate.view']],
        ['/operations/settings', 'Module settings', 'Scoped limits and options for each module.', ['cards.manage', 'attendance.manage', 'results.manage', 'scheme.manage', 'library.manage', 'store.manage', 'inspection.manage', 'intelligence.manage']],
    ];

    public static function modules(): array
    {
        $held = DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')->join('permission_role as pr', 'pr.role_id', 'a.role_id')
            ->join('permissions as p', 'p.id', 'pr.permission_id')->where('a.user_id', auth()->id())->whereNull('a.revoked_at')->where('r.active', 1)->pluck('p.code')->unique()->all();
        $out = [];
        foreach (self::MODULES as [$url, $title, $text, $rights]) {
            if ($url === '/impersonation' && ! Ops::root('impersonate.view')) {
                continue;
            }
            if (array_intersect($rights, $held) && collect($rights)->contains(fn ($r) => Ops::can($r))) {
                $out[] = compact('url', 'title', 'text');
            }
        }
        if (DB::table('people')->where('user_id', auth()->id())->exists()) {
            $out[] = ['url' => '/cards/mine', 'title' => 'My card', 'text' => 'Your current digital identity card.'];
        }

        return $out;
    }
}
