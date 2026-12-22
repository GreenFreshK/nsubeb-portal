<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Library
{
    const EVENTS = ['transfer.request', 'transfer.approved', 'transfer.rejected', 'transfer.completed', 'appointment.expiry', 'import.complete', 'import.failed', 'results.released', 'lesson.returned', 'lesson.approved', 'course.approved', 'requisition.decided', 'store.low_stock', 'inspection.scheduled', 'inspection.action_due'];

    public static function render($body, $unit, $event = '', $ref = '')
    {
        $name = DB::table('units')->find($unit)->name;
        $brand = \App\Models\WebRevision::published()->whereHas('entry', fn ($q) => $q->where('type', 'branding'))->latest('id')->first()?->title ?? 'Nasarawa SUBEB';

        return $brand."\n".strtr($body, ['{unit}' => $name, '{date}' => today()->toDateString(), '{event}' => $event, '{reference}' => $ref]);
    }

    public static function document($v, $unit, $request = null)
    {
        $l = json_decode($v->layout ?? '{}', true);
        $lines = [self::render(($l['header'] ?? '')."\n".$v->body, $unit)];
        foreach ($l['fields'] ?? [] as $i => $f) {
            $rule = match ($f['type']) {
                'date' => 'date_format:Y-m-d','number' => 'numeric',default => 'string|max:200'
            };
            $value = '________';
            if ($request) {
                $data = $request->validate(["answer.$i" => ($f['required'] ? 'required' : 'nullable').'|'.$rule]);
                $value = $data['answer'][$i] ?? '';
            }
            if (($previous ?? null) !== $f['section']) {
                $lines[] = $f['section'];
            }
            $previous = $f['section'];
            $lines[] = $f['label'].($l['style'] === 'stacked' ? "\n" : '  ').$value;
        }
        $lines[] = $l['footer'] ?? '';

        return implode("\n", $lines);
    }

    private static function layout($r)
    {
        $d = $r->validate(['header' => 'nullable|string|max:120', 'footer' => 'nullable|string|max:120', 'style' => 'nullable|in:stacked,inline', 'fields' => 'nullable|array|max:30', 'fields.*.section' => 'nullable|string|max:70', 'fields.*.label' => 'nullable|string|max:80', 'fields.*.position' => 'nullable|integer|min:0|max:999', 'fields.*.type' => 'required|in:text,date,number', 'fields.*.required' => 'nullable|boolean']);
        $fields = [];
        foreach ($d['fields'] ?? [] as $f) {
            if (blank($f['label'] ?? null)) {
                continue;
            }
            $fields[] = collect($f)->only('label', 'section', 'type', 'position', 'required')->all() + ['section' => '', 'position' => 0, 'required' => false];
        }
        $d['fields'] = collect($fields)->sortBy('position')->values()->all();
        $d['style'] = $d['style'] ?? 'inline';

        return json_encode($d, JSON_THROW_ON_ERROR);
    }

    public static function live($unit)
    {
        $path = Scope::path($unit);

        return DB::table('print_versions')->whereIn('unit_id', $path)->where('state', 'published')->whereIn('category', DB::table('catalog as cat')->leftJoin('catalog as g', 'g.id', 'cat.parent_id')->where('cat.active', 1)->where(fn ($q) => $q->whereNull('cat.parent_id')->orWhere('g.active', 1))->select('cat.id'))->get()->sortBy(fn ($v) => array_search($v->unit_id, $path))->unique('code')->keyBy('id');
    }

    public static function send($event, $unit, $ref)
    {
        foreach (self::live($unit)->where('event', $event) as $v) {
            DB::table('inbox')->insertOrIgnore(['unit_id' => $unit, 'version_id' => $v->id, 'event_key' => $event.'-'.$ref, 'available' => now()->addMinutes($v->delay), 'body' => self::render($v->body, $unit, $event, (string) $ref)]);
        }
    }

    public function index(Request $r, Education $e)
    {
        $units = $e->units('directory-read')->orderBy('name')->get()->keyBy('id');
        $unit = $r->integer('unit') ?: Scope::home('directory-read');
        abort_unless($units->has($unit), 403);
        $manage = app(Registry::class)->root(auth()->user(), 'forms.manage');
        $live = self::live($unit);
        $versions = $manage ? DB::table('print_versions')->where('unit_id', $unit)->latest('id')->get() : collect();
        $muted = DB::table('muted_events')->where('user_id', auth()->id())->pluck('event');
        $roles = DB::table('assignments')->join('roles', 'roles.id', 'role_id')->where('roles.active', 1)->where('user_id', auth()->id())->whereNull('revoked_at')->whereIn('unit_id', Scope::path($unit))->pluck('role_id');
        $inbox = DB::table('inbox as i')->join('print_versions as v', 'v.id', 'i.version_id')->where('i.unit_id', $unit)->whereIn('v.role_id', $roles)->whereNotIn('v.event', $muted)->where('i.available', '<=', now())->select('v.title', 'i.body', 'i.available')->latest('i.id')->limit(50)->get();
        $issued = $manage ? DB::table('issued_forms')->where('unit_id', $unit)->latest('id')->limit(30)->get() : collect();

        return view('education.library', compact('units', 'unit', 'versions', 'live', 'inbox', 'issued', 'manage', 'muted'));
    }

    public function save(Request $r, Education $e)
    {
        $unit = $r->integer('unit');
        $e->allow('directory-read', $unit);

        return DB::transaction(function () use ($r, $e, $unit) {
            $action = $r->input('action');
            if ($action === 'preferences') {
                $r->validate(['mute' => 'array', 'mute.*' => [\Illuminate\Validation\Rule::in(self::EVENTS)]]);
                DB::table('muted_events')->where('user_id', auth()->id())->delete();
                foreach (array_unique($r->input('mute', [])) as $event) {
                    DB::table('muted_events')->insert(['user_id' => auth()->id(), 'event' => $event]);
                }
            } else {
                abort_unless(app(Registry::class)->root(auth()->user(), 'forms.manage'), 403);
                DB::table('units')->lockForUpdate()->find($unit);
                if ($action === 'draft') {
                    $d = $r->validate(['code' => 'required|alpha_dash:ascii|max:64', 'title' => 'required|string|max:120', 'body' => 'required|string|max:3000', 'category' => 'required|integer', 'event' => ['nullable', \Illuminate\Validation\Rule::in(self::EVENTS)], 'delay' => 'required|integer|min:0|max:43200', 'role_id' => 'nullable|integer|exists:roles,id,active,1']);
                    $event = $d['event'] ?? null;
                    $e->check(! $event || ! empty($d['role_id']), 'Select a recipient role.');
                    $e->check(DB::table('catalog')->where(['active' => 1, 'type' => $event ? 'notice_category' : 'template_category'])->find($d['category']), 'Choose a matching active category.');
                    $e->check(! preg_match('/[{}<>]/', str_replace(['{unit}', '{date}', '{event}', '{reference}'], '', $d['body'])), 'Only the listed tokens and plain text are supported.');
                    if (! $event) {
                        $d['layout'] = self::layout($r);
                    }
                    $id = DB::table('print_versions')->insertGetId($d + ['state' => 'draft', 'unit_id' => $unit, 'officer' => auth()->id(), 'created_at' => now()]);
                } else {
                    $id = $r->integer('id');
                    $v = DB::table('print_versions')->lockForUpdate()->find($id);
                    abort_unless($v, 404);
                    if ($action === 'copy') {
                        abort_unless($v->unit_id === $unit, 403);
                        $code = $r->validate(['code' => 'required|alpha_dash:ascii|max:64'])['code'];
                        $id = DB::table('print_versions')->insertGetId(['code' => $code, 'state' => 'draft', 'officer' => auth()->id(), 'created_at' => now()] + collect((array) $v)->only('title', 'unit_id', 'body', 'layout', 'category', 'event', 'role_id', 'delay')->all());
                    } elseif ($action === 'issue') {
                        abort_unless(! $v->event && self::live($unit)->has($v->id), 403);
                        DB::table('issued_forms')->insert(['version_id' => $id, 'unit_id' => $unit, 'officer' => auth()->id(), 'body' => self::document($v, $unit, $r), 'created_at' => now()]);
                    } else {
                        abort_unless($v->unit_id === $unit && in_array($action, ['publish', 'archive']), 403);
                        if ($action === 'publish') {
                            abort_unless($v->state === 'draft', 409);
                            abort_unless(DB::table('catalog')->where('active', 1)->find($v->category), 422);
                            DB::table('print_versions')->where(['unit_id' => $unit, 'code' => $v->code, 'state' => 'published'])->update(['state' => 'superseded']);
                        }
                        DB::table('print_versions')->where('id', $id)->update(['state' => $action === 'publish' ? 'published' : 'archived', 'updated_at' => now()]);
                    }
                }
            }
            Registry::audit('library.'.$action, ['unit' => $unit, 'version' => $id ?? null]);

            return redirect('/library?unit='.$unit)->with('status', 'Saved.');
        });
    }
}
