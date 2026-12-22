<?php

namespace App\Http;

use App\Publishing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WebsiteAdmin
{
    public function __construct(private Publishing $cms) {}

    /** The editing page: every part of the website with what is on it now. */
    public function home()
    {
        $parts = [];
        foreach (config('website.sections') as $key => [, , , $types, $group]) {
            $list = collect($types)->flatMap(fn ($type) => in_array($type, config('website.ordered'), true) ? $this->cms->list($type, $group)
                : $this->cms->entries()->with('current.media')->where('type', $type)->where('state', '!=', 'archived')->latest('updated_at')->limit(8)->get());
            $offer = array_filter($types, fn ($type) => $this->cms->can('create') && $this->cms->may($type) && ! (in_array($type, config('website.single'), true) && $list->contains('type', $type)));
            $parts[$key] = ['list' => $list, 'offer' => array_values($offer)];
        }

        return view('cms.home', ['parts' => $parts, 'cms' => $this->cms, 'waiting' => $this->cms->entries()->where('state', 'submitted')->count()]);
    }

    public function officers(Request $r)
    {
        $this->cms->scope('settings');
        $r->validate(['two' => 'required|boolean']);
        \App\Ops::setPolicy(\App\Standards::hq(), 'website_two_officers', $r->boolean('two') ? 1 : 0, false, today()->toDateString());

        return redirect('/admin/website')->with('status', $r->boolean('two') ? 'A second officer now approves every change.' : 'An editor can now publish without a second officer.');
    }

    public function shift(Request $r, int $id)
    {
        $r->validate(['way' => 'required|in:up,down']);
        $this->cms->shift($id, $r->input('way') === 'up');

        return redirect(url()->previous('/admin/website').'#e'.$id);
    }

    public function index(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:120', 'type' => 'nullable|string', 'state' => 'nullable|string']);
        $entries = $this->cms->entries()->with('current')->when($r->type, fn ($q, $type) => $q->where('type', $type))->when($r->state, fn ($q, $state) => $q->where('state', $state))->when($r->q, fn ($q, $s) => $q->whereHas('current', fn ($v) => $v->where('title', 'like', "%$s%")))->orderByDesc('updated_at')->orderByDesc('id')->simplePaginate(15)->withQueryString();

        return view('cms.index', ['entries' => $entries, 'cms' => $this->cms]);
    }

    public function form(Request $r, ?int $id = null)
    {
        $this->cms->scope($id ? 'edit' : 'create');
        $entry = $id ? $this->cms->entries()->findOrFail($id) : null;
        $type = $entry?->type ?? $r->query('type', 'news');
        abort_unless(is_string($type) && isset(config('website.types')[$type]), 404);
        if ($permission = config('website.privileged')[$type] ?? null) {
            $this->cms->scope($permission);
        }

        $group = $entry ? ($entry->current->options['group'] ?? null) : $r->query('group');

        return view('cms.form', ['cms' => $this->cms, 'group' => is_string($group) ? $group : null, 'departments' => $type === 'leader' ? $this->cms->list('department') : collect(), 'entry' => $entry, 'type' => $type, 'v' => $entry?->current, 'lgas' => DB::table('lgas')->orderBy('name')->get(), 'media' => $this->cms->media()->latest('id')->get(), 'categories' => $this->cms->entries()->join('web_revisions', 'web_entries.id', 'web_revisions.entry_id')->whereNotNull('category')->distinct()->pluck('category')]);
    }

    public function save(Request $r, ?int $id = null)
    {
        $this->cms->scope($id ? 'edit' : 'create');
        if ($id) {
            $r->merge(['type' => $this->cms->entries()->findOrFail($id)->type]);
        } elseif (! $r->filled('slug') && is_string($r->title)) {
            $r->merge(['slug' => Str::slug($r->title)]);
        }
        $data = $r->validate([
            'type' => ['required', Rule::in(array_keys(config('website.types')))],
            'slug' => $id ? 'exclude' : 'required|string|max:150|regex:/^[a-z0-9]+(-[a-z0-9]+)*$/|unique:web_entries,slug',
            'version' => $id ? 'required|integer' : 'exclude',
            'title' => 'required|string|max:180', 'summary' => 'nullable|string|max:800', 'body' => 'nullable|string|max:60000',
            'category' => 'nullable|string|max:80', 'byline' => 'nullable|string|max:120',
            'seo_title' => 'nullable|string|max:100', 'description' => 'nullable|string|max:250', 'publish_at' => 'nullable|date', 'featured' => 'nullable|boolean',
            'photo' => 'nullable|file|max:8192|mimes:jpg,jpeg,png,webp', 'no_photo' => 'nullable|boolean',
            'role' => 'exclude_unless:type,leader,chairman|required_if:type,leader,chairman|nullable|string|max:120',
            'group' => ['exclude_unless:type,leader', 'required_if:type,leader', 'nullable', Rule::in(array_keys(config('website.leaders')))],
            'department' => ['exclude_unless:type,leader', 'nullable', 'string', Rule::exists('web_entries', 'slug')->where('type', 'department')],
            'place' => ['exclude_unless:type,picture', 'required_if:type,picture', 'nullable', Rule::in(array_keys(config('website.places')))],
            'page' => ['exclude_unless:type,picture', 'nullable', Rule::in(array_keys(config('website.pages')))], 'photo_alt' => 'nullable|string|max:180',
            'icon' => ['exclude_unless:type,department,statistic', 'nullable', Rule::in(config('website.icons'))],
            'network' => ['exclude_unless:type,social', 'nullable', Rule::in(array_keys(config('website.networks')))],
            'address' => 'exclude_unless:type,contact|nullable|string|max:500', 'phone' => ['exclude_unless:type,contact', 'nullable', 'regex:/^[0-9+() ,-]{7,80}$/D'], 'email' => 'exclude_unless:type,contact|nullable|email|max:150',
            'assets' => 'sometimes|array|max:30', 'assets.*' => 'integer|distinct', 'cover' => 'nullable|integer',
            'lga_id' => 'nullable|integer|exists:lgas,id', 'location' => 'nullable|string|max:180', 'progress' => 'nullable|string|max:80', 'start' => 'nullable|date', 'finish' => 'nullable|date'.($r->filled('start') ? '|after_or_equal:start' : ''),
            'provider' => ['required_if:type,video', 'nullable', Rule::in(array_keys(config('website.video_hosts')))],
            'video_id' => 'required_if:type,video|nullable|alpha_dash:ascii|max:60',
            'forest' => 'exclude_unless:type,branding|nullable|regex:/^#[a-fA-F0-9]{6}$/D',
            'gold' => 'exclude_unless:type,branding|nullable|regex:/^#[a-fA-F0-9]{6}$/D',
            'footer' => 'exclude_unless:type,branding|nullable|string|max:500',
            'blocks' => 'exclude_unless:type,branding|array:'.implode(',', array_keys(config('website.blocks'))),
            'blocks.*' => 'nullable|integer|min:0|max:999',
            'position' => 'nullable|integer|min:0|max:999',
            'url' => 'exclude_unless:type,social,navigation,service|required_if:type,navigation|nullable|url:https|max:500',
            'value' => 'exclude_unless:type,statistic|required_if:type,statistic|nullable|numeric|min:0', 'source' => 'exclude_unless:type,statistic|required_if:type,statistic|nullable|string|max:190', 'as_of' => 'exclude_unless:type,statistic|required_if:type,statistic|nullable|date',
        ], ['role.required_if' => 'Write the position, like Director, Procurement.', 'phone.regex' => 'Write the phone number with digits only. Separate two numbers with a comma.', 'photo.max' => 'The picture is larger than 8 MB.', 'photo.uploaded' => 'The picture could not be uploaded. Try a smaller one.']);
        if ($data['type'] === 'picture' && ! $r->hasFile('photo') && empty($data['cover'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['photo' => 'Choose a picture.']);
        }
        if ($r->hasFile('photo')) {
            // Described by the name of the person or the page it belongs to.
            try {
                $data['cover'] = WebsiteMedia::keep($this->cms, $r->file('photo'), ['alt' => $data['photo_alt'] ?? $data['title'], 'caption' => null, 'rights' => 'Uploaded for the website by '.auth()->user()->name])->id;
            } catch (\Illuminate\Validation\ValidationException $e) {
                throw \Illuminate\Validation\ValidationException::withMessages(['photo' => $e->getMessage()]);
            }
        } elseif ($r->boolean('no_photo')) {
            unset($data['cover']);
        }
        $entry = $this->cms->save(collect($data)->except('photo', 'photo_alt', 'no_photo')->all(), $id);
        if ($r->input('then') === 'publish' && $this->cms->release($entry->id)) {
            return redirect('/admin/website#e'.$entry->id)->with('status', $entry->current()->value('title').' is now on the website.');
        }

        return redirect('/admin/website/'.$entry->id)->with('status', $r->input('then') === 'publish' ? 'Saved. Submit it, so a second officer can approve it.' : 'Draft saved.');
    }

    public function show(int $id)
    {
        $entry = $this->cms->entries()->findOrFail($id);

        return view('cms.show', ['entry' => $entry, 'v' => $entry->current, 'cms' => $this->cms, 'feedback' => DB::table('audit_events')->whereIn('action', ['cms.return', 'cms.unpublish'])->where('details->entry', $entry->id)->latest('id')->value('details'), 'history' => $entry->revisions()->orderByDesc('number')->simplePaginate(10)]);
    }

    public function change(Request $r, int $id, string $action)
    {
        $r->validate(['version' => 'required|integer', 'reason' => in_array($action, ['return', 'unpublish']) ? 'required|string|max:400' : 'nullable|string|max:400']);
        $this->cms->transition($id, $action, $r->integer('version'), $r->reason);

        return redirect('/admin/website/'.$id)->with('status', 'Workflow updated.');
    }
}
