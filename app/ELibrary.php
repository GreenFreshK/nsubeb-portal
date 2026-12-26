<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Phase 10 e-library (R06). Items are published by a second library officer, apply to the publishing unit and
 * every unit below, and are checked on every request for state, audience, scope, licence and expiry, so old links
 * stop working when an item is withdrawn or its licence ends. Read-only items are never offered as downloads.
 */
class ELibrary
{
    const TYPES = ['pdf' => ['application/pdf'], 'audio' => ['audio/mpeg', 'audio/ogg', 'audio/mp4', 'audio/x-m4a'], 'video' => ['video/mp4', 'video/webm']];

    const FORMATS = ['text' => ['Read here', 'book-open'], 'pdf' => ['PDF book', 'file-text'], 'audio' => ['Audio', 'play'], 'video' => ['Video', 'video']];

    const STATES = ['draft' => ['Waiting for approval', 'warning'], 'published' => ['Published', 'success'], 'withdrawn' => ['Withdrawn', null]];

    const EXT = ['pdf' => 'pdf', 'mp3' => 'audio', 'ogg' => 'audio', 'm4a' => 'audio', 'mp4' => 'video', 'webm' => 'video'];

    public function __construct(private Education $e) {}

    /** Publishing units whose items the user may read: their library.read units and all ancestors of those units. */
    public static function reachable(): array
    {
        $ids = [];
        foreach (app(Education::class)->units('library.read')->pluck('id') as $u) {
            $ids[$u] = true;
        }
        // A role at a retired office must not lock the person out of the rest.
        $direct = DB::table('assignments as a')->join('units as n', fn ($j) => $j->on('n.id', 'a.unit_id')->where('n.active', 1))->join('permission_role as pr', 'pr.role_id', 'a.role_id')->join('permissions as p', 'p.id', 'pr.permission_id')
            ->where(['a.user_id' => auth()->id(), 'p.code' => 'library.read'])->whereNull('a.revoked_at')->pluck('a.unit_id');
        foreach ($direct as $u) {
            foreach (Scope::path($u) as $ancestor) {
                $ids[$ancestor] = true;
            }
        }

        return array_keys($ids);
    }

    public static function audience(): string
    {
        $me = Ops::me();

        return $me && $me->kind === 'learner' ? 'learner' : 'staff';
    }

    /** Items the current user may open now. */
    public static function readable()
    {
        return DB::table('library_items as i')->join('catalog as c', 'c.id', 'i.category')->where('i.state', 'published')->whereIn('i.unit_id', self::reachable())
            ->whereIn('i.audience', ['all', self::audience()])->where(fn ($q) => $q->whereNull('i.licence_expires')->orWhere('i.licence_expires', '>=', today()))
            ->select('i.*', 'c.name as category_name');
    }

    private static function refs(string $type)
    {
        return DB::table('catalog')->where(['type' => $type, 'active' => 1])->orderBy('position')->orderBy('name')->get();
    }

    /** The class level of a learner, so that books for their own class come first. */
    private static function myLevel(): ?int
    {
        $me = Ops::me();

        return $me && $me->kind === 'learner' ? DB::table('placements as p')->join('class_groups as c', 'c.id', 'p.class_id')->where(['p.person_id' => $me->id, 'p.current' => 1])->value('c.level') : null;
    }

    /** Books for one class level first, then books for everybody, then the rest. */
    public static function shelf(?int $level = null)
    {
        $q = self::readable()->leftJoin('catalog as s', 's.id', 'i.subject')->leftJoin('catalog as l', 'l.id', 'i.level')->addSelect('s.name as subject_name', 'l.name as level_name');

        return ($level ? $q->orderByRaw('case when i.level = ? then 0 when i.level is null then 1 else 2 end', [$level]) : $q)->orderBy('i.title')->orderBy('i.id');
    }

