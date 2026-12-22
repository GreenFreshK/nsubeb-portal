<?php

namespace App;

use Illuminate\Support\Facades\DB;

/**
 * Why learners drop out or repeat, /promotion-reasons (owner request, 19 December 2026). Headquarters keeps both lists and
 * schools only choose from them, so the figures can be compared. A reason is never deleted: one that is removed is no
 * longer offered, stays on the records that have it, and can be brought back.
 */
class PromotionReasons extends ChoiceLists
{
    // The outcome of a promotion decision => its list in the catalog.
    const LISTS = ['dropout' => 'dropout_reason', 'repeated' => 'repeat_reason'];

    const PAGE = '/promotion-reasons';

    const AUDIT = 'promotion.reason';

    /** The reasons on offer, "Not known" last. */
    public static function of(string $outcome, bool $active = true)
    {
        return DB::table('catalog')->where(['type' => self::LISTS[$outcome], 'active' => $active])->orderByRaw("code like '%-not-known'")->orderBy('position')->orderBy('id')->get(['id', 'code', 'name']);
    }

    public function index()
    {
        abort_unless(Ops::root('references.manage'), 403);
        $lists = collect(self::LISTS)->map(fn ($type, $outcome) => (object) ['active' => self::of($outcome), 'removed' => self::of($outcome, false)]);

        return view('promotion-reasons', ['lists' => $lists, 'used' => DB::table('promotions')->where('live', 1)->whereNotNull('reason_id')->groupBy('reason_id')->selectRaw('reason_id, count(*) as n')->pluck('n', 'reason_id')]);
    }
}
