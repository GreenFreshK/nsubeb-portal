<?php

namespace App\Models;

class Guardian extends \Illuminate\Database\Eloquent\Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected $hidden = ['phone'];

    public function learners()
    {
        return $this->belongsToMany(Person::class, 'guardian_links')->withPivot('relationship', 'primary_contact');
    }
}
