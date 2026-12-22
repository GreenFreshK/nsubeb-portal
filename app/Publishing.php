<?php

namespace App;

use App\Models\WebEntry;
use App\Models\WebMedia;
use Illuminate\Support\Facades\DB;

class Publishing
{
    const FLOW = [
        'submit' => ['draft', 'submitted', 'submit'],
        'return' => ['submitted', 'draft', 'approve'],
        'approve' => ['submitted', 'approved', 'approve'],
        'publish' => ['approved', 'published', 'publish'],
        'unpublish' => ['published', 'withdrawn', 'unpublish'],
        'archive' => ['withdrawn', 'archived', 'archive'],
    ];

    public function __construct(private Registry $registry) {}

    /** Parts of the home page and their place. 0 hides a part. Until the editor sets an order, the figures are hidden. */
    public static function order(?array $saved): array
    {
        $all = array_keys(config('website.blocks'));

        return $saved ?? ['statistics' => 0] + array_combine($all, range(1, count($all)));
    }

    public function can($right): bool
    {
        return auth()->check() && $this->registry->root(auth()->user(), "cms.$right");
    }

    /** Whether a second officer must approve a change. Head office and KEMIS decide this on the editing page. */
    public function two(): bool
    {
        return Ops::policy(Standards::hq(), 'website_two_officers') === 1;
    }

    /** Whether the officer may also publish what he or she writes. */
    public function direct(): bool
    {
        return ! $this->two() && $this->can('submit') && $this->can('approve') && $this->can('publish');
    }

    /** The right an entry type needs beside the usual ones. */
    public function may(string $type): bool
    {
        $extra = config('website.privileged')[$type] ?? null;

        return ! $extra || $this->can($extra);
    }

    public function scope($right = 'view')
    {
        abort_unless($this->can('view') && $this->can($right), 403);

        return $this->registry->units(auth()->user(), "cms.$right")->where('kind', 'hq')->value('id');
    }

    public function entries()
    {
        return WebEntry::where('unit_id', $this->scope());
    }

    public function media()
    {
        return WebMedia::where('unit_id', $this->scope());
    }

    public function handle($request, $next)
    {
        $this->scope();

        return $next($request);
    }

    public function save(array $data, ?int $id)
    {
        return DB::transaction(function () use ($data, $id) {
            $unit = $this->scope($id ? 'edit' : 'create');
            if ($id) {
                $entry = $this->entries()->lockForUpdate()->findOrFail($id);
                abort_unless($entry->lock_version == (int) $data['version'], 409);
                abort_if(in_array($entry->state, ['submitted', 'approved']), 409);
            } else {
                $entry = new WebEntry(['type' => $data['type'], 'unit_id' => $unit, 'slug' => $data['slug'], 'sequence' => 0, 'lock_version' => 0, 'position' => 1 + (int) $this->entries()->where('type', $data['type'])->max('position')]);
            }
            if ($permission = config('website.privileged')[$entry->type] ?? null) {
                $this->scope($permission);
            }
            $ids = $data['assets'] ?? [];
            abort_unless($this->media()->whereIn('id', $ids)->count() === count($ids), 403);
            if (isset($data['cover'])) {
                abort_unless($this->media()->where('kind', 'image')->find($data['cover']), 403);
                $ids = array_unique([$data['cover'], ...$ids]);
            }
            if (isset($data['position'])) {
                $entry->position = (int) $data['position'];
            }
            $entry->state = 'draft';
            $entry->sequence++;
            $entry->lock_version++;
            $entry->save();
            $revision = $entry->revisions()->create(collect($data)->only(['title', 'summary', 'body', 'lga_id', 'category', 'publish_at'])->all() + [
                'number' => $entry->sequence, 'author_id' => auth()->id(), 'featured' => $data['featured'] ?? false,
                'options' => collect($data)->only(config('website.options'))->all(),
            ]);
            foreach (array_values($ids) as $order => $asset) {
                $revision->media()->attach($asset, ['position' => $order]);
            }
            Registry::audit('cms.saved', ['entry' => $entry->id, 'revision' => $revision->id]);

            return $entry;
        });
    }

    public function transition(int $id, string $action, int $version, ?string $reason)
    {
        \App\Impersonation::guard('website.transition');
        DB::transaction(function () use ($id, $action, $version, $reason) {
            [$from,$to,$right] = self::FLOW[$action] ?? abort(404);
            $this->scope($right);
            $entry = $this->entries()->lockForUpdate()->findOrFail($id);
            abort_unless($entry->lock_version === $version, 409);
            $revision = $entry->current;
            if ($action === 'unpublish') {
                abort_unless($entry->live, 409);
                $entry->live = null;
                if ($entry->state !== $from) {
                    $to = $entry->state;
                }
            } elseif ($action === 'archive') {
                abort_if($entry->live || ! in_array($entry->state, ['withdrawn', 'draft']), 409);
            } else {
                abort_unless($entry->state === $from, 409);
            }
            if (in_array($action, ['approve', 'publish']) && $this->two()) {
                abort_if($revision->author_id === auth()->id(), 403);
            }
            if ($action === 'publish') {
                if (! $revision->publish_at) {
                    $revision->update(['publish_at' => now()]);
                }
                $entry->live = $entry->sequence;
            }
            $entry->state = $to;
            $entry->lock_version++;
            $entry->save();
            Registry::audit("cms.$action", ['entry' => $id, 'revision' => $revision->id, 'reason' => $reason, 'state' => $to]);
        });
    }

    /** Submits, approves and publishes the latest version in one step. False when a second officer has to look first. */
    public function release(int $id): bool
    {
        if (! $this->direct()) {
            return false;
        }
        DB::transaction(function () use ($id) {
            foreach (['submit', 'approve', 'publish'] as $action) {
                $this->transition($id, $action, (int) $this->entries()->whereKey($id)->value('lock_version'), null);
            }
        });

        return true;
    }

    /** Entries of the same list, in their order. Leaders have one list for the Board and one for the management team. */
    public function list(string $type, ?string $group = null)
    {
        return $this->entries()->with('current.media')->where('type', $type)->where('state', '!=', 'archived')->orderBy('position')->orderBy('id')->get()
            ->filter(fn ($e) => $group === null || ($e->current->options['group'] ?? 'management') === $group)->values();
    }

    /** Moves an entry one place up or down. The order is not part of a version, so it shows at once. */
    public function shift(int $id, bool $up): void
    {
        \App\Impersonation::guard('website.transition');
        DB::transaction(function () use ($id, $up) {
            $this->scope('edit');
            $entry = $this->entries()->lockForUpdate()->findOrFail($id);
            abort_unless(in_array($entry->type, config('website.ordered'), true) && $this->may($entry->type), 403);
            $list = $this->list($entry->type, $entry->type === 'leader' ? ($entry->current->options['group'] ?? 'management') : null)->pluck('id')->all();
            $at = array_search($entry->id, $list);
            $to = $at + ($up ? -1 : 1);
            if (! isset($list[$to])) {
                return;
            }
            [$list[$at], $list[$to]] = [$list[$to], $list[$at]];
            foreach ($list as $i => $one) {
                WebEntry::whereKey($one)->update(['position' => $i + 1]);
            }
            Registry::audit('cms.ordered', ['entry' => $id, 'place' => $to + 1]);
        });
    }
}
