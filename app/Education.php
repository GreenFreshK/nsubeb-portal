<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Education
{
    private bool $chunk = false;

    private array $memo = [];

    public function beginChunk()
    {
        $this->memo = [];
        $this->chunk = true;
    }

    public function units($right)
    {
        return app(Registry::class)->units(auth()->user(), $right);
    }

    public function allow($right, $unit)
    {
        if ($this->chunk && isset($this->memo["allow:$right:$unit"])) {
            return;
        }
        abort_unless($this->units($right)->where('units.id', $unit)->exists(), 403);
        if ($this->chunk) {
            $this->memo["allow:$right:$unit"] = true;
        }
    }

    public function check($ok, $message)
    {
        if (! $ok) {
            throw ValidationException::withMessages(['record' => $message]);
        }
    }

    public function ref($type, $code)
    {
        $key = 'ref:'.$type.':'.(is_scalar($code) ? $code : '');
        if ($this->chunk && isset($this->memo[$key])) {
            return $this->memo[$key];
        }
        $row = DB::table('catalog')->whereIn('type', explode('|', $type))->where('active', 1)->where('code', $code)->sharedLock()->first();
        $this->check($row, "Select an active $type.");

        if ($this->chunk) {
            $this->memo[$key] = $row;
        }

        return $row;
    }

    public function configure($r)
    {
        $type = $r->input('type');
        $right = (str_ends_with((string) $type, '_field') || $type === 'document') ? 'forms.manage' : ($type === 'workflow' ? 'workflow.manage' : 'references.manage');
        abort_unless(app(Registry::class)->root(auth()->user(), $right), 403);
        $table = $type === 'classification' ? 'classifications' : 'catalog';
        $d = $r->validate(['type' => ['required', \Illuminate\Validation\Rule::in(array_merge(array_keys(config('education.references')), ['classification', 'workflow']))], 'code' => 'required|regex:/^[a-z][a-z0-9_-]{1,60}$/D', 'name' => 'required|string|max:120', 'position' => 'required|integer|min:0|max:9999', 'active' => 'required|boolean', 'parent_id' => 'nullable|integer', 'eligible' => 'boolean', 'mandatory' => 'boolean', 'format' => 'nullable|in:text,long,date,number,single,multiple,boolean', 'days' => 'nullable|integer|min:1|max:36500', 'starts' => 'nullable|date_format:Y-m-d', 'ends' => 'nullable|date_format:Y-m-d|after_or_equal:starts']);
        $old = DB::table($table)->where('code', $d['code'])->lockForUpdate()->first();
        $this->check(! $old || ($r->integer('id') === $old->id && ($old->type ?? $type) === $type), 'Code already registered.');
        if ($r->filled('id')) {
            $this->check($old, 'Stable codes cannot change.');
        }
        if ($table === 'classifications') {
            $d = collect($d)->only('name', 'code', 'position', 'active')->all();
        } else {
            if ($type === 'progression') {
                $d += $r->validate(['target_id' => 'required|integer|exists:catalog,id,type,level,active,1']);
            }
            if ($type === 'session' && ($d['eligible'] ?? false)) {
                $this->check($d['active'], 'Current session must be active.');
                $current = DB::table('catalog')->where(['type' => 'session', 'eligible' => 1])->lockForUpdate()->get();
                DB::table('catalog')->where('type', 'session')->update(['eligible' => 0]);
                Registry::audit('session.switch', ['previous' => $current->pluck('code'), 'next' => $d['code']]);
            }
            if (in_array($type, ['term', 'week', 'session']) && $old && $old->starts) {
                $this->check(($d['starts'] ?? null) === $old->starts && ($d['ends'] ?? null) === $old->ends && ($d['parent_id'] ?? null) == $old->parent_id, 'Archive and create a new calendar version to change the dates or parent.');
            }
            $parents = ['template_category' => ['template_group'], 'notice_category' => ['notice_group'], 'progression' => ['level'], 'category' => ['group', 'category'], 'level' => ['education'], 'term' => ['session'], 'week' => ['term'], 'community' => ['ward'], 'subject' => ['subject_group'], 'org' => ['org'], 'behaviour' => ['behaviour_domain'], 'library_category' => ['library_category'], 'inventory_category' => ['inventory_category']];
            if (in_array($type, ['category', 'level', 'term', 'week', 'progression', 'behaviour'])) {
                $this->check(! empty($d['parent_id']), 'Parent required.');
            }
            if ($id = $d['parent_id'] ?? null) {
                $seen = [$old?->id];
                $allowed = $parents[$type] ?? [];
                while ($id) {
                    $p = DB::table('catalog')->lockForUpdate()->find($id);
                    $this->check($p && $p->active && in_array($p->type, $allowed) && ! in_array($id, $seen), 'Invalid parent or cycle.');
                    if (in_array($type, ['term', 'week']) && $p->starts) {
                        $this->check(($d['starts'] ?? '') >= $p->starts && ($d['ends'] ?? '') <= $p->ends, 'Dates must be within the parent calendar.');
                    }
                    $seen[] = $id;
                    $id = $p->parent_id;
                    $allowed = $parents[$p->type] ?? [];
                }
            }
            if ($type === 'workflow') {
                $d += $r->validate(['review_role' => 'nullable|integer|exists:roles,id,active,1', 'approval_role' => 'nullable|integer|exists:roles,id,active,1', 'receipt_role' => 'nullable|integer|exists:roles,id,active,1']);
            }
            if ($type === 'workflow') {
                $this->check(in_array($d['code'], Ops::WORKFLOWS), 'Use one of: '.implode(', ', Ops::WORKFLOWS));
            }
            if (in_array($type, ['appointment', 'category'])) {
                $d += $r->validate(['document_id' => 'nullable|integer|exists:catalog,id,type,document,active,1']);
            }
            if ($type === 'document') {
                $d += $r->validate(['applies_to' => 'nullable|in:school,staff,learner']);
                $this->check(empty($d['mandatory']) || isset($d['applies_to']), 'Select the affected register.');
            }
            if (str_ends_with($type, '_field')) {
                $d += $r->validate(['confidential' => 'boolean', 'scope_id' => 'nullable|integer|exists:units,id,active,1', 'section' => 'nullable|string|max:100', 'help' => 'nullable|string|max:240', 'max_length' => 'nullable|integer|min:1|max:3000']);
                if (in_array($d['format'] ?? null, ['single', 'multiple'])) {
                    $options = array_values(array_unique(array_filter(array_map('trim', explode(',', $r->validate(['choices' => 'required|string|max:1000'])['choices'])), 'strlen')));
                    $this->check(count($options) > 0 && ! str_contains(implode('', $options), '|'), 'Use comma-separated choices without vertical bars.');
                    $d['choices'] = json_encode($options);
                }
            }
            if (str_ends_with($type, '_field')) {
                $this->check(! empty($d['format']) && (! $old || $old->format === $d['format']), 'Select a field type. Existing field types are immutable.');
            }
        }
        DB::table($table)->updateOrInsert(['code' => $d['code']], $d);
        if ($table === 'catalog') {
            $current = DB::table('catalog')->where('code', $d['code'])->first();
            DB::table('definition_versions')->insert(['field_id' => $current->id, 'definition' => json_encode($current), 'officer' => auth()->id(), 'created_at' => now()]);
        }
        Registry::audit('education.config', ['before' => $old, 'after' => $d]);
    }

    public function missing($kind, $unit, $person = null)
    {
        $docs = DB::table('catalog')->where(['type' => 'document', 'active' => 1]);
        $conditional = [];
        if ($kind === 'staff') {
            $a = DB::table('appointments')->where(['person_id' => $person, 'current' => 1])->first();
            if ($a) {
                $conditional = DB::table('catalog')->whereIn('id', [$a->category, $a->appointment])->whereNotNull('document_id')->pluck('document_id')->all();
            }
        }

        return $docs->where(fn ($q) => $q->where(['applies_to' => $kind, 'mandatory' => 1])->orWhereIn('id', $conditional))
            ->whereNotIn('id', DB::table('registry_files')->where('unit_id', $unit)->where('person_id', $person)->select('document'))->pluck('name');
    }

    public function fields($kind, $unit = null)
    {
        $cacheKey = "fields:$kind:$unit";
        if ($this->chunk && isset($this->memo[$cacheKey])) {
            return $this->memo[$cacheKey];
        }
        $a = match ($kind) {
            'school' => ['ownership' => '@ownership', 'operation' => '@operation', 'ward' => '@ward', 'community' => '@community', 'address' => 'string|max:160', 'head' => 'string|max:120', 'phone' => 'string|max:32', 'email' => 'email|max:150', 'registration' => 'string|max:150', 'established' => 'integer|min:1700|max:'.date('Y'), 'latitude' => 'numeric|between:-90,90', 'longitude' => 'numeric|between:-180,180'],
            'class' => ['name' => '!string|max:64', 'session' => '!@session', 'level' => '!@level'],
            'guardian' => ['name' => '!string|max:120', 'phone' => '!regex:/^[0-9+]{7,25}$/', 'relationship' => '!@relationship', 'primary_contact' => 'boolean'],
            'qualification' => ['award' => '!@qualification|professional', 'institution' => '!string|max:150', 'course' => '!string|max:150', 'year' => '!integer|min:1900|max:'.date('Y')],
            'placement' => ['progression' => '@progression', 'class_id' => '!integer', 'starts' => '!date_format:Y-m-d', 'reason' => '!string|max:150'],
            'teaching' => ['class_id' => '!integer', 'subject' => '@subject'],
            'appointment' => ['category' => '!@category', 'work' => '!@work', 'designation' => '!@designation', 'employment' => '!@employment', 'appointment' => '!@appointment', 'appointed' => '!date_format:Y-m-d', 'starts' => '!date_format:Y-m-d|after_or_equal:appointed', 'expires' => 'date_format:Y-m-d|after:starts'],
            'staff','learner' => ['first_name' => '!string|max:100', 'middle_name' => 'string|max:100', 'surname' => '!string|max:100', 'gender' => '!@gender', 'birth' => ($kind === 'staff' ? '!' : '').'date_format:Y-m-d|before:today', 'emergency' => 'string|max:160'] + ($kind === 'staff' ? ['official' => 'string|max:64|unique:people,official', 'phone' => 'string|max:32', 'email' => 'email|max:150', 'origin' => 'string|max:160', 'address' => 'string|max:160', 'posting' => '!@posting'] + $this->fields('appointment') : ['previous_school' => 'string|max:150', 'starts' => '!date_format:Y-m-d', 'admission' => 'string|max:64', 'enrolment' => '!@enrolment', 'class_id' => 'integer', 'religion' => '@religion']),
        };
        foreach (DB::table('catalog')->where(['type' => $kind.'_field', 'active' => 1])->orderBy('position')->get() as $f) {
            if ($unit && $f->scope_id && ! in_array($f->scope_id, Scope::path($unit))) {
                continue;
            }
            $a['x_'.$f->code] = ($f->mandatory ? '!' : '').match ($f->format) {
                'number' => 'numeric','date' => 'date_format:Y-m-d','boolean' => 'boolean','long' => 'string|max:'.($f->max_length ?: 3000),'multiple','single' => 'string|max:1000',default => 'string|max:'.($f->max_length ?: 160)
            };
        }

        if ($this->chunk) {
            $this->memo[$cacheKey] = $a;
        }

        return $a;
    }

    /** $basic leaves out the configured extra fields, even required ones: bulk admission collects them later. */
    public function data($kind, $input, $unit = null, $onlyExtra = false, $basic = false)
    {
        $rules = $refs = [];
        foreach ($this->fields($kind, $unit) + ($basic && $kind === 'staff' ? ['religion' => '@religion'] : []) as $k => $v) {
            if ($basic && str_starts_with($k, 'x_')) {
                continue;
            }
            // Staff added from a list: these are filled in on their record later.
            if ($basic && $kind === 'staff' && in_array($k, ['designation', 'appointed', 'starts'], true)) {
                $v = $k === 'starts' ? '!date_format:Y-m-d' : ltrim($v, '!');
            }
            if ($onlyExtra && ! str_starts_with($k, 'x_')) {
                continue;
            }
            if (str_starts_with($k, 'x_') && isset($input[$k])) {
                $f = DB::table('catalog')->where('code', substr($k, 2))->first();
                if (in_array($f->format, ['single', 'multiple'])) {
                    $vals = is_array($input[$k]) ? $input[$k] : explode('|', (string) $input[$k]);
                    $this->check(($f->format === 'multiple' || count($vals) === 1) && collect($vals)->every(fn ($x) => is_string($x) && in_array($x, json_decode($f->choices, true), true)), 'Invalid selection for '.$f->name);
                    $input[$k] = implode('|', array_unique($vals));
                }
            }

            $rule = ltrim($v, '!');
            if (str_starts_with($rule, '@')) {
                $refs[$k] = substr($rule, 1);
                $rule = 'string|max:64';
            }
            $rules[$k] = (str_starts_with($v, '!') ? 'required' : 'nullable').'|'.$rule;
        }
        $d = validator($input, $rules)->validate();
        foreach ($refs as $k => $type) {
            if (isset($d[$k])) {
                $d[$k] = $this->ref($type, $d[$k])->id;
            }
        }
        if (in_array($kind, ['staff', 'learner', 'school'])) {
            $extra = [];
            foreach ($d as $k => $v) {
                if (str_starts_with($k, 'x_')) {
                    $extra[$k] = $v;
                    $def = DB::table('catalog')->where('code', substr($k, 2))->first();
                    $extra['_versions'][$k] = ['name' => $def->name, 'private' => (bool) $def->confidential, 'id' => DB::table('definition_versions')->where('field_id', $def->id)->max('id')];
                    unset($d[$k]);
                }
            }
            $d['extra'] = json_encode($extra);
        }

        return $d;
    }

    public function people($kind, $right = 'view', $archived = false, $day = null)
    {
        $table = $kind === 'staff' ? 'postings' : 'enrolments';

        $source = "$table as h";
        if ($day && $kind === 'learner') {
            $effective = DB::table('enrolments as en')->select('en.id', 'en.person_id', 'en.unit_id', 'en.starts', 'en.ends', 'en.admission')->selectRaw("coalesce((select cast(json_value(rc.snapshot,'$.before.enrolment') as unsigned) from registry_changes rc where rc.person_id=en.person_id and rc.unit_id=en.unit_id and rc.event='status' and rc.effective>? and (en.ends is null or rc.effective<=en.ends) order by rc.effective,rc.id limit 1),en.enrolment) as enrolment", [$day]);
            $source = DB::raw('('.$effective->toRawSql().') as h');
        }

        return DB::table('people as p')->join($source, 'h.person_id', 'p.id')->when($day, fn ($q) => History::at($q, 'h', $day), fn ($q) => $q->where('h.current', 1))->when($day, fn ($q) => $q->where(fn ($b) => $b->whereNull('p.archived_at')->orWhereDate('p.archived_at', '>', $day)))->when(! $day, fn ($q) => $q->when($archived, fn ($b) => $b->whereNotNull('p.archived_at'), fn ($b) => $b->whereNull('p.archived_at')))->where('p.kind', $kind)->whereIn('h.unit_id', $this->units("$kind.$right")->select('units.id'))->select('p.*', 'h.unit_id', 'h.starts', 'h.id as history');
    }

    public function history($table, $person, $unit, $d)
    {
        DB::table('people')->where('id', $person)->lockForUpdate()->firstOrFail();
        $old = DB::table($table)->where(['person_id' => $person, 'current' => 1])->first();
        if ($old) {
            $this->check($old->starts <= $d['starts'], 'Effective date precedes the current record.');
            DB::table($table)->where('id', $old->id)->update(['current' => null, 'ends' => $d['starts']]);
        }

        return $this->appendHistory($table, $person, $unit, $d, $old);
    }

    private function appendHistory($table, $person, $unit, $d, $old = null)
    {
        $this->check($d['starts'] <= today()->toDateString(), 'Future changes cannot be applied yet.');
        $id = DB::table($table)->insertGetId($d + ['person_id' => $person, 'unit_id' => $unit, 'officer' => auth()->id()]);
        Registry::audit('registry.'.$table, ['person' => $person, 'previous' => $old?->id, 'new' => $id]);

        return $id;
    }

    public function appoint($id, $unit, $d, $reason, $basic = false)
    {
        $this->allow($basic ? 'staff.onboard' : 'staff.appoint', $unit);
        $a = collect($d)->only(array_keys($this->fields('appointment')))->all();
        $snapshot = [];
        $days = [];
        foreach (['category', 'appointment', 'work', 'designation', 'employment'] as $key) {
            if ($basic && $key === 'designation' && empty($a[$key])) {
                $snapshot[$key] = 'Not set';

                continue;
            }
            $row = DB::table('catalog')->sharedLock()->find($a[$key]);
            $snapshot[$key] = $row->name;
            if (in_array($key, ['category', 'appointment']) && $row->days) {
                $days[] = $row->days;
            }
            if ($key === 'category') {
                while ($row->parent_id) {
                    $row = DB::table('catalog')->sharedLock()->find($row->parent_id);
                    $this->check($row->active, 'Archived group or category.');
                    $snapshot['parents'][] = $row->name;
                    if ($row->days) {
                        $days[] = $row->days;
                    }
                }
                $this->check($row->type === 'group', 'Category must belong to a group.');
                $a['group_id'] = $row->id;
            }
        }
        if ($days) {
            $this->check(! empty($a['expires']) && $a['expires'] <= \Carbon\Carbon::parse($a['starts'])->addDays(min($days))->toDateString(), 'Expiry required within '.min($days).' days.');
        }
        $this->history('appointments', $id, $unit, $a + ['snapshot' => json_encode($snapshot), 'reason' => $reason]);
    }

    public function register($kind, $unit, $input, $basic = false)
    {
        $this->allow($basic && $kind === 'staff' ? 'staff.onboard' : "$kind.create", $unit);
        $d = $this->data($kind, $input, $unit, false, $basic);
        $this->check(! isset($d['birth']) || $d['birth'] < $d['starts'], 'Birth must precede registration.');
        $person = collect($d)->only('first_name', 'middle_name', 'surname', 'birth', 'gender', 'religion', 'emergency', 'extra', 'official', 'phone', 'email', 'address', 'origin', 'previous_school')->all();
        $identifier = $kind === 'staff' ? StaffNumber::next((int) $unit, $d['starts']) : LearnerNumber::next((int) $unit, $d['starts']);
        $id = DB::table('people')->insertGetId($person + compact('identifier', 'kind') + ['created_at' => now(), 'updated_at' => now()]);
        if ($kind === 'staff') {
            StaffEmail::make($id);
            isset($person['email']) && StaffEmail::own($id, $person['email']);
            $basic || $this->allow('staff.post', $unit);
            $this->appoint($id, $unit, $d, null, $basic);
            $this->history('postings', $id, $unit, ['starts' => $d['starts'], 'posting' => $d['posting']]);
            // The old form on the registry page makes no login; the Staff logins page does, for those who need one.
            $basic && StaffLogin::open($id, (int) $unit);
        } else {
            $this->allow('learner.enrol', $unit);
            AcademicCalendar::assertDayWritable($d['starts'], 'enrolment');
            $school = fn () => DB::table('units')->where('kind', 'school')->sharedLock()->find($unit);
            $this->check($this->chunk ? ($this->memo["school:$unit"] ??= $school()) : $school(), 'School required.');
            $d['admission'] = ($d['admission'] ?? null) ?: null;
            $this->check(! $d['admission'] || ! DB::table('enrolments')->where(['unit_id' => $unit, 'admission' => $d['admission']])->exists(), 'Admission number already used.');
            $lookup = fn () => DB::table('catalog')->sharedLock()->find($d['enrolment'])->eligible;
            $active = $this->chunk ? ($this->memo['status:'.$d['enrolment']] ??= $lookup()) : $lookup();
            $enrol = $this->appendHistory('enrolments', $id, $unit, collect($d)->only('starts', 'enrolment', 'admission')->all() + ['closed_on' => $active ? null : $d['starts']]);
            LearnerLogin::open($id, (int) $unit, (bool) $active);
            if (isset($d['class_id'])) {
                $this->place($id, $unit, $enrol, ['starts' => $d['starts'], 'class_id' => $d['class_id']]);
            }
        }

        return $id;
    }

    public function place($id, $unit, $enrol, $d)
    {
        $this->allow('learner.enrol', $unit);
        AcademicCalendar::assertDayWritable($d['starts'], 'enrolment', (int) DB::table('class_groups')->where('id', $d['class_id'])->value('session') ?: null);
        $this->check(DB::table('class_groups')->where('unit_id', $unit)->find($d['class_id']) && DB::table('enrolments')->whereNull('closed_on')->where('starts', '<=', $d['starts'])->find($enrol), 'Invalid school class or date.');
        $class = DB::table('class_groups')->find($d['class_id']);
        $session = DB::table('catalog')->find($class->session);
        $level = DB::table('catalog')->find($class->level);
        $this->check($level->active && $session->active && (! $session->starts || ($session->starts <= $d['starts'] && $session->ends >= $d['starts'])), 'Inactive class level or date outside session.');
        $previous = DB::table('placements as p')->join('class_groups as c', 'p.class_id', 'c.id')->where(['p.person_id' => $id, 'p.current' => 1])->select('c.level', 'p.class_id', 'p.id')->first();
        if ($previous) {
            $this->check($previous->class_id !== $class->id, 'Already placed in this class.');
            $policies = DB::table('catalog')->where(['type' => 'progression', 'parent_id' => $previous->level, 'active' => 1]);
            if ($policies->exists() || isset($d['progression'])) {
                $this->check(isset($d['progression']) && $policies->where('target_id', $level->id)->find($d['progression']), 'Select a permitted progression for these levels.');
            }
        } else {
            $this->check(! isset($d['progression']), 'First placement cannot be a progression.');
        }
        $d['definition'] = json_encode(['class' => $class->name, 'session' => $session->name, 'level' => $level->name, 'policy' => isset($d['progression']) ? DB::table('catalog')->find($d['progression']) : null]);
        $new = $this->history('placements', $id, $unit, $d + ['enrolment_id' => $enrol]);
        $previous && Promotion::note((int) $id, (int) $unit, $previous, (int) $new);
    }
}
