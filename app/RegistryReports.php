<?php

namespace App;

use Illuminate\Support\Facades\DB;

class RegistryReports
{
    public static function options($kind)
    {
        return ['register' => 'Register'] + match ($kind) {
            'staff' => ['appointments' => 'Appointments', 'units' => 'Staff by organisational unit', 'qualifications' => 'Qualifications', 'postings' => 'Posting history', 'transfers' => 'Transfers', 'area' => 'LGEA summary', 'category' => 'Employment categories', 'group' => 'Employment groups', 'work' => 'Work classification'],
            'learner' => ['classes' => 'Class register', 'transfers' => 'Transfers', 'area' => 'LGEA summary', 'gender' => 'Gender distribution', 'status' => 'Enrolment summary', 'level' => 'Education levels'],
            'school' => ['classification' => 'School classification', 'area' => 'LGEA summary', 'ratios' => 'Teaching staff and active learners']
        };
    }

    public static function rows($kind, $report, $q, $limit, $day = null)
    {
        $e = app(Education::class);
        $e->check(isset(self::options($kind)[$report]), 'Unsupported report.');
        $scope = function ($column) use ($e, $kind, $q, $day) {
            if ($day) {
                $q->whereIntegerInRaw($column, History::permitted($kind, $day));
            }
            foreach (["$kind.view", 'registry.report', 'registry.export'] as $right) {
                $q->whereIntegerInRaw($column, $e->units($right)->pluck('units.id')->all());
            }
        };
        if ($report === 'units') {
            $tree = History::tree($day);
            $rows = [['Code', 'Unit', 'Parent code', 'Staff']];
            foreach ($q->select('h.unit_id')->selectRaw('count(distinct p.id) as n')->groupBy('h.unit_id')->limit($limit + 1)->get() as $record) {
                $u = $tree->get($record->unit_id);
                $rows[] = [$u->code, $u->name, $tree->get($u->parent_id)?->code, $record->n];
            }
            $e->check(count($rows) <= $limit + 1, 'Narrow the selection.');

            return $rows;
        } elseif ($report === 'appointments') {
            $q->select('p.identifier', 'a.starts', 'a.expires')->selectRaw("json_value(a.snapshot,'$.category') as category,json_value(a.snapshot,'$.designation') as designation,json_value(a.snapshot,'$.employment') as employment");
            $headers = ['ID', 'Start', 'Expires', 'Category', 'Designation', 'Employment'];
        } elseif ($report === 'ratios') {
            foreach (['staff.view', 'learner.view'] as $right) {
                $q->whereIntegerInRaw('units.id', $e->units($right)->pluck('units.id')->all());
            }
            $eligible = History::eligible($day);
            $t = $e->people('staff', 'view', false, $day)->join('appointments as a', 'a.person_id', 'p.id')->when($day, fn ($b) => \App\History::at($b, 'a', $day), fn ($b) => $b->where('a.current', 1))->whereIn('a.work', $eligible)->whereIn('a.employment', $eligible)->where(fn ($b) => $b->whereNull('a.expires')->orWhereDate('a.expires', '>=', $day ?: today()))->select('h.unit_id')->selectRaw('count(*) as n')->groupBy('h.unit_id');
            $l = $e->people('learner', 'view', false, $day)->whereIn('h.enrolment', $eligible)->select('h.unit_id')->selectRaw('count(*) as n')->groupBy('h.unit_id');
            $q->leftJoinSub($t, 'teachers', 'teachers.unit_id', 'units.id')->leftJoinSub($l, 'learners', 'learners.unit_id', 'units.id')->select('units.name')->selectRaw("coalesce(teachers.n,0) as staff,coalesce(learners.n,0) as learners,coalesce(round(coalesce(learners.n,0)/nullif(teachers.n,0),2),'Unavailable') as ratio");
            $headers = ['School', 'Active teaching staff', 'Active learners', 'Learners per teacher'];
        } elseif (in_array($report, ['qualifications', 'postings', 'transfers', 'classes'])) {
            $q->select('p.identifier')->selectRaw("concat(p.surname,', ',p.first_name) as person");
            $headers = ['ID', 'Name'];
            if ($report === 'qualifications') {
                if ($day) {
                    $q->where('x.year', '<=', substr($day, 0, 4));
                }
                $q->join('qualifications as x', 'x.person_id', 'p.id')->join('catalog as ref', 'x.award', 'ref.id')->addSelect('ref.name', 'x.institution', 'x.course', 'x.year');
                array_push($headers, 'Award', 'Institution', 'Course', 'Year');
            } elseif ($report === 'postings') {
                $scope('x.unit_id');
                if ($day) {
                    History::at($q, 'x', $day);
                }
                $q->join('postings as x', 'x.person_id', 'p.id')->join('units as loc', 'loc.id', 'x.unit_id')->join('catalog as ref', 'x.posting', 'ref.id')->addSelect('loc.name', 'ref.name as posting', 'x.starts', 'x.ends');
                array_push($headers, 'Posting', 'Type', 'Start', 'End');
            } elseif ($report === 'transfers') {
                $scope('x.source');
                if ($day) {
                    $q->where('x.effective', '<=', $day);
                }
                $scope('x.destination');
                $q->join('movements as x', 'x.person_id', 'p.id')->where('x.stage', 'completed')->join('units as src', 'src.id', 'x.source')->join('units as dst', 'dst.id', 'x.destination')->addSelect('src.name as source', 'dst.name as destination', 'x.effective');
                array_push($headers, 'Source', 'Destination', 'Effective');
            } else {
                $q->join('class_groups as x', 'x.id', 'c.class_id')->join('catalog as ref', 'ref.id', 'x.session')->addSelect('u.name', $day ? DB::raw("coalesce(json_value(c.definition,'$.class'),x.name) as class_name") : 'x.name as class_name', $day ? DB::raw("coalesce(json_value(c.definition,'$.session'),ref.name) as session") : 'ref.name as session', 'h.admission');
                array_push($headers, 'School', 'Class', 'Session', 'Admission');
            }
        } else {
            if ($report === 'level') {
                $q->leftJoin('class_groups as cg', 'cg.id', 'c.class_id')->leftJoin('catalog as level', 'level.id', 'cg.level');
            }
            [$table,$column] = match ($report) {
                'area' => ['units', $kind === 'school' ? 'units.parent_id' : 'u.parent_id'],
                'classification' => ['classifications', $day ? DB::raw('if(sc.id is null,units.classification_id,sc.classification_id)') : 'units.classification_id'],
                'group' => ['catalog', 'a.group_id'],'category' => ['catalog', 'a.category'],'work' => ['catalog', 'a.work'],'gender' => ['catalog', 'p.gender'],'status' => ['catalog', 'h.enrolment'],'level' => ['catalog', 'level.parent_id']
            };
            $q->leftJoin("$table as ref", function ($join) use ($column, $report) {
                $join->on('ref.id', $column);
                if ($report === 'area') {
                    $join->where('ref.kind', 'lgea');
                }
            })->select('ref.code')->selectRaw("coalesce(ref.name,'Unassigned') as label,count(*) as total")->groupBy('ref.id', 'ref.code', 'ref.name');
            $headers = ['Code', 'Group', 'Records'];
        }
        $locationColumns = match ($report) {
            'postings' => ['name' => 'x.unit_id'],'transfers' => ['source' => 'x.source', 'destination' => 'x.destination'],'classes' => ['name' => 'h.unit_id'],'ratios' => ['name' => 'units.id'],default => []
        };
        if ($day) {
            foreach ($locationColumns as $key => $column) {
                $q->addSelect($column.' as historic_'.$key);
            }
        }
        $records = $q->limit($limit + 1)->get();
        $e->check($records->count() <= $limit, "Narrow the selection to $limit rows.");

        if ($day) {
            $tree = History::tree($day);
            $labels = History::references($day, $report === 'classification' ? 'classifications' : 'catalog')->keyBy('code');
            foreach ($records as $row) {
                foreach ($locationColumns as $key => $column) {
                    $id = 'historic_'.$key;
                    $row->$key = $tree->get($row->$id)?->name ?? 'Unavailable';
                    unset($row->$id);
                }
                if (isset($row->code,$row->label)) {
                    $row->label = $labels->get($row->code)?->name ?? $row->label;
                }
            }
        }

        return [$headers, ...$records->map(fn ($row) => array_values((array) $row))->all()];
    }
}
