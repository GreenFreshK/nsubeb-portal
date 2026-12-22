<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebRevision extends Model
{
    protected $guarded = [];

    protected $casts = ['options' => 'array', 'publish_at' => 'datetime'];

    public function entry()
    {
        return $this->belongsTo(WebEntry::class);
    }

    public function media()
    {
        return $this->belongsToMany(WebMedia::class, 'web_links', 'revision_id', 'media_id')->orderByPivot('position');
    }

    public function scopePublished($query)
    {
        return $query->where('publish_at', '<=', now())->whereHas('entry', fn ($e) => $e->whereColumn('web_entries.live', 'web_revisions.number'))->with(['entry', 'media']);
    }

    public function cover()
    {
        return $this->media->firstWhere('kind', 'image');
    }

    /** The text as safe HTML, or only its first paragraphs. */
    public function html(?int $paragraphs = null)
    {
        $body = $this->body ?? '';
        if ($paragraphs) {
            $body = implode("\n\n", array_slice(preg_split('/\R\s*\R/', trim($body)), 0, $paragraphs));
        }
        $html = \Illuminate\Support\Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 20, 'renderer' => ['soft_break' => "<br>\n"]]);

        return preg_replace('~<img\b[^>]*>~i', '', $html);
    }

    /**
     * The text in parts, for a page that places them: the introduction first, with no title, then one part for each "## " heading.
     * A part made of a list has its lines as [name, text]; a line without "Name: " has an empty text.
     */
    public function parts(): array
    {
        $pieces = preg_split('/^##[ \t]+(.+)$/m', str_replace("\r", '', (string) $this->body), -1, PREG_SPLIT_DELIM_CAPTURE);
        $parts = [];
        for ($i = -1; $i < count($pieces) - 1; $i += 2) {
            $text = trim($pieces[$i + 1]);
            $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), 'strlen'));
            $list = $lines && ! array_filter($lines, fn ($line) => ! str_starts_with($line, '- '));
            $piece = new self;
            $piece->body = $text;
            $parts[] = ['title' => $i < 0 ? null : trim($pieces[$i]), 'html' => $list || $text === '' ? '' : $piece->html(),
                'items' => $list ? array_map(fn ($line) => preg_match('/^- ([^:]{2,45}): (.+)$/u', $line, $x) ? [$x[1], $x[2]] : [substr($line, 2), ''], $lines) : []];
        }

        return $parts;
    }
}
