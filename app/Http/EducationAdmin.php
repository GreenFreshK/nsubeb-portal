<?php

namespace App\Http;

use App\Education;
use App\Registry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class EducationAdmin
{
    public function __construct(public Education $e) {}

    public static function ordered($q, $kind)
    {
        if ($kind === 'school') {
            return $q->orderBy('name');
        }
        if (app(Education::class)->units("$kind.view")->where('kind', 'hq')->exists()) {
            $q->fromRaw('people as p force index(directory_order)');
            array_unshift($q->columns, DB::raw('straight_join p.id as ordering_id'));
        }

        return $q->orderBy('p.surname')->orderBy('p.first_name')->orderBy('p.id');
    }

    public function listing($kind, $r)
    {
        $e = $this->e;
        if ($r->filled('period_ref')) {
            $period = DB::table('catalog')->whereIn('type', ['term', 'session'])->whereNotNull('starts')->whereNotNull('ends')->find($r->integer('period_ref'));
            $e->check($period && $period->starts <= today()->toDateString(), 'Select a period that has started.');
            $end = min($period->ends, today()->toDateString());
            $r->merge(['as_of' => $r->input('as_of') ?: $end]);
            $e->check($r->as_of >= $period->starts && $r->as_of <= $end, 'Choose a date inside the period.');
        }
        $day = $r->input('as_of');
        if ($day) {
            $r->validate(['as_of' => 'date_format:Y-m-d|before_or_equal:today']);
        }
        abort_unless($e->units("$kind.view")->exists(), 403);
        if ($kind === 'school') {
            $q = $e->units('school.view')->where('units.kind', 'school')->select('units.id', 'units.name', 'units.code as identifier', 'units.id as unit_id');
            if ($day) {
                $q->leftJoin('school_changes as sc', fn ($j) => $j->whereRaw('sc.id=(select min(z.id) from school_changes z where z.unit_id=units.id and z.changed>=?)', [date('Y-m-d', strtotime($day.' +1 day'))]));
                $q->addSelect('sc.id as change_id', 'sc.classification_id as former', 'units.classification_id');
            }
            if ($r->filled('classification')) {
                $q->where($day ? DB::raw('if(sc.id is null,units.classification_id,sc.classification_id)') : 'units.classification_id', $r->integer('classification'));
            }
            if ($r->filled('q')) {
                $q->where(fn ($b) => $b->where('units.name', 'like', '%'.$r->string('q').'%')->orWhere('units.code', $r->string('q')->toString()));
            }
        } else {
            $q = $e->people($kind, 'view', $r->boolean('archived'), $day)->join('units as u', 'u.id', 'h.unit_id')->selectRaw("concat(p.surname,', ',p.first_name) as name,u.name as location");
            if ($kind === 'staff') {
                $q->join('appointments as a', fn ($j) => \App\History::at($j->on('a.person_id', 'p.id'), 'a', $day))->addSelect('a.snapshot', 'a.group_id', 'a.category', 'a.designation', 'a.work', 'a.employment', 'a.expires');
                foreach (['category', 'group_id', 'work', 'employment', 'designation'] as $k) {
                    if ($r->filled($k)) {
                        $q->where("a.$k", $r->integer($k));
                    }
                }
                if ($r->filled('award')) {
                    $q->whereIn('p.id', DB::table('qualifications')->when($day, fn ($v) => $v->where('year', '<=', substr($day, 0, 4)))->where('award', $r->integer('award'))->select('person_id'));
                }
                if ($r->filled('until')) {
                    $r->validate(['until' => 'date_format:Y-m-d']);
                }
                if ($r->filled('until')) {
                    $q->where('a.expires', '<=', $r->date('until'));
                }
            } else {
                $q->leftJoin('placements as c', fn ($j) => \App\History::at($j->on('c.person_id', 'p.id'), 'c', $day))->addSelect('c.definition', 'h.admission', 'h.enrolment', 'c.class_id');
                if ($r->filled('session_id')) {
                    $q->whereIn('c.class_id', DB::table('class_groups')->where('session', $r->integer('session_id'))->select('id'));
                }
                if ($r->filled('class_id')) {
                    $q->where('c.class_id', $r->integer('class_id'));
                }
                if ($r->filled('enrolment')) {
                    $q->where('h.enrolment', $r->integer('enrolment'));
                }
                if ($r->filled('gender')) {
                    $q->where('p.gender', $r->integer('gender'));
                }
            }
            if ($r->filled('q')) {
                $q->where(function ($b) use ($kind, $r) {
                    $s = $r->string('q')->toString();
                    $b->where('p.first_name', 'like', "%$s%")->orWhere('p.surname', 'like', "%$s%")->orWhere('p.middle_name', 'like', "%$s%")->orWhere('p.identifier', $s)->orWhere($kind === 'staff' ? 'p.official' : 'h.admission', $s);
                });
            }
        }
        $column = $kind === 'school' ? 'units.id' : 'h.unit_id';
        if ($r->filled('unit')) {
            $q->where($column, $r->integer('unit'));
        }
        if ($day) {
            $q->whereIntegerInRaw($column, \App\History::permitted($kind, $day, $r->integer('area')));
        } elseif ($r->filled('area')) {
            $areaTree = \App\History::tree();
            $q->whereIntegerInRaw($column, $areaTree->keys()->filter(fn ($id) => \App\History::area($areaTree, $id) === $r->integer('area'))->all());
        }

        return $q;
    }

    public function index(Request $r, string $kind, ?int $id = null)
    {
        $e = $this->e;
        $refs = DB::table('catalog')->orderBy('position')->orderBy('name')->get()->keyBy('id');
        $classQuery = DB::table('class_groups')->whereIn('unit_id', $e->units('learner.view')->select('units.id'));
        $types = array_merge(array_keys(config('education.references')), ['classification', 'workflow']);
        $classifications = DB::table('classifications')->orderBy('position')->get()->keyBy('id');
        if ($kind === 'configuration') {
            abort_unless(collect(['references.manage', 'forms.manage', 'workflow.manage'])->contains(fn ($right) => app(Registry::class)->root(auth()->user(), $right)), 403);
            $type = $r->query('type', 'group');
            abort_unless(in_array($type, $types, true), 404);
            $list = $type === 'classification' ? $classifications : $refs->where('type', $type);
            $edit = $list->get($r->integer('edit'));

            return view('education.config', compact('list', 'edit', 'refs', 'types', 'type'));
        }
        $units = $e->units("$kind.view")->orderBy('name')->get()->keyBy('id');
        $r->validate(['q' => 'nullable|string|max:160', 'export' => 'nullable|in:pdf,xlsx', 'report' => 'nullable|string|max:32', 'unit' => 'nullable|integer', 'area' => 'nullable|integer', 'class_id' => 'nullable|integer']);
        $q = $this->listing($kind, $r);
        if ($r->filled('unit')) {
            abort_unless($units->has($r->integer('unit')), 403);
        }
        if ($id) {
            abort_if($r->filled('export') || $r->filled('as_of'), 422);
            $person = $q->where($kind === 'school' ? 'units.id' : 'p.id', $id)->firstOrFail();
            $unit = $person->unit_id;
            $private = $kind === 'school' ? $e->units('school.edit')->where('id', $unit)->exists() : $e->units("$kind.private")->where('id', $unit)->exists();
            $classes = $classQuery->where('unit_id', $unit)->get()->keyBy('id');

            return view('education.profile', compact('person', 'private', 'unit', 'units', 'kind', 'id', 'e', 'refs', 'classes', 'classifications'));
        }
        if ($r->filled('export')) {
            return app(Sheets::class)->report($kind, $q, $r);
        }
        $classes = collect();
        $narrowClasses = false;
        if ($kind === 'learner') {
            if ($r->filled('unit')) {
                $classQuery->where('unit_id', $r->integer('unit'));
            }
            $classes = $classQuery->orderBy('name')->limit(201)->get()->keyBy('id');
            if ($classes->count() > 200 && ! $r->filled('unit')) {
                $classes = collect();
                $narrowClasses = true;
            } elseif ($classes->count() > 200) {
                $classes = $classQuery->limit(2000)->get()->keyBy('id');
            }
        }
        $scope = $r->integer('unit') ?: \App\Scope::home("$kind.view");
        $rows = self::ordered(clone $q, $kind)->simplePaginate(\App\Scope::resolve($scope, 'directory_rows')->amount)->withQueryString();
        $view = \App\RegistryView::get($kind, $r->integer('unit'));
        $days = $view['period'];
        $day = $r->input('as_of');
        $at = $day ? \Carbon\Carbon::parse($day) : today();
        $since = $at->copy()->subDays($days - 1);
        $tree = \App\History::tree($day);
        if ($day) {
            $refs = \App\History::references($day);
            $classifications = \App\History::references($day, 'classifications');
            foreach ($rows as $row) {
                if ($kind === 'school') {
                    $row->name = $tree[$row->unit_id]->name;
                } else {
                    $row->location = $tree[$row->unit_id]->name;
                }
            }
        }
        $stats = [];
        if ($e->units('registry.report')->exists()) {
            $summary = (clone $q)->whereIn($kind === 'school' ? 'units.id' : 'h.unit_id', $e->units('registry.report')->select('units.id'));
            $stats['Total'] = (clone $summary)->count();
            if ($kind !== 'school') {
                $stats['LGEA'] = (clone $summary)->select('h.unit_id')->selectRaw('count(*) as n')->groupBy('h.unit_id')->get()->groupBy(fn ($v) => \App\History::area($tree, $v->unit_id) ?? 0)->map(fn ($g) => $g->sum('n'));
            }
            if ($kind === 'school') {
                $summary->leftJoin('school_profiles as sp', 'sp.unit_id', 'units.id');
                $stats['Operational'] = (clone $summary)->whereIn($day ? DB::raw('if(sc.id is null,sp.operation,sc.operation)') : 'sp.operation', \App\History::eligible($day))->count();
                $stats['Unknown status'] = (clone $summary)->whereNull($day ? DB::raw('if(sc.id is null,sp.operation,sc.operation)') : 'sp.operation')->count();
                $common = (clone $summary)->whereIn('units.id', $e->units('staff.view')->select('units.id'))->whereIn('units.id', $e->units('learner.view')->select('units.id'))->select('units.id');
                if ((clone $common)->count() === $stats['Total']) {
                    $eligible = \App\History::eligible($day);
                    $teachers = $e->people('staff', 'view', false, $day)->join('appointments as a', 'a.person_id', 'p.id')->when($day, fn ($b) => \App\History::at($b, 'a', $day), fn ($b) => $b->where('a.current', 1))->whereIn('h.unit_id', clone $common)->whereIn('a.work', $eligible)->whereIn('a.employment', $eligible)->where(fn ($q) => $q->whereNull('a.expires')->orWhereDate('a.expires', '>=', $day ?: today()))->count();
                    $learners = $e->people('learner', 'view', false, $day)->whereIn('h.unit_id', clone $common)->whereIn('h.enrolment', $eligible)->count();
                    $stats['Teaching staff'] = $teachers;
                    $stats['Active learners'] = $learners;
                    $stats['Learners per teacher'] = $teachers ? round($learners / $teachers, 2) : 'Unavailable';
                }

            } else {
                $active = (clone $summary)->whereIn($kind === 'staff' ? 'a.employment' : 'h.enrolment', \App\History::eligible($day));
                if ($kind === 'staff') {
                    $active->where(fn ($q) => $q->whereNull('a.expires')->orWhereDate('a.expires', '>=', $day ?: today()));
                }
                $stats['Active'] = $active->count();
                $stats['Inactive or expired'] = $stats['Total'] - $stats['Active'];
                $stats['Registrations'] = (clone $summary)->whereBetween('p.created_at', [$since, $at->copy()->endOfDay()])->count();
                $stats['Transfers'] = DB::table('movements')->where('stage', 'completed')->whereBetween('effective', [$since, $at])->whereIn('person_id', (clone $summary)->select('p.id'))->count();
                if ($kind === 'staff') {
                    $stats['Qualifications'] = DB::table('qualifications')->whereIn('person_id', (clone $summary)->select('p.id'))->where('year', '<=', $at->year)->select('award')->selectRaw('count(distinct person_id) as n')->groupBy('award')->pluck('n', 'award');
                } else {
                    $stats['Education levels'] = (clone $summary)->join('class_groups as cg', 'cg.id', 'c.class_id')->join('catalog as lv', 'lv.id', 'cg.level')->select('lv.parent_id')->selectRaw('count(*) as n')->groupBy('lv.parent_id')->pluck('n', 'parent_id');
                    $stats['Classes'] = (clone $summary)->whereNotNull('c.class_id')->select('c.class_id')->selectRaw('count(*) as n')->groupBy('c.class_id')->pluck('n', 'class_id');
                    $stats['Without class'] = (clone $summary)->whereNull('c.class_id')->count();
                }
            }
            foreach (match ($kind) {
                'staff' => ['a.group_id', 'a.category', 'a.employment', 'a.work', 'a.designation'],'learner' => ['p.gender', 'h.enrolment'],default => []
            } as $dim) {
                $stats[$dim] = (clone $summary)->select($dim)->selectRaw('count(*) as n')->groupBy($dim)->pluck('n', explode('.', $dim)[1]);
            }
            if ($kind === 'staff') {
                $stats['Expiring'] = (clone $summary)->whereBetween('expires', [$at->toDateString(), $at->copy()->addDays(\App\Scope::resolve($scope, 'expiry_days')->amount)->toDateString()])->count();
            }
        }
        $moves = DB::table('movements as m')->join('people as p', 'p.id', 'm.person_id')->where('p.kind', $kind)->where('pending', 1)->where(fn ($b) => $b->whereIn('source', $units->keys())->orWhereIn('destination', $units->keys()))->select('m.*', 'p.identifier')->simplePaginate(10, ['*'], 'moves');

        return view('education.index', compact('rows', 'units', 'kind', 'e', 'refs', 'classes', 'classifications', 'stats', 'moves', 'view', 'narrowClasses'));
    }

    public function save(Request $r, string $kind, ?int $id = null)
    {
        $e = $this->e;

        return DB::transaction(function () use ($r, $kind, $id, $e) {
            if ($kind === 'configuration') {
                $e->configure($r);

                return redirect('/registry/configuration?type='.$r->input('type'))->with('status', 'Configuration saved.');
            }
            if (! $id && $r->input('action') === 'preset') {
                abort_unless($e->units("$kind.view")->exists(), 403);
                $name = $r->validate(['preset' => 'required|string|max:100'])['preset'];
                $filters = collect($r->query())->only('report', 'area', 'unit', 'category', 'employment', 'work', 'class_id', 'session_id', 'enrolment', 'designation', 'award', 'group_id', 'gender', 'classification', 'orientation', 'until', 'as_of')->filter(fn ($v) => is_string($v) && strlen($v) < 100)->all();
                DB::table('report_presets')->updateOrInsert(['user_id' => auth()->id(), 'kind' => $kind, 'name' => $name], ['filters' => json_encode($filters)]);
                Registry::audit('preset.save', ['kind' => $kind]);

                return redirect("/registry/$kind")->with('status', 'Saved filters.');
            }
            if (! $id && $r->input('action') === 'presentation') {
                \App\RegistryView::save($r, $kind);

                return redirect("/registry/$kind?unit=".$r->integer('unit'))->with('status', 'Report layout saved.');
            }
            if (! $id) {
                abort_if($kind === 'school', 404);
                $id = $e->register($kind, $r->integer('unit'), $r->all());
            } else {
                $p = $this->listing($kind, Request::create('/', 'GET', ['archived' => $r->boolean('archived')]))->where($kind === 'school' ? 'units.id' : 'p.id', $id)->lockForUpdate()->firstOrFail();
                $unit = $p->unit_id;
                $action = $r->input('action');
                abort_unless(is_string($action) && in_array($action, match ($kind) {
                    'school' => ['profile', 'class', 'offer', 'upload'],
                    'staff' => ['account', 'external', 'edit', 'appointment', 'secondary', 'transfer', 'qualification', 'verify', 'teaching', 'upload', 'archive', 'restore'],
                    'learner' => ['account', 'external', 'edit', 'transfer', 'guardian', 'placement', 'upload', 'archive', 'restore', 'status']
                }, true), 422);
                if ($kind !== 'school' && in_array($action, ['archive', 'restore', 'status'])) {
                    $e->allow("$kind.edit", $unit);
                    $e->allow($kind === 'staff' ? 'staff.post' : 'learner.enrol', $unit);
                    $r->validate(['reason' => 'required|string|max:150', 'effective' => 'required|date_format:Y-m-d|before_or_equal:today']);
                    $e->check($r->effective >= $p->starts && ! DB::table('movements')->where(['person_id' => $id, 'pending' => 1])->lockForUpdate()->first(), 'Check start date and pending transfers.');
                    $e->check(($action === 'restore') === (bool) $p->archived_at, 'Invalid archive transition.');
                    if ($action === 'status') {
                        abort_unless($kind === 'learner', 422);
                        \App\AcademicCalendar::assertDayWritable($r->effective, 'enrolment');
                        $state = $e->ref('enrolment', $r->input('enrolment'));
                        $e->check($state->code !== 'enrolment-dropped-out', 'Record a dropout under Promotion, where the reason is asked.');
                        $old = DB::table('enrolments')->find($p->history);
                        $e->check(! $old->closed_on || $r->effective >= $old->closed_on, 'Invalid re-enrolment date.');
                        DB::table('enrolments')->where('id', $p->history)->update(['enrolment' => $state->id, 'closed_on' => $state->eligible ? null : $r->effective]);
                        if (! $state->eligible) {
                            $placement = DB::table('placements')->where(['person_id' => $id, 'current' => 1])->lockForUpdate()->first();
                            if ($placement) {
                                $e->check($r->effective >= $placement->starts, 'Invalid closure date.');
                                DB::table('placements')->where('id', $placement->id)->update(['ends' => $r->effective, 'current' => null]);
                            }
                        }
                        \App\LearnerLogin::allow($p->user_id, (bool) $state->eligible);
                    } else {
                        $old = ['archived_at' => $p->archived_at];
                        DB::table('people')->where('id', $id)->update(['archived_at' => $action === 'archive' ? now() : null]);
                        if ($kind === 'learner' && $p->user_id) {
                            \App\LearnerLogin::allow($p->user_id, $action === 'restore' && ! DB::table('enrolments')->where('id', $p->history)->value('closed_on'));
                        } elseif ($p->user_id && $action === 'archive') {
                            abort_unless(app(Registry::class)->root(auth()->user(), 'access-manage'), 403);
                            DB::table('users')->where('id', $p->user_id)->update(['active' => false]);
                        }
                    }
                    DB::table('registry_changes')->insert(['person_id' => $id, 'officer' => auth()->id(), 'unit_id' => $unit, 'event' => $action, 'effective' => $r->effective, 'reason' => $r->reason, 'snapshot' => json_encode(['before' => $old, 'after' => $state->name ?? $action]), 'created_at' => now()]);
                    Registry::audit('registry.'.$action, compact('id', 'unit'));

                    return redirect("/registry/$kind")->with('status', 'Change recorded.');
                }
                abort_if($kind !== 'school' && $p->archived_at, 409);
                if ($action === 'external') {
                    $e->allow("$kind.private", $unit);
                    $e->allow("$kind.edit", $unit);
                    $r->validate(['reference' => 'required|string|max:80', 'issuer' => 'required|string|max:64']);
                    $issuer = $e->ref('issuer', $r->input('issuer'))->id;
                    $e->check(! DB::table('external_references')->where('issuer', $issuer)->where(fn ($q) => $q->where('reference', $r->reference)->orWhere('person_id', $id))->exists(), 'Reference or issuer already assigned.');
                    DB::table('external_references')->insert(['issuer' => $issuer, 'person_id' => $id, 'reference' => $r->reference]);
                } elseif ($action === 'account') {
                    \App\Impersonation::guard('account.change');
                    abort_unless($kind !== 'school' && app(Registry::class)->root(auth()->user(), 'access-manage'), 403);
                    $e->allow("$kind.private", $unit);
                    $r->validate(['operation' => 'required|in:create,activate,suspend']);
                    if ($r->operation === 'create') {
                        $e->check(! $p->user_id, 'An account already exists.');
                        $r->validate(['email' => 'required|email|max:254|unique:users,email']);
                        $user = new \App\Models\User;
                        $user->name = substr($p->name, 0, 120);
                        $user->email = $r->input('email');
                        $user->active = false;
                        $user->password = \Illuminate\Support\Str::random(60);
                        $user->save();
                        DB::table('people')->where('id', $id)->update(['user_id' => $user->id]);
                    } else {
                        abort_if($kind === 'learner', 422); // learners: /learners/logins
                        $user = \App\Models\User::lockForUpdate()->findOrFail($p->user_id);
                        abort_if($user->id === auth()->id(), 403);
                        $user->active = $r->operation === 'activate';
                        $user->password = \Illuminate\Support\Str::random(60);
                        $user->save();
                        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
                        if ($user->active) {
                            $token = \Illuminate\Support\Facades\Password::createToken($user);
                            $user->sendPasswordResetNotification($token);
                        }
                    }
                    Registry::audit('account.'.$r->operation, ['person' => $id, 'user' => $user->id]);
                } elseif ($action === 'upload') {
                    $e->allow($kind === 'school' ? 'school.edit' : "$kind.private", $unit);
                    $e->allow("$kind.edit", $unit);
                    $r->validate(['file' => 'required|file|max:2048|mimes:jpg,jpeg,png|dimensions:max_width=2400,max_height=2400']);
                    $doc = $e->ref('document', $r->input('document'));
                    $image = @imagecreatefromstring($r->file('file')->get());
                    abort_unless($image, 422);
                    ob_start();
                    $ok = imagejpeg($image, null, 88);
                    $bytes = ob_get_clean();
                    abort_unless($ok && $bytes, 422);
                    $key = (string) \Illuminate\Support\Str::uuid();
                    $links = [];
                    if ($kind !== 'school' && $r->filled('evidence')) {
                        $r->validate(['evidence' => 'required|regex:/^(qualification|appointment|movement)-[0-9]+$/D']);
                        [$target,$targetId] = explode('-', $r->input('evidence'));
                        $linked = DB::table($target.'s')->where('person_id', $id)->find($targetId);
                        abort_unless($linked && match ($target) {
                            'movement' => in_array($unit, [$linked->source, $linked->destination]),'appointment' => $linked->unit_id === $unit,default => true
                        }, 403);
                        $links[$target.'_id'] = $targetId;
                    }
                    DB::table('registry_files')->insert($links + ['id' => $key, 'unit_id' => $unit, 'person_id' => $kind === 'school' ? null : $id, 'document' => $doc->id, 'created_at' => now()]);
                    abort_unless(\App\Images::put("registry/$key.jpg", $bytes), 500);
                } elseif ($kind === 'school') {
                    if ($action === 'offer') {
                        $e->allow('academic.manage', $unit);
                        $d = $e->data('teaching', $r->all());
                        $class = isset($d['subject']) ? DB::table('class_groups')->where('unit_id', $unit)->find($d['class_id']) : null;
                        $e->check((bool) $class, 'Choose a local class and subject.');
                        \App\ClassSubjects::apply([[$unit, (int) $class->level]], [(int) $d['subject']]);
                    } elseif ($action === 'class') {
                        $e->allow('academic.manage', $unit);
                        $d = $e->data('class', $r->all()) + ['unit_id' => $unit];
                        $e->check(\App\Standards::levelAllowed($unit, (int) $d['level']), 'This class level is not offered by the school type.');
                        $e->check(! DB::table('class_groups')->where(collect($d)->except('level')->all())->exists(), 'Class already exists.');
                        $class = (int) DB::table('class_groups')->insertGetId($d);
                        \App\ClassSubjects::inheritTeachers($class);
                        \App\ClassArms::adopt($class);
                    } else {
                        $e->allow('school.edit', $unit);
                        $d = $e->data('school', $r->all(), $unit);
                        $r->validate(['levels' => 'array', 'levels.*' => 'integer|distinct', 'classification_id' => 'required|integer|exists:classifications,id,active,1']);
                        if (isset($d['community'])) {
                            $e->check(DB::table('catalog')->find($d['community'])->parent_id == ($d['ward'] ?? null), 'Community must match ward.');
                        }
                        $key = ['unit_id' => $unit];
                        $before = DB::table('school_profiles')->where($key)->first();
                        $d['extra'] = json_encode(array_replace_recursive(json_decode($before->extra ?? '{}', true), json_decode($d['extra'], true)));
                        DB::table('school_changes')->insert(['unit_id' => $unit, 'classification_id' => DB::table('units')->lockForUpdate()->find($unit)->classification_id, 'operation' => $before?->operation, 'changed' => now()]);
                        DB::table('school_profiles')->updateOrInsert($key, $d);
                        DB::table('units')->where('id', $unit)->update(['classification_id' => $r->integer('classification_id')]);
                        DB::table('school_levels')->where($key)->delete();
                        foreach ($r->input('levels', []) as $level) {
                            $e->check(DB::table('catalog')->where(['type' => 'education', 'active' => 1])->find($level), 'Invalid level.');
                            DB::table('school_levels')->insert($key + ['education' => $level]);
                        }
                        Registry::audit('school.profile', compact('before', 'd', 'unit'));
                    }
                } elseif ($action === 'transfer') {
                    $e->allow($kind === 'staff' ? 'staff.post' : 'learner.transfer', $unit);
                    if ($kind === 'learner') {
                        $e->check(! DB::table('enrolments')->find($p->history)->closed_on, 'Re-enrol before transferring.');
                    }
                    $r->validate(['destination' => 'required|integer', 'effective' => 'required|date_format:Y-m-d']);
                    if ($kind === 'learner') {
                        \App\AcademicCalendar::assertDayWritable($r->input('effective'), 'enrolment');
                    }
                    $e->check($e->missing($kind, $unit, $id)->isEmpty(), 'Please supply required documents before requesting a transfer.');
                    $dest = $r->integer('destination');
                    $e->check($r->input('effective') >= $p->starts, 'Effective date precedes the current assignment.');
                    $e->check($unit !== $dest && DB::table('units')->where('active', 1)->when($kind === 'learner', fn ($b) => $b->where('kind', 'school'))->find($dest), 'Invalid destination.');
                    $e->check(! DB::table('movements')->where(['person_id' => $id, 'pending' => 1])->lockForUpdate()->first(), 'Pending transfer already exists.');
                    $policy = DB::table('catalog')->where(['code' => "$kind-transfer", 'type' => 'workflow', 'active' => 1])->first();
                    $movement = DB::table('movements')->insertGetId(['person_id' => $id, 'source' => $unit, 'destination' => $dest, 'effective' => $r->input('effective'), 'requested_by' => auth()->id(), 'reason' => $e->ref('reason', $r->input('reason'))->id, 'stage' => $policy?->eligible ? 'review' : 'approve', 'policy' => json_encode($policy), 'created_at' => now()]);
                    \App\Library::send('transfer.request', $unit, $movement);
                } elseif ($action === 'edit') {
                    $e->allow("$kind.edit", $unit);
                    $e->allow("$kind.private", $unit);
                    $d = $r->validate(['first_name' => 'required|string|max:100', 'surname' => 'required|string|max:100', 'middle_name' => 'nullable|string|max:100', 'emergency' => 'nullable|string|max:160'] + ($kind === 'staff' ? ['phone' => 'nullable|string|max:32', 'email' => 'nullable|email|max:150', 'address' => 'nullable|string|max:160'] : []));
                    $extra = json_decode($p->extra ?? '{}', true);
                    $changes = $e->data($kind, $r->all(), $unit, true);
                    $d['extra'] = json_encode(array_replace_recursive($extra, json_decode($changes['extra'], true)));
                    if ($kind === 'staff') {
                        $r->has('email') && \App\StaffEmail::own((int) $id, $d['email']);
                        unset($d['email']);
                    }
                    DB::table('people')->where('id', $id)->update($d + ['updated_at' => now()]);
                    if ($kind === 'learner' && $r->has('admission')) {
                        // The school's own number. It may be empty, and it is not the user ID.
                        $number = trim((string) $r->validate(['admission' => 'nullable|string|max:64'])['admission']) ?: null;
                        $e->check(! $number || ! DB::table('enrolments')->where(['unit_id' => $unit, 'admission' => $number])->where('id', '!=', $p->history)->exists(), 'Another learner of this school has that admission number.');
                        DB::table('enrolments')->where('id', $p->history)->update(['admission' => $number]);
                    }
                } elseif ($kind === 'staff') {
                    if ($action === 'secondary') {
                        $e->allow('staff.post', $unit);
                        $e->allow('staff.post', $r->integer('unit_id'));
                        $d = $r->validate(['unit_id' => 'required|integer', 'starts' => 'required|date_format:Y-m-d', 'ends' => 'required|date_format:Y-m-d|after:starts', 'reason' => 'required|string|max:150']);
                        $e->check($r->integer('unit_id') !== $unit && $d['starts'] >= $p->starts, 'Select a different unit and valid dates.');
                        $e->check(! DB::table('secondary_postings')->where(['person_id' => $id, 'unit_id' => $d['unit_id']])->where('starts', '<', $d['ends'])->where('ends', '>', $d['starts'])->exists(), 'Overlapping secondary posting.');
                        DB::table('secondary_postings')->insert($d + ['posting' => $e->ref('posting', $r->input('posting'))->id, 'person_id' => $id, 'officer' => auth()->id()]);
                    } elseif ($action === 'appointment') {
                        $r->validate(['reason' => 'required|string|max:160']);
                        $e->appoint($id, $unit, $e->data('appointment', $r->all()), $r->input('reason'));
                    } elseif ($action === 'verify') {
                        $e->allow('staff.appoint', $unit);
                        $e->allow('staff.private', $unit);
                        abort_unless(DB::table('qualifications')->where(['person_id' => $id, 'id' => $r->integer('award_id'), 'verified' => 0])->update(['verified' => 1, 'verified_by' => auth()->id(), 'verified_at' => now()]), 404);
                    } elseif ($action === 'teaching') {
                        $e->allow('academic.manage', $unit);
                        $d = $e->data('teaching', $r->all());
                        $class = DB::table('class_groups')->where('unit_id', $unit)->find($d['class_id']);
                        $e->check((bool) $class, 'Class outside posting.');
                        if (isset($d['subject'])) {
                            \App\ClassSubjects::apply([[$unit, (int) $class->level]], [(int) $d['subject']]);
                        }
                        $slot = $d['class_id'].'-'.($d['subject'] ?? 'teacher');
                        $e->check(! DB::table('teaching')->where('slot', $slot)->exists(), 'Slot already assigned.');
                        DB::table('teaching')->insert($d + ['slot' => $slot, 'person_id' => $id]);
                    } else {
                        $e->allow('staff.edit', $unit);
                        DB::table('qualifications')->insert($e->data('qualification', $r->all()) + ['person_id' => $id]);
                    }
                } elseif ($action === 'placement') {
                    $e->place($id, $unit, $p->history, $e->data('placement', $r->all()));
                } else {
                    $e->allow('learner.edit', $unit);
                    $e->allow('learner.private', $unit);
                    $d = $e->data('guardian', $r->all());
                    $key = ['unit_id' => $unit, 'name' => $d['name'], 'phone' => $d['phone']];
                    $gid = DB::table('guardians')->where($key)->value('id') ?? DB::table('guardians')->insertGetId($key);
                    if (! empty($d['primary_contact'])) {
                        DB::table('guardian_links')->where('person_id', $id)->update(['primary_contact' => null]);
                    }
                    DB::table('guardian_links')->updateOrInsert(['person_id' => $id, 'guardian_id' => $gid], ['relationship' => $d['relationship'], 'primary_contact' => ($d['primary_contact'] ?? false) ?: null]);
                }
                Registry::audit('registry.saved', compact('kind', 'id', 'action'));
            }

            return redirect("/registry/$kind/$id")->with('status', 'Record saved.');
        }, 5);
    }

    public function move(Request $r, int $id)
    {
        \App\Impersonation::guard('transfer.decide');
        $e = $this->e;

        return DB::transaction(function () use ($r, $id, $e) {
            $m = DB::table('movements')->where('pending', 1)->lockForUpdate()->find($id);
            abort_unless($m, 404);
            $kind = DB::table('people')->find($m->person_id)->kind;
            if ($m->stage === 'correct') {
                $e->allow($kind === 'staff' ? 'staff.post' : 'learner.transfer', $m->source);
                abort_unless($m->requested_by === auth()->id(), 403);
                $data = $r->validate(['stage' => 'required|in:correct', 'effective' => 'required|date_format:Y-m-d', 'comment' => 'required|string|max:160']);
                $stage = json_decode($m->policy)?->eligible ? 'review' : 'approve';
                DB::table('movements')->where('id', $id)->update(['stage' => $stage, 'effective' => $data['effective'], 'updated_at' => now()]);
                Registry::audit('transfer.corrected', ['id' => $id, 'old' => $m->effective, 'data' => $data]);

                return redirect("/registry/$kind")->with('status', 'Resubmitted for review.');
            }
            $ack = $m->stage === 'acknowledge';
            $right = $ack ? ($kind === 'staff' ? 'staff.post' : 'learner.transfer') : "$kind.approve";
            $e->allow($right, $m->destination);
            $policy = json_decode($m->policy);
            $key = match ($m->stage) {
                'review' => 'review_role','approve' => 'approval_role','acknowledge' => 'receipt_role'
            };
            if ($role = $policy->$key ?? null) {
                foreach ($ack ? [$m->destination] : [$m->source, $m->destination] as $unit) {
                    $cursor = DB::table('units')->find($unit);
                    $ancestors = [];
                    while ($cursor && $cursor->active) {
                        $ancestors[] = $cursor->id;
                        $cursor = $cursor->parent_id ? DB::table('units')->find($cursor->parent_id) : null;
                    }
                    abort_unless(DB::table('assignments')->where(['role_id' => $role, 'user_id' => auth()->id()])->whereNull('revoked_at')->whereIn('unit_id', $ancestors)->exists(), 403);
                }
            }
            if (! $ack) {
                $e->allow($right, $m->source);
                abort_if($m->requested_by === auth()->id(), 403);
            }
            $r->validate(['stage' => 'required|in:'.$m->stage, 'comment' => 'nullable|string|max:160|required_if:decision,reject,correct', 'decision' => 'required|in:advance,reject,correct']);
            $stage = $r->decision === 'reject' ? 'rejected' : match ($m->stage) {
                'review' => 'approve','approve' => 'acknowledge','acknowledge' => 'completed'
            };
            if ($r->decision === 'correct') {
                $stage = 'correct';
            }
            if ($stage === 'completed') {
                $t = $kind === 'staff' ? 'postings' : 'enrolments';
                $e->check(DB::table($t)->where(['person_id' => $m->person_id, 'unit_id' => $m->source, 'current' => 1])->lockForUpdate()->exists(), 'Source changed.');
                $d = ['starts' => $m->effective, 'reason' => DB::table('catalog')->find($m->reason)->name];
                if ($kind === 'staff') {
                    $d['posting'] = $e->ref('posting', $r->input('posting'))->id;
                } else {
                    // The user ID goes along. The admission number is the new school's own, and may be added later.
                    $d['admission'] = $r->validate(['admission' => 'nullable|string|max:64'])['admission'] ?? null;
                    $status = $e->ref('enrolment', $r->input('enrolment'));
                    $e->check($status->eligible, 'Receiving school must choose an active enrolment status.');
                    $d['enrolment'] = $status->id;
                    $e->check(! $d['admission'] || ! DB::table($t)->where(['unit_id' => $m->destination, 'admission' => $d['admission']])->exists(), 'Duplicate admission.');
                    $place = DB::table('placements')->where(['person_id' => $m->person_id, 'current' => 1])->lockForUpdate()->first();
                    if ($place) {
                        $e->check($place->starts <= $m->effective, 'Placement is more recent.');
                        DB::table('placements')->where('id', $place->id)->update(['current' => null, 'ends' => $m->effective]);
                    }
                }
                if ($kind === 'staff') {
                    $e->check(! DB::table('secondary_postings')->where(['person_id' => $m->person_id, 'unit_id' => $m->destination])->where('ends', '>', $m->effective)->exists(), 'Destination has a secondary posting.');
                    DB::table('teaching')->where('person_id', $m->person_id)->whereNull('ended')->whereIn('class_id', DB::table('class_groups')->where('unit_id', $m->source)->select('id'))->update(['ended' => $m->effective, 'slot' => null]);
                }
                if ($kind === 'learner') {
                    \App\AcademicCalendar::assertDayWritable($m->effective, 'enrolment');
                }
                $e->history($t, $m->person_id, $m->destination, $d);
                $userId = DB::table('people')->where('id', $m->person_id)->value('user_id');
                if ($userId) {
                    DB::table('assignments')->where(['unit_id' => $m->source, 'user_id' => $userId])->whereNull('revoked_at')->update(['revoked_at' => now()]);
                }
                $kind === 'learner' && \App\Transfers::carry((int) $m->person_id, (int) $m->destination);
            }
            DB::table('movements')->where('id', $id)->update(['stage' => $stage, 'pending' => in_array($stage, ['completed', 'rejected']) ? null : 1, 'updated_at' => now()]);
            if (in_array($stage, ['acknowledge', 'rejected', 'completed'])) {
                foreach ([$m->source, $m->destination] as $target) {
                    \App\Library::send('transfer.'.($stage === 'acknowledge' ? 'approved' : $stage), $target, $id);
                }
            }
            Registry::audit('transfer.'.$stage, ['id' => $id, 'comment' => $r->comment]);

            return redirect("/registry/$kind")->with('status', 'Transfer '.$stage);
        });
    }

    public function file(string $id)
    {
        $f = DB::table('registry_files')->find($id);
        abort_unless($f, 404);
        if ($f->person_id) {
            $p = \App\Models\Person::findOrFail($f->person_id);
            $this->e->allow("$p->kind.private", $f->unit_id);
            abort_unless($this->e->people($p->kind)->where('p.id', $p->id)->where('h.unit_id', $f->unit_id)->exists(), 403);
        } else {
            $this->e->allow('school.edit', $f->unit_id);
        }
        Registry::audit('registry.download', compact('id'));

        $bytes = \App\Images::get("registry/$id.jpg");
        abort_unless($bytes !== null, 404);

        return response($bytes, 200, ['Content-Type' => 'image/jpeg', 'Content-Disposition' => 'attachment; filename="record.jpg"', 'X-Content-Type-Options' => 'nosniff']);
    }
}
