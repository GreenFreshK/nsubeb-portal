<?php

namespace App\Http;

use App\Models\WebRevision;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** The public website. Everything shown is a published entry of App\Publishing; a part without entries is left out. */
class Website
{
    /** Published entries. People, departments, figures and links keep the order of the editor, the rest is newest first. */
    private function live(array $types = [])
    {
        return WebRevision::published()->when($types, fn ($q) => $q->whereHas('entry', fn ($e) => $e->whereIn('type', $types)))
            ->when($types && ! array_diff($types, config('website.ordered')), fn ($q) => $q->orderBy(\App\Models\WebEntry::select('position')->whereColumn('web_entries.id', 'web_revisions.entry_id')))
            ->orderByDesc('featured')->orderByDesc('publish_at')->orderByDesc('id');
    }

    private function render($template, $data)
    {
        $global = collect(['branding', 'contact', 'service', 'navigation', 'social'])->mapWithKeys(fn ($type) => [$type => $this->live([$type])->get()])->filter(fn ($list) => $list->isNotEmpty());

        $pictures = $this->live(['picture'])->get()->filter(fn ($v) => $v->cover())->groupBy(fn ($v) => $v->options['place'] ?? 'page');
        // The header of a page: its own picture, or the one chosen for all pages.
        $headers = $pictures->get('page', collect());
        $key = $data['section'] ?? null;

        return view("site.$template", $data + ['pictures' => $pictures, 'illustrated' => \App\Models\WebMedia::where('rights', 'like', 'Illustration%')->whereHas('revisions', fn ($q) => $q->published())->exists(),
            'header' => ($key ? $headers->first(fn ($v) => ($v->options['page'] ?? null) === $key) : null) ?? $headers->first(fn ($v) => empty($v->options['page'])), 'global' => $global, 'brand' => $global->get('branding')?->first(), 'office' => $global->get('contact')?->first()]);
    }

    /** Leaders by group: the Board, and the management team. */
    private function leaders()
    {
        return $this->live(['leader'])->get()->groupBy(fn ($v) => $v->options['group'] ?? 'management');
    }

    /** Who leads each department: slug of the department => leader. */
    private function heads($leaders)
    {
        return $leaders->flatten(1)->filter(fn ($v) => $v->options['department'] ?? null)->keyBy(fn ($v) => $v->options['department']);
    }

    public function theme()
    {
        $options = $this->live(['branding'])->first()?->options ?? [];
        $css = '';
        foreach (['forest', 'gold'] as $key) {
            $value = $options[$key] ?? '';
            if (preg_match('/^#[a-f0-9]{6}$/iD', $value)) {
                $css .= "--$key:$value;";
            }
        }

        return response('body.hybrid{'.$css.'}')->header('Content-Type', 'text/css');
    }

    public function home()
    {
        $sets = [];
        foreach (['news' => 3, 'programmes' => 3, 'notices' => 3, 'publications' => 3, 'photos' => 4, 'hero' => 1, 'chairman' => 1, 'about' => 1, 'mandate' => 1, 'statistic' => 4, 'departments' => 40] as $key => $limit) {
            $sets[$key] = $this->live(config("website.groups.$key", [$key]))->limit($limit)->get();
        }
        $leaders = $this->leaders();

        return $this->render('home', ['title' => 'Home', 'sets' => $sets, 'hero' => $sets['hero']->first(), 'leaders' => $leaders, 'heads' => $this->heads($leaders)]);
    }

    public function page(Request $request, string $section)
    {
        $request->validate(['q' => 'nullable|string|max:100']);
        $term = trim((string) $request->query('q', ''));
        $list = $this->live(config("website.groups.$section", [$section]));
        if ($section === 'search') {
            $key = 'public-search:'.$request->ip();
            abort_if(RateLimiter::tooManyAttempts($key, 60), 429);
            RateLimiter::hit($key, 60);
            $list = $this->live(array_diff(array_keys(config('website.types')), ['navigation', 'social', 'branding', 'hero', 'picture']));
            if ($term === '') {
                $list->whereRaw('1=0');
            } else {
                $list->where(fn ($q) => $q->where('title', 'like', "%$term%")->orWhere('summary', 'like', "%$term%")->orWhere('body', 'like', "%$term%")->orWhere('category', 'like', "%$term%")->orWhere('options->role', 'like', "%$term%"));
            }
        }
        $people = in_array($section, ['leadership', 'departments', 'chairman'], true);
        $leaders = $people ? $this->leaders() : collect();

        return $this->render('page', ['title' => config("website.pages.$section"), 'section' => $section, 'term' => $term, 'items' => $list->simplePaginate($people ? 60 : 12)->withQueryString(), 'leaders' => $leaders, 'heads' => $this->heads($leaders),
            'chairman' => $section === 'leadership' ? $this->live(['chairman'])->first() : null]);
    }

    public function article(string $slug)
    {
        $v = $this->live()->whereHas('entry', fn ($q) => $q->where('slug', $slug))->firstOrFail();
        $type = $v->entry->type;
        $department = $type === 'leader' && ($v->options['department'] ?? null) ? $this->live(['department'])->whereHas('entry', fn ($q) => $q->where('slug', $v->options['department']))->first() : null;

        return $this->render('article', ['title' => $v->options['seo_title'] ?? $v->title, 'v' => $v, 'department' => $department, 'leaders' => $type === 'chairman' ? $this->leaders() : collect(), 'head' => $type === 'department' ? $this->heads($this->leaders())->get($slug) : null,
            'related' => $this->live([$type])->whereKeyNot($v->id)->limit($type === 'department' ? 12 : 3)->get()]);
    }

    public function sitemap()
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach (array_diff(['', ...array_keys(config('website.pages'))], ['search']) as $path) {
            $xml .= '<url><loc>'.e(url('/'.$path)).'</loc></url>';
        }
        foreach ($this->live(array_diff(array_keys(config('website.types')), ['navigation', 'social', 'branding', 'hero', 'picture']))->lazy(200) as $v) {
            $xml .= '<url><loc>'.e(url('/read/'.$v->entry->slug)).'</loc></url>';
        }

        return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml']);
    }
}