    public function index(Request $r)
    {
        $manages = Ops::can('library.manage');
        abort_if(! Ops::can('library.read') && ! $manages, 403);
        $f = $r->validate(['q' => 'nullable|string|max:100', 'category' => 'nullable|integer', 'subject' => 'nullable|integer', 'level' => 'nullable|integer', 'format' => 'nullable|in:text,pdf,audio,video', 'item' => 'nullable|integer']);
        if ($f['item'] ?? null) {
            return $this->show((int) $f['item']);
        }
        $q = self::shelf(self::myLevel());
        foreach (['category' => 'i.category', 'subject' => 'i.subject', 'level' => 'i.level', 'format' => 'i.format'] as $k => $col) {
            if ($f[$k] ?? null) {
                $q->where($col, $f[$k]);
            }
        }
        if (filled($f['q'] ?? null)) {
            $like = self::like($f['q']);
            $q->where(fn ($b) => $b->where('i.title', 'like', $like)->orWhere('i.creator', 'like', $like)->orWhere('i.description', 'like', $like));
        }
        $items = $q->simplePaginate(24)->withQueryString();
        $filtered = (bool) array_filter($f);
        $last = DB::table('library_access')->where(['user_id' => auth()->id(), 'action' => 'read'])->groupBy('item_id')->orderByRaw('max(id) desc')->limit(4)->pluck('item_id')->all();
        $recent = $filtered || ! $last ? collect() : self::shelf()->whereIn('i.id', $last)->get()->sortBy(fn ($i) => array_search($i->id, $last))->values();
        // Only choices that lead to a book are offered.
        $have = self::readable()->get();
        $only = fn (string $type, string $col) => self::refs($type)->whereIn('id', $have->pluck($col)->filter()->unique())->values();

        return view('library.index', compact('items', 'recent', 'manages', 'f', 'filtered') + ['categories' => $only('library_category', 'category'), 'subjects' => $only('subject', 'subject'), 'levels' => $only('level', 'level'), 'formats' => array_intersect_key(self::FORMATS, array_flip($have->pluck('format')->unique()->all()))]);
    }

    private static function like(string $words): string
    {
        return '%'.addcslashes($words, '%_\\').'%';
    }

    /** One book. Library officers also see drafts here, because nobody should approve what they cannot open. */
    public function show(int $id)
    {
        $item = self::shelf()->where('i.id', $id)->first();
        $preview = null;
        if (! $item) {
            $row = DB::table('library_items')->find($id);
            abort_unless($row && Ops::can('library.manage', $row->unit_id), 403);
            $preview = $row->state;
            $item = DB::table('library_items as i')->join('catalog as c', 'c.id', 'i.category')->leftJoin('catalog as s', 's.id', 'i.subject')->leftJoin('catalog as l', 'l.id', 'i.level')->where('i.id', $id)->first(['i.*', 'c.name as category_name', 's.name as subject_name', 'l.name as level_name']);
        } else {
            Offline::saving() || self::log($item->id, 'read');
        }
        $more = $preview ? collect() : self::shelf($item->level)->where('i.id', '<>', $id)->when($item->subject, fn ($q) => $q->where(fn ($w) => $w->where('i.subject', $item->subject)->orWhere('i.category', $item->category)), fn ($q) => $q->where('i.category', $item->category))->limit(4)->get();

        return view('library.show', compact('item', 'more', 'preview') + ['manages' => Ops::can('library.manage', $item->unit_id), 'mine' => (int) $item->author === (int) auth()->id()]);
    }

