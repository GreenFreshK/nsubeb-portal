<?php

namespace App\Reports;

use App\Education;
use App\Ui;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Learner and staff directories. Scope: Education::people(kind, view), which applies Registry::units for
 * learner.view or staff.view. Status comes from the catalog eligible flag (enrolment or employment), so what
 * counts as active is configurable data, not code.
 */
class PeopleReport extends Definition
{
    public function __construct(private string $kind) {}

    public function key(): string
    {
        return $this->kind === 'staff' ? 'staff-directory' : 'learner-directory';
    }

    public function title(): string
    {
        return $this->kind === 'staff' ? 'Staff directory' : 'Learner directory';
    }

    public function permission(): string
    {
        return $this->kind.'.view';
    }

    public function filters(Request $r): array
    {
        return $r->validate(['unit' => 'nullable|integer', 'status' => 'nullable|in:active,inactive', 'q' => 'nullable|string|max:120', 'gender' => 'nullable|in:male,female']
            + ($this->kind === 'learner' ? ['session_id' => 'nullable|integer', 'class_id' => 'nullable|integer'] : ['work' => 'nullable|in:teaching,non-teaching', 'record' => 'nullable|in:missing,complete,checked']));
    }

    public function describe(array $f): array
    {
        $d = ['School' => ($f['unit'] ?? null) ? (string) DB::table('units')->where('id', $f['unit'])->value('name') : 'All in scope'];
        if ($this->kind === 'learner') {
            $d['Session'] = ($f['session_id'] ?? null) ? (string) DB::table('catalog')->where('id', $f['session_id'])->value('name') : 'All';
            $d['Class'] = ($f['class_id'] ?? null) ? (string) DB::table('class_groups')->where('id', $f['class_id'])->value('name') : 'All';
        } else {
            $d['Work'] = match ($f['work'] ?? null) { 'teaching' => 'Teaching', 'non-teaching' => 'Non-teaching', default => 'All' };
            $d['Record'] = match ($f['record'] ?? null) { 'missing' => 'Not complete', 'complete' => 'Complete, not checked', 'checked' => 'Checked', default => 'All' };
        }

        return $d + ['Status' => match ($f['status'] ?? null) { 'active' => 'Active', 'inactive' => 'Inactive', default => 'All' },
            'Gender' => ucfirst($f['gender'] ?? 'all'), 'Search' => ($f['q'] ?? '') !== '' ? $f['q'] : 'None'];
    }

    public function columns(): array
    {
        return $this->kind === 'staff'
            ? ['name' => ['label' => 'Name', 'type' => 'text'], 'number' => ['label' => 'User ID', 'type' => 'text'], 'file' => ['label' => 'File number', 'type' => 'text'], 'designation' => ['label' => 'Designation', 'type' => 'text'],
                'work' => ['label' => 'Work', 'type' => 'text'], 'gender' => ['label' => 'Gender', 'type' => 'text'], 'school' => ['label' => 'School', 'type' => 'text'], 'status' => ['label' => 'Status', 'type' => 'status']]
            : ['name' => ['label' => 'Name', 'type' => 'text'], 'number' => ['label' => 'User ID', 'type' => 'text'], 'class' => ['label' => 'Class', 'type' => 'text'],
                'gender' => ['label' => 'Gender', 'type' => 'text'], 'school' => ['label' => 'School', 'type' => 'text'], 'status' => ['label' => 'Status', 'type' => 'status']];
    }

    public function rows(array $f): array
    {
        $q = app(Education::class)->people($this->kind)->join('units as u', 'u.id', 'h.unit_id')->leftJoin('catalog as g', 'g.id', 'p.gender');
        if ($this->kind === 'staff') {
            $q->leftJoin('appointments as a', fn ($j) => $j->on('a.person_id', 'p.id')->where('a.current', 1))->where('u.kind', 'school') // staff of the offices: OfficeStaffReport
                ->leftJoin('catalog as st', 'st.id', 'a.employment')->leftJoin('catalog as de', 'de.id', 'a.designation')->leftJoin('catalog as wk', 'wk.id', 'a.work')
                ->leftJoin('staff_details as sd', 'sd.person_id', 'p.id')->addSelect('de.name as designation', 'wk.name as work_name', 'wk.eligible as teaching', 'sd.complete', 'sd.checked_at');
            match ($f['record'] ?? null) {
                'missing' => $q->whereRaw('coalesce(sd.complete,0)<100'), 'complete' => $q->where('sd.complete', 100)->whereNull('sd.checked_at'), 'checked' => $q->whereNotNull('sd.checked_at'), default => null
            };
            if ($f['work'] ?? null) {
                $q->where('wk.eligible', $f['work'] === 'teaching' ? 1 : 0);
            }
        } else {
            $q->leftJoin('catalog as st', 'st.id', 'h.enrolment')->leftJoin('placements as pl', fn ($j) => $j->on('pl.person_id', 'p.id')->where('pl.current', 1))
                ->leftJoin('class_groups as cg', 'cg.id', 'pl.class_id')->addSelect('cg.name as class_name', 'h.admission');
            if ($f['session_id'] ?? null) {
                $q->where('cg.session', $f['session_id']);
            }
            if ($f['class_id'] ?? null) {
                $q->where('pl.class_id', $f['class_id']);
            }
        }
        $q->addSelect('p.extra as sample_extra', 'u.name as school', 'g.code as gender_code', 'g.name as gender_name', 'st.name as status_name')->selectRaw('coalesce(st.eligible,0) as active_flag');
        if ($f['unit'] ?? null) {
            $q->where('h.unit_id', $f['unit']);
        }
        if ($f['status'] ?? null) {
            $q->whereRaw('coalesce(st.eligible,0)=?', [$f['status'] === 'active' ? 1 : 0]);
        }
        if ($f['gender'] ?? null) {
            $q->where('g.code', 'gender-'.$f['gender']);
        }
        if (($f['q'] ?? '') !== '') {
            $s = $f['q'];
            $q->where(fn ($b) => $b->where('p.first_name', 'like', "%$s%")->orWhere('p.surname', 'like', "%$s%")->orWhere('p.identifier', $s)->orWhere($this->kind === 'staff' ? 'p.official' : 'h.admission', $s));
        }

        return $q->orderBy('p.surname')->orderBy('p.first_name')->orderBy('p.id')->limit(Reports::MAX_ROWS + 1)->get()->map(function ($p) {
            $name = trim($p->surname.', '.$p->first_name);
            $row = ['name' => $name, 'number' => $p->identifier,
                'gender' => $p->gender_name ?? 'Not set', 'school' => $p->school, 'status' => $p->status_name ?? 'Not set'];
            $row += $this->kind === 'staff' ? ['file' => (string) $p->official, '_official' => $p->official, '_complete' => (int) $p->complete, '_checked' => (bool) $p->checked_at, 'designation' => $p->designation ?? 'Not set', 'work' => $p->work_name ?? 'Not set'] : ['class' => $p->class_name ?? 'Not placed'];

            return $row + ['_admission' => $p->admission ?? null, '_unit' => (int) $p->unit_id, '_id' => (int) $p->id, '_user' => $p->user_id ? (int) $p->user_id : null, '_active' => (bool) $p->active_flag,
                '_gender' => str_replace('gender-', '', (string) $p->gender_code), '_initials' => Ui::initials($p->first_name.' '.$p->surname), '_teaching' => (bool) ($p->teaching ?? false), '_sample' => str_contains((string) $p->sample_extra, '"sample":true')];
        })->all();
    }
}
