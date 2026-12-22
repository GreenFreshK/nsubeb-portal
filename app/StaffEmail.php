<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The two email addresses of a member of staff (owner request, 20 December 2026): the one the Board gives,
 * first.surname@nsubeb.com, made when the person is added, and the person's own (Gmail, Yahoo and so on). Both are in
 * staff_emails, where an address can stand only once. Either one signs in and recovers a forgotten password.
 *
 * Whoever can read a person's own address can take over the account, so only the person changes it. An office may fill
 * it in while it still knows the password of the login card; after that only headquarters (staff.password).
 */
class StaffEmail
{
    public static function domain(): string
    {
        return Mailer::setting('domain');
    }

    /** The part before the @ as it is first tried, then with the middle name, then with a number. */
    private static function names(object $p): \Generator
    {
        $word = fn ($s) => preg_replace('/[^a-z]/', '', strtolower(Str::ascii((string) $s)));
        [$first, $middle, $last] = [$word($p->first_name), $word($p->middle_name ?? ''), $word($p->surname)];
        $cut = fn (string ...$parts) => mb_substr(implode('.', array_filter($parts)), 0, 56);
        // Kassim Muhammad Kassim: muhammad.kassim reads better than kassim.kassim.
        $same = $first === $last && $middle && $middle !== $last;
        $base = $same ? $cut($middle, $last) : ($cut($first, $last) ?: 'staff');
        yield $base;
        if ($middle && $last) {
            yield $cut($first, $middle, $last);
        }
        for ($i = 2; $i < 10000; $i++) {
            yield $base.$i;
        }
    }

    private static function free(string $address, int $person): bool
    {
        return ! DB::table('staff_emails')->where('address', $address)->exists()
            && self::unclaimed($address, $person);
    }

    /** Not the sign-in address of another account. */
    private static function unclaimed(string $address, int $person): bool
    {
        return ! DB::table('users as u')->leftJoin('people as p', 'p.user_id', 'u.id')->where('u.email', $address)->where(fn ($q) => $q->whereNull('p.id')->orWhere('p.id', '!=', $person))->exists();
    }

    /** Gives the person a Board address, once. Returns it. */
    public static function make(int $person): string
    {
        if ($now = self::board($person)) {
            return $now;
        }
        foreach (self::names(DB::table('people')->where(['id' => $person, 'kind' => 'staff'])->first()) as $name) {
            $address = $name.'@'.self::domain();
            // insertOrIgnore: another officer may take the same address in the same moment.
            if (self::free($address, $person) && DB::table('staff_emails')->insertOrIgnore(['person_id' => $person, 'kind' => 'board', 'address' => $address, 'current' => 1, 'officer' => auth()->id()])) {
                return $address;
            }
        }
        throw new \RuntimeException('No address left for this name.');
    }

    /** Board addresses for staff who were added before they were made automatically. Returns how many. */
    public static function backfill(?int $unit = null): int
    {
        // Sample staff get none: a made-up person must never hold a name a real officer may need (21 December 2026).
        $ids = DB::table('people as p')->join('postings as h', fn ($j) => $j->on('h.person_id', 'p.id')->where('h.current', 1))->where('p.kind', 'staff')->whereNull('p.archived_at')->when($unit, fn ($q) => $q->where('h.unit_id', $unit))
            ->where(fn ($q) => $q->whereNull('p.extra')->orWhere('p.extra', 'not like', '%"sample":true%'))
            ->whereNotExists(fn ($q) => $q->from('staff_emails as s')->whereColumn('s.person_id', 'p.id')->where(['s.kind' => 'board', 's.current' => 1]))->orderBy('p.id')->pluck('p.id');
        $ids->each(fn ($id) => self::make((int) $id));
        $ids->isNotEmpty() && Registry::audit('staff_email.backfilled', ['count' => $ids->count(), 'unit' => $unit]);

        return $ids->count();
    }

    public static function board(int $person): ?string
    {
        return DB::table('staff_emails')->where(['person_id' => $person, 'kind' => 'board', 'current' => 1])->value('address');
    }