    /** Officers: what waits for approval, every item of their offices, and how often each is opened. */
    public function manage(Request $r)
    {
        $units = Ops::units('library.manage');
        abort_if($units->isEmpty(), 403);
        $f = $r->validate(['q' => 'nullable|string|max:100', 'state' => 'nullable|in:draft,published,withdrawn']);
        $base = fn () => DB::table('library_items as i')->join('catalog as c', 'c.id', 'i.category')->join('units as n', 'n.id', 'i.unit_id')->join('users as u', 'u.id', 'i.author')->leftJoin('catalog as l', 'l.id', 'i.level')
            ->whereIn('i.unit_id', $units->keys())->select('i.*', 'c.name as category_name', 'n.name as unit_name', 'u.name as by', 'l.name as level_name');
        $rows = $base()->when($f['state'] ?? null, fn ($q, $s) => $q->where('i.state', $s))->when($f['q'] ?? null, fn ($q, $t) => $q->where('i.title', 'like', self::like($t)))->orderByDesc('i.id')->simplePaginate(25)->withQueryString();
        $use = DB::table('library_access')->whereIn('item_id', $rows->pluck('id'))->groupBy('item_id')->selectRaw("item_id, sum(action='read') as opened, sum(action='download') as saved")->get()->keyBy('item_id');
        $count = DB::table('library_items')->whereIn('unit_id', $units->keys())->groupBy('state')->selectRaw('state, count(*) as n')->pluck('n', 'state');

        return view('library.manage', compact('rows', 'use', 'count', 'f') + ['waiting' => $base()->where('i.state', 'draft')->where('i.author', '<>', auth()->id())->orderBy('i.id')->limit(50)->get()]);
    }

    public function form(?int $id = null)
    {
        $units = Ops::units('library.manage');
        abort_if($units->isEmpty(), 403);
        $item = $id ? $this->draft($id) : null;

        return view('library.form', compact('units', 'item') + ['categories' => self::refs('library_category'), 'subjects' => self::refs('subject'), 'levels' => self::refs('level'), 'mb' => Ops::policy($item->unit_id ?? (int) $units->keys()->first(), 'library_upload_mb')]);
    }

    /** A draft may be changed only by the person who added it; a published item is withdrawn and added again. */
    private function draft(int $id): object
    {
        $item = DB::table('library_items')->find($id);
        abort_unless($item, 404);
        Ops::allow('library.manage', $item->unit_id);
        abort_unless($item->state === 'draft' && (int) $item->author === (int) auth()->id(), 403, 'Only the person who added a draft can change it.');

        return $item;
    }

    public static function log(int $item, string $action): void
    {
        DB::table('library_access')->insert(['item_id' => $item, 'user_id' => auth()->id(), 'action' => $action, 'created_at' => now()]);
    }

