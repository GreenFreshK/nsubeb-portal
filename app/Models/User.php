<?php

namespace App\Models;

class User extends \Illuminate\Foundation\Auth\User
{
    use \Illuminate\Database\Eloquent\Factories\HasFactory;
    use \Illuminate\Notifications\Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed', 'active' => 'boolean', 'preferences' => 'array'];

    /** Interface preference with a default (theme, sidebar, context unit). Never used for authorisation. */
    public function preference(string $key, $default = null)
    {
        return ($this->preferences ?? [])[$key] ?? $default;
    }

    /** Staff may have no email on the account itself, so the link is kept under their number. */
    public function getEmailForPasswordReset()
    {
        return $this->email ?? 'user-'.$this->id;
    }

    public function sendPasswordResetNotification($token): void
    {
        \App\Mailer::reset($this, $token);
    }
}
