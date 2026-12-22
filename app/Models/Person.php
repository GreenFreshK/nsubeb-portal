<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Person extends Model
{
    use HasFactory;

    protected $table = 'people';

    protected $guarded = ['*'];

    protected $visible = ['identifier', 'kind', 'first_name', 'middle_name', 'surname'];

    protected $casts = ['extra' => 'array', 'birth' => 'date', 'archived_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function postings()
    {
        return $this->hasMany(Posting::class);
    }

    public function enrolments()
    {
        return $this->hasMany(Enrolment::class);
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    public function guardians()
    {
        return $this->belongsToMany(Guardian::class, 'guardian_links')->withPivot('relationship', 'primary_contact');
    }
}
