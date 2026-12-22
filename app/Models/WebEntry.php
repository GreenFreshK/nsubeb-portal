<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebEntry extends Model
{
    use \Illuminate\Database\Eloquent\Factories\HasFactory;

    protected $guarded = [];

    public function revisions()
    {
        return $this->hasMany(WebRevision::class, 'entry_id');
    }

    public function current()
    {
        return $this->hasOne(WebRevision::class, 'entry_id')->latestOfMany('number');
    }

    public function scopeVisible($query)
    {
        return $query->whereNotNull('live')->whereHas('revisions', fn ($r) => $r->whereColumn('web_revisions.number', 'web_entries.live')->where('publish_at', '<=', now()));
    }
}
