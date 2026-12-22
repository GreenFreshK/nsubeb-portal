<?php

namespace App\Models;

class Appointment extends \Illuminate\Database\Eloquent\Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected $casts = ['starts' => 'date', 'ends' => 'date', 'current' => 'boolean'];

    public function person()
    {
        return $this->belongsTo(Person::class);
    }

    public function responsibleOfficer()
    {
        return $this->belongsTo(User::class, 'officer');
    }
}