    public function save(Request $r)
    {
        $action = $r->validate(['action' => 'required|in:create,update,publish,withdraw'])['action'];

        return DB::transaction(function () use ($r, $action) {
            if (! in_array($action, ['create', 'update'], true)) {
                $item = DB::table('library_items')->lockForUpdate()->find($r->integer('item'));
                abort_unless($item, 404);
                Ops::allow('library.manage', $item->unit_id);
                if ($action === 'publish') {
                    \App\Impersonation::guard('library.publish');
                    $this->e->check($item->state === 'draft', 'Only drafts can be published.');
                    abort_if($item->author === auth()->id(), 403, 'A different library officer must approve and publish the item.');
                }
                $to = $action === 'publish' ? 'published' : 'withdrawn';
                DB::table('library_items')->where('id', $item->id)->update(['state' => $to, 'approved_by' => $action === 'publish' ? auth()->id() : $item->approved_by, 'updated_at' => now()]);
                Ops::step('library-item', $item->id, $item->state, $to, $r->input('comment'));

                return redirect('/elibrary/manage')->with('status', $to === 'published' ? "\"$item->title\" is published. Readers can open it now." : "\"$item->title\" is withdrawn. Readers can no longer open it.");
            }
            $old = $action === 'update' ? $this->draft($r->integer('item')) : null;
            $d = $r->validate(['unit' => 'required|integer', 'category' => 'required|integer|exists:catalog,id,type,library_category,active,1', 'subject' => 'nullable|integer|exists:catalog,id,type,subject',
                'level' => 'nullable|integer|exists:catalog,id,type,level', 'title' => 'required|string|max:200', 'creator' => 'nullable|string|max:160', 'description' => 'nullable|string|max:3000',
                'format' => 'required|in:text,pdf,audio,video', 'body' => 'nullable|required_if:format,text|string|max:200000', 'audience' => 'required|in:all,staff,learner', 'licence' => 'required|in:read,download',
                'licence_expires' => 'nullable|date_format:Y-m-d|after_or_equal:today']);
            Ops::allow('library.manage', $d['unit']);
            $d['offline'] = $r->boolean('offline') && in_array($d['format'], ['text', 'pdf'], true);
            $file = null;
            if ($d['format'] === 'text') {
                $d += ['mime' => null, 'size' => null];
            } elseif ($old && $old->format === $d['format'] && ! $r->hasFile('file')) {
                [$file, $d['body']] = [$old->file_id, null];
            } else {
                $d['body'] = null;
                $mb = Ops::policy($d['unit'], 'library_upload_mb');
                $upload = $r->validate(['file' => 'required|file|max:'.($mb * 1024)])['file'];
                $ext = strtolower($upload->getClientOriginalExtension());
                $mime = $upload->getMimeType();
                $this->e->check((self::EXT[$ext] ?? null) === $d['format'] && in_array($mime, self::TYPES[$d['format']], true), 'The file type does not match the selected format. Allowed: PDF, MP3, OGG, M4A, MP4 and WEBM.');
                $file = (string) Str::uuid();
                abort_unless(Images::put('library/'.$file, (string) file_get_contents($upload->getRealPath())), 500);
                $d += ['mime' => $mime, 'size' => $upload->getSize()];
            }
            if ($old) {
                DB::table('library_items')->where('id', $old->id)->update(collect($d)->except('unit')->all() + ['unit_id' => $d['unit'], 'file_id' => $file, 'updated_at' => now()]);
                // The earlier file of this draft is no longer used by anything.
                if ($old->file_id && $old->file_id !== $file) {
                    DB::afterCommit(fn () => Images::delete('library/'.$old->file_id));
                }
                Registry::audit('library.item.changed', ['item' => $old->id]);

                return redirect("/elibrary/$old->id")->with('status', 'Saved. Another library officer must approve it.');
            }
            $id = DB::table('library_items')->insertGetId(collect($d)->except('unit')->all() + ['unit_id' => $d['unit'], 'file_id' => $file, 'state' => 'draft', 'author' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
            Ops::step('library-item', $id, null, 'draft');

            return redirect("/elibrary/$id")->with('status', 'Saved as a draft. Another library officer must approve it.');
        });
    }

    /** Reads a PDF book inside the portal, also from a device without internet. */
    public function reader(int $id)
    {
        $item = self::readable()->where('i.id', $id)->where('i.format', 'pdf')->first();
        abort_unless($item, 404);

        return view('library.reader', ['item' => $item]);
    }

    /** Streams the file inline (read) or as an attachment (download, only for downloadable licences). Range requests are supported. */
    public function open(Request $r, int $id, string $mode)
    {
        $item = self::readable()->where('i.id', $id)->first();
        // An officer checks a draft before approving it. That is not counted as reading.
        $draft = $item || $mode !== 'read' ? null : DB::table('library_items')->where(['id' => $id, 'state' => 'draft'])->first();
        if ($draft && $draft->file_id && Ops::can('library.manage', $draft->unit_id)) {
            return $this->stream($draft, 'inline');
        }
        if (! $item || ! $item->file_id || ($mode === 'download' && $item->licence !== 'download')) {
            if ($item || DB::table('library_items')->where('id', $id)->exists()) {
                self::log($id, 'denied');
            }
            abort(403);
        }
        // A book leaves for a device only when a library officer allows it. Taking it is not counted as reading.
        abort_if(Offline::saving() && ! $item->offline, 403);
        self::log($item->id, Offline::saving() ? 'offline' : ($mode === 'download' ? 'download' : 'read'));

        return $this->stream($item, $mode === 'download' ? 'attachment' : 'inline');
    }

    private function stream(object $item, string $how)
    {
        $name = Str::slug($item->title).'.'.array_search($item->format, self::EXT);
        // The file is fetched from Cloudinary into a temporary copy, so the player can ask for parts of it (Range).
        $path = tempnam(sys_get_temp_dir(), 'lib');
        file_put_contents($path, (string) Images::get('library/'.$item->file_id));

        return response()->file($path, ['Content-Type' => $item->mime, 'Content-Disposition' => $how.'; filename="'.$name.'"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'])->deleteFileAfterSend(true);
    }
}
