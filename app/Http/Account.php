<?php

namespace App\Http;

use App\Mailer;
use App\Models\User;
use App\Registry;
use App\StaffEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class Account
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|string|max:254', 'password' => 'required|string|max:128'], ['email.required' => 'Enter your user ID or email address.']);
        // Learners and staff sign in with their user ID, in capital or small letters; officers also with an email address.
        $name = preg_replace('/\s+/', '', $data['email']);
        $who = str_contains($name, '@') ? ['email' => $name] : ['username' => strtoupper($name)];
        if (isset($who['email']) && ! User::where('email', $name)->exists() && ($staff = StaffEmail::account($name))) {
            $who = ['id' => $staff->id]; // a Board address, or the person's own
        }
        $key = 'login:'.hash('sha256', strtolower($name).'|'.$request->ip());
        // User IDs can be guessed, so wrong passwords are also counted for the ID itself, from anywhere.
        $all = 'login-id:'.hash('sha256', strtolower($name));
        abort_if(RateLimiter::tooManyAttempts($key, 5) || (! isset($who['email']) && RateLimiter::tooManyAttempts($all, 20)), 429);
        // A person stays signed in on this device for the days headquarters sets (owner request, 29 December 2026).
        // A new password, or a closed account, still signs them out everywhere.
        $days = \App\Ops::policy(\App\Content::hq(), 'signed_in_days');
        Auth::guard()->setRememberDuration($days * 1440);
        if (! Auth::attempt($who + ['password' => $data['password'], 'active' => true], $days > 0)) {
            RateLimiter::hit($key, 60);
            RateLimiter::hit($all, 900);
            Registry::audit('login.failed');

            return back()->withErrors(['email' => 'Sign-in failed. Check your details and try again.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put('learner_login', \App\LearnerLogin::version((int) Auth::id()));
        Registry::audit('login');

        return redirect('/dashboard');
    }

    public function logout(Request $request)
    {
        Registry::audit('logout');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    /** A link for a new password, to every address of the person that works. The answer never says whether there is an account. */
    public function forgot(Request $request)
    {
        $typed = $request->validate(['email' => 'required|string|max:254'], ['email.required' => 'Enter your email address or user ID.'])['email'];
        $user = StaffEmail::account($typed);
        if ($user && \App\LearnerLogin::version((int) $user->id) === null) {
            Password::sendResetLink(['id' => $user->id, 'active' => true], function (User $user, string $token) use ($typed) {
                Mailer::reset($user, $token, strtolower(trim($typed)));
            });
        }
        Registry::audit('recovery.request');

        return back()->with('status', 'If we know these details, a link is on its way to your email. Look in both your inboxes and in the spam folder. The link works for an hour.');
    }

    public function reset(Request $request)
    {
        $data = $request->validate(['email' => 'required|string|max:254', 'token' => 'required|string', 'password' => 'required|string|min:8|max:72|confirmed']);
        $account = StaffEmail::account($data['email']) ?? (preg_match('/^user-(\d{1,18})$/D', $data['email'], $m) ? User::find($m[1]) : null);
        if (! $account || \App\LearnerLogin::version((int) $account->id) !== null) {
            return back()->withErrors(['email' => 'Invalid or expired link.']);
        }
        if (strlen($data['password']) < 14 && ! \App\StaffLogin::simple((int) $account->id)) {
            return back()->withErrors(['password' => 'The password of an officer has at least 14 characters.']);
        }
        $status = Password::reset(['id' => $account->id, 'active' => true, 'token' => $data['token'], 'password' => $data['password']], function (User $user, string $password) {
            $user->password = $password;
            $user->setRememberToken(Str::random(60));
            $user->save();
            \App\StaffLogin::chosen((int) $user->id);
            Registry::audit('recovery.completed', ['user_id' => $user->id]);
            Mailer::auto('password', (int) $user->id, StaffEmail::reach((int) $user->id));
        });
        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => 'Invalid or expired link.']);
        }

        return redirect('/login')->with('status', 'Password updated. Sign in again.');
    }

    /** Signed-in password change. Never allowed while impersonating. */
    public function password(Request $request)
    {
        \App\Impersonation::guard('credentials.change');
        // A learner's password is changed by headquarters, or by the school when headquarters allows it.
        abort_if(\App\LearnerLogin::version((int) $request->user()->id) !== null, 403);
        $least = \App\StaffLogin::simple((int) $request->user()->id) ? 8 : 14;
        $data = $request->validate(['current_password' => 'required|string|max:128', 'password' => "required|string|min:$least|max:72|confirmed|different:current_password"]);
        $user = $request->user();
        if (! \Illuminate\Support\Facades\Hash::check($data['current_password'], $user->password)) {
            Registry::audit('password.change_failed');

            return back()->withErrors(['current_password' => 'The current password is not correct.']);
        }
        $user->password = $data['password'];
        $user->setRememberToken(Str::random(60));
        $user->save();
        \App\StaffLogin::chosen((int) $user->id);
        Registry::audit('password.changed', ['user_id' => $user->id]);
        Mailer::auto('password', (int) $user->id, StaffEmail::reach((int) $user->id));
        $request->session()->regenerate();

        return redirect('/account')->with('status', 'Password changed.');
    }
}
