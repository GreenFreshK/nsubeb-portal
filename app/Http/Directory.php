<?php

namespace App\Http;

use App\Registry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Directory
{
    public function __construct(private Registry $registry) {}

    public function index(Request $request)
    {
        $actor = $request->user();
        $scope = $this->registry->units($actor);
        // The KEMIS team has no directory; their home is the desk.
        if (! (clone $scope)->exists() && \App\Ops::can('support.answer')) {
            return redirect('/support');
        }
        abort_unless((clone $scope)->exists(), 403);
        $counts = (clone $scope)->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind');
        $units = $scope->orderBy('position')->orderBy('name')->simplePaginate(12);
        $manage = $this->registry->root($actor, 'access-manage');
        $parents = $this->registry->units($actor, 'structure-manage')->where('kind', '!=', 'school')->orderBy('name')->get();
        $lgas = DB::table('lgas')->orderBy('name')->get();
        $classes = DB::table('classifications')->where('active', 1)->orderBy('position')->get();

        return view('dashboard', compact('units', 'counts', 'parents', 'manage', 'lgas', 'classes'));
    }

    public function show(Request $request, int $id)
    {
        $scope = $this->registry->units($request->user());
        $unit = (clone $scope)->where('id', $id)->firstOrFail();
        $children = $scope->where('parent_id', $id)->orderBy('name')->simplePaginate(12);

        return view('unit', compact('unit', 'children'));
    }

    public function store(Request $request)
    {
        abort_unless($this->registry->units($request->user(), 'structure-manage')->exists(), 403);
        $data = $request->validate([
            'name' => 'required|string|max:120', 'code' => 'required|alpha_dash:ascii|max:32|unique:units',
            'subtype_id' => 'nullable|integer|exists:catalog,id,type,org,active,1', 'kind' => 'required|in:department,unit,lgea,school', 'parent_id' => 'required|integer',
            'lga_id' => 'exclude_unless:kind,school|required|integer|exists:lgas,id',
            'classification_id' => 'exclude_unless:kind,school|required|integer|exists:classifications,id,active,1',
        ]);
        $this->registry->create($request->user(), $data);

        return redirect('/dashboard')->with('status', 'Organisation registered.');
    }

    public function access(Request $request)
    {
        abort_unless($this->registry->root($request->user(), 'access-manage'), 403);
        $data = [];
        foreach (['roles', 'permissions', 'users', 'units'] as $table) {
            // Learners are left out: they get their one role when they are admitted.
            $data[$table] = DB::table($table)->select('id', 'name')->when($table === 'users', fn ($q) => $q->whereNotIn('id', DB::table('people')->where('kind', 'learner')->whereNotNull('user_id')->select('user_id')))->orderBy('name')->get();
        }
        $data['roleList'] = DB::table('roles')->orderBy('position')->orderBy('name')->get();
        $data['roles'] = $data['roleList']->where('active', 1);
        $data['grants'] = DB::table('assignments as a')->join('users as u', 'u.id', 'a.user_id')
            ->join('roles as r', 'r.id', 'a.role_id')->join('units as o', 'o.id', 'a.unit_id')
            ->whereNull('a.revoked_at')->whereNotIn('u.id', DB::table('people')->where('kind', 'learner')->whereNotNull('user_id')->select('user_id'))->select('u.name as person', 'r.name as role', 'o.name as scope')->orderBy('u.name')->simplePaginate(20);
        $data['rights'] = DB::table('permission_role')->get()->groupBy('role_id');

        return view('access', $data);
    }

    public function change(Request $request, string $type)
    {
        \App\Impersonation::guard('access.change');
        abort_unless($this->registry->root($request->user(), 'access-manage'), 403);
        if ($type === 'role' && $request->filled('id')) {
            $d = $request->validate(['id' => 'required|integer|exists:roles,id', 'name' => 'required|string|max:120', 'active' => 'required|boolean', 'position' => 'required|integer|min:0|max:9999']);
            DB::transaction(function () use ($d) {
                $old = DB::table('roles')->lockForUpdate()->find($d['id']);
                abort_if($old->code === 'platform-super-administrator', 403);
                if (! $d['active']) {
                    $assigned = DB::table('assignments')->where('role_id', $old->id)->whereNull('revoked_at')->exists();
                    $used = DB::table('catalog')->where('active', 1)->where(fn ($q) => $q->where('review_role', $old->id)->orWhere('approval_role', $old->id)->orWhere('receipt_role', $old->id))->exists();
                    $pending = DB::table('movements')->where('pending', 1)->where(fn ($q) => $q->where('policy->review_role', $old->id)->orWhere('policy->approval_role', $old->id)->orWhere('policy->receipt_role', $old->id))->exists();
                    app(\App\Education::class)->check(! $assigned && ! $used && ! $pending, 'Revoke assignments and finish dependent workflows before archival.');
                }
                DB::table('roles')->where('id', $old->id)->update(collect($d)->except('id')->all());
                Registry::audit('role.changed', ['before' => $old, 'after' => $d]);
            });

            return redirect('/access')->with('status', 'Role saved.');
        }
        if ($type === 'role') {
            $d = $request->validate(['code' => 'required|alpha_dash:ascii|max:64|unique:roles', 'name' => 'required|string|max:120']);
            DB::transaction(function () use ($d) {
                DB::table('roles')->insert($d);
                Registry::audit('role.created', $d);
            });

            return redirect('/access')->with('status', 'Created role with no permissions.');
        }
        $rules = ['operation' => 'required|in:grant,revoke', 'role_id' => 'required|integer|exists:roles,id'];
        $rules += $type === 'assignment'
            ? ['user_id' => 'required|integer|exists:users,id', 'unit_id' => 'required|integer|exists:units,id']
            : ['permission_id' => 'required|integer|exists:permissions,id'];
        $this->registry->access($request->user(), $request->validate($rules));

        return redirect('/access')->with('status', 'Access policy updated.');
    }
}
