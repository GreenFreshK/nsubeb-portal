<?php

namespace App\Models;

class WebMedia extends \Illuminate\Database\Eloquent\Model
{
    protected $table = 'web_media';

    protected $guarded = [];

    public function revisions()
    {
        return $this->belongsToMany(WebRevision::class, 'web_links', 'media_id', 'revision_id');
    }

    public function path($small = false)
    {
        return 'website/'.$this->key.($this->kind === 'pdf' ? '.pdf' : ($small ? '-small.webp' : '.webp'));
    }
}