    /** Headquarters corrects a Board address. The old one is never given to anybody again. */
    public static function change(int $person, string $name): string
    {
        $name = strtolower(trim($name));
        $e = app(Education::class);
        $e->check((bool) preg_match('/^[a-z0-9]+([._-][a-z0-9]+)*$/D', $name) && strlen($name) <= 60, 'Write the address with small letters, numbers, dots and hyphens only.');
        $address = $name.'@'.self::domain();
        $old = self::board($person);
        if ($old === $address) {
            return $address;
        }
        // The person's own earlier address may be given back.
        $mine = DB::table('staff_emails')->where(['address' => $address, 'person_id' => $person, 'kind' => 'board'])->exists();
        $e->check($mine || self::free($address, $person), "$address is used, or was used, by somebody else.");
        DB::table('staff_emails')->where(['person_id' => $person, 'kind' => 'board', 'current' => 1])->update(['current' => null]);
        DB::table('staff_emails')->updateOrInsert(['address' => $address], ['person_id' => $person, 'kind' => 'board', 'current' => 1, 'officer' => auth()->id()]);
        Registry::audit('staff_email.changed', ['person' => $person, 'before' => $old, 'after' => $address]);

        return $address;
    }

    /** Saves the person's own address, or takes it away. Every page that can change it comes here. */
    public static function own(int $person, ?string $address): void
    {
        $address = strtolower(trim((string) $address)) ?: null;
        $p = DB::table('people')->where(['id' => $person, 'kind' => 'staff'])->lockForUpdate()->first();
        $row = DB::table('staff_emails')->where(['person_id' => $person, 'kind' => 'own'])->first();
        if ($address === ($row->address ?? null) && $address === $p->email) {
            return;
        }
        $e = app(Education::class);
        $self = $p->user_id && (int) $p->user_id === (int) auth()->id();
        Impersonation::guard('credentials.change');
        $known = ! $p->user_id || (StaffLogin::simple((int) $p->user_id) && DB::table('staff_logins')->where('person_id', $person)->whereNotNull('secret')->exists());
        $e->check($self || $known || Ops::root('staff.password'), 'This address can recover the password, so only the person can change it, under My record, or headquarters.');
        if ($address) {
            $e->check(! str_ends_with($address, '@'.self::domain()), 'Give the person\'s own address, like Gmail or Yahoo, not the one of the Board.');
            $e->check(! DB::table('staff_emails')->where('address', $address)->where('person_id', '!=', $person)->exists() && self::unclaimed($address, $person), 'Another account already uses this email address.');
            DB::table('staff_emails')->updateOrInsert(['person_id' => $person, 'kind' => 'own'], ['address' => $address, 'current' => 1, 'officer' => auth()->id(), 'created_at' => now()]);
        } else {
            DB::table('staff_emails')->where(['person_id' => $person, 'kind' => 'own'])->delete();
        }
        DB::table('people')->where('id', $person)->update(['email' => $address, 'updated_at' => now()]);
        Registry::audit('staff_email.own', ['person' => $person, 'self' => $self]);
        if ($address && $p->user_id) {
            // After the page was answered, and only when the address was really saved.
            app()->terminating(fn () => DB::table('staff_emails')->where(['person_id' => $person, 'address' => $address, 'current' => 1])->exists() && Mailer::auto('welcome', (int) $p->user_id, [$address]));
        }
    }

    /** The account behind what somebody typed: a user ID, the email of an officer, a Board address or an own address. */
    public static function account(string $typed): ?User
    {
        $typed = preg_replace('/\s+/', '', $typed);
        if (! str_contains($typed, '@')) {
            return User::where('username', strtoupper($typed))->first();
        }

        return User::where('email', $typed)->first()
            ?? User::whereIn('id', DB::table('staff_emails as s')->join('people as p', 'p.id', 's.person_id')->where(['s.address' => strtolower($typed), 's.current' => 1, 'p.kind' => 'staff'])->whereNull('p.archived_at')->select('p.user_id'))->first();
    }

    /** Addresses of an account that can really receive an email. */
    public static function reach(int $user): array
    {
        $all = DB::table('staff_emails as s')->join('people as p', 'p.id', 's.person_id')->where(['p.user_id' => $user, 's.current' => 1])->whereNull('p.archived_at')
            ->when(! Mailer::live(), fn ($q) => $q->where('s.kind', 'own'))->where(fn ($q) => $q->where('s.kind', 'own')->orWhereNull('p.extra')->orWhere('p.extra', 'not like', '%"sample":true%'))->pluck('s.address');

        return $all->push(DB::table('users')->where('id', $user)->value('email'))->filter()->map(fn ($a) => strtolower($a))->unique()->filter(fn ($a) => self::real($a))->values()->all();
    }

    /** Not one of the addresses made up for tests and demonstrations. */
    public static function real(string $address): bool
    {
        return ! preg_match('/[.@](invalid|test|example|localhost)$|@example\.(com|org|net)$/i', $address);
    }
}
