<?php

namespace App\Http;

use App\Ops;
use App\Scope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Scoped module policies stored in scope_rules: effective-dated, inherited down the hierarchy and lockable at HQ.
class OperationsSettings
{
    public function __invoke(Request $r)
    {
        $rights = collect(Ops::POLICIES)->pluck(3)->unique();
        $units = $rights->flatMap(fn ($right) => Ops::units($right))->unique('id')->keyBy('id');
        abort_if($units->isEmpty(), 403);
        $unit = $r->integer('unit') ?: $units->keys()->first();
        abort_unless($units->has($unit), 403);
        if ($r->isMethod('post')) {
            $d = $r->validate(['policy' => 'required|string', 'amount' => 'nullable|integer', 'effective' => 'required|date_format:Y-m-d|after_or_equal:today', 'locked' => 'boolean', 'reset' => 'boolean']);
            DB::transaction(fn () => Ops::setPolicy($unit, $d['policy'], $r->boolean('reset') ? null : (isset($d['amount']) ? (int) $d['amount'] : null), $r->boolean('locked'), $d['effective']));

            return redirect("/operations/settings?unit=$unit")->with('status', 'Setting saved.');
        }
        $rows = collect(Ops::POLICIES)->map(function ($p, $key) use ($unit) {
            $current = Scope::resolve($unit, $key, null, $p[0]);

            return (object) ['key' => $key, 'label' => $p[4], 'min' => $p[1], 'max' => $p[2], 'right' => $p[3], 'value' => $current->amount,
                'source' => $current->unit_id ? DB::table('units')->where('id', $current->unit_id)->value('name') : 'System default', 'locked' => (bool) $current->locked,
                'editable' => Ops::can($p[3], $unit), 'history' => DB::table('scope_rules')->whereIn('unit_id', Scope::path($unit))->where('policy', $key)->orderByDesc('id')->limit(5)->get()];
        });

        return view('operations.settings', compact('units', 'unit', 'rows'));
    }
}
