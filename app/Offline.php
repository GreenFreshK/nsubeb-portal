<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The installable app and its use without internet. A person switches it on for their own device. The device then keeps
 * the pages, practice questions and books they may see now, for a number of days headquarters sets, and loses them at
 * sign-out. Practice questions are sent without their answers: the server marks the practice when the device is online
 * again. A learner may also download a ready video for at most offline_video_days (owner request, 22 December 2026);
 * assessed tests always need internet.
 */
class Offline
{
    /** True while the device is only saving a page. Opening it later is what counts as reading. */
    public static function saving(): bool
    {
        return request()->headers->has('X-Offline-Save');
    }

    /** Days a device may keep things for the signed-in person, or 0 when it may not keep anything. */
    public static function days(): int
    {
        if (! auth()->check() || Impersonation::active() || ! Ops::policy(Content::hq(), 'offline_use')) {
            return 0;
        }

        return Ops::policy(Content::hq(), 'offline_days');
    }

    /** Days a downloaded video stays on the device, or 0 when this person may not download videos. */
    public static function videoDays(): int
    {
        $days = self::days();

        return $days ? min($days, Ops::policy(Content::hq(), 'offline_video_days')) : 0;
    }

    public static function home(): string
    {
        return LearnerOptions::mine() && Ops::can('cbt.take') ? '/learn' : '/dashboard';
    }

    public function page()
    {
        return view('offline.index', ['days' => self::days(), 'learner' => (Ops::me()->kind ?? null) === 'learner', 'teacher' => Ops::can('results.enter'), 'library' => Ops::can('library.read'), 'videoDays' => self::videoDays()]);
    }

    /** A live session for work that waits on a device, or 401. */
    public function hello()
    {
        return response()->json(['user' => (int) auth()->id(), 'csrf' => csrf_token()]);
    }

    /** Everything this person can keep on the device now. Pages are fetched one by one, each with its own checks. */
    public function pack()
    {
        $days = self::days();
        abort_unless($days, 403, 'Use without internet is switched off.');
        $learner = (Ops::me()->kind ?? null) === 'learner' ? LearnerOptions::mine() : null;
        $pages = ['/offline'];
        $practice = [];
        if ($learner && Ops::can('cbt.take', (int) $learner->class->unit_id)) {
            [$more, $practice] = [Learn::offlinePages($learner), Learn::offlinePractice($learner)];
            $pages = [...$pages, ...$more];
        } else {
            $pages[] = '/dashboard';
            $pages = [...$pages, ...self::staffPages()];
        }
        foreach (['results.self' => '/results/mine', 'library.read' => '/elibrary'] as $right => $url) {
            Ops::can($right) && $pages[] = $url;
        }
        $learner && $pages[] = '/my-record';

        return response()->json(['user' => (int) auth()->id(), 'days' => $days, 'home' => self::home(), 'pages' => array_values(array_unique($pages)), 'practice' => $practice, 'alts' => (object) Questions::alts(array_merge([], ...array_column($practice, 'questions'))), 'books' => self::books(), 'videos' => $learner && self::videoDays() && Bunny::ready() ? Learn::offlineVideos($learner) : [], 'videoDays' => self::videoDays()]);
    }

    /** Books the reader may keep: only those a library officer allows, and never sound or video. */
    private static function books(): array
    {
        if (! Ops::can('library.read')) {
            return [];
        }
        $mine = LearnerOptions::mine();

        return ELibrary::shelf($mine ? (int) $mine->class->level : null)->where('i.offline', 1)->whereIn('i.format', ['text', 'pdf'])->limit(200)->get()
            ->map(fn ($b) => ['id' => (int) $b->id, 'title' => $b->title, 'about' => implode(' · ', array_filter([$b->subject_name ?? $b->category_name, $b->level_name ?? 'All classes'])), 'format' => $b->format, 'size' => (int) ($b->size ?: strlen((string) $b->body)), 'until' => $b->licence_expires, 'mine' => ! $mine || ! $b->level || (int) $b->level === (int) $mine->class->level])->all();
    }

    /** Marks lists, registers, lesson notes and this week's topics of the classes a teacher has in this session. */
    private static function staffPages(): array
    {
        $pages = [];
        $term = AcademicCalendar::current('term');
        $teacher = Ops::can('lesson.write');
        $teacher && array_push($pages, '/lessons', '/teach', '/shared-notes', '/shared-notes?view=official');
        Ops::can('results.enter') && $pages[] = '/marks';
        foreach (Ops::units('results.enter')->where('kind', 'school')->take(3) as $u) {
            $classes = Ops::classes('results.enter', $u->id)->where('current_session', 1)->take(40);
            $whole = Ops::can('classes.all', $u->id);
            foreach ($classes as $c) {
                if (Ops::can('attendance.mark', $u->id)) {
                    $pages[] = "/attendance?unit=$u->id&kind=learner&class=$c->id";
                }
                if (! $term || (int) $term->parent_id !== (int) $c->session) {
                    continue;
                }
                $pages[] = "/marks?class=$c->id&term=$term->id";
                // An office of the school has every list of every class: those are kept when they are opened.
                $week = $teacher && ! $whole ? Learn::schemeDay($term, (int) $c->unit_id, Progress::day())['week'] : null;
                foreach ($whole ? [] : Results::mySubjects($c) as $s) {
                    $pages[] = "/marks?class=$c->id&term=$term->id&subject=$s->id";
                    foreach ($week ? Content::items((int) $c->level, (int) $s->id, (int) $term->position)->whereIn('week', [$week, $week + 1]) : [] as $i) {
                        $pages[] = "/teach/$c->id/$i->id";
                    }
                }
            }
        }

        return array_slice($pages, 0, 150);
    }

    // ---- The installable app ------------------------------------------------------------------------------------

    public function manifest()
    {
        $b = Branding::current();
        $icon = fn (int $size, string $use) => ['src' => "/app-icon/$size".($use === 'maskable' ? '-full' : '').".png?v=$b[version]", 'sizes' => "{$size}x$size", 'type' => 'image/png', 'purpose' => $use];

        return response()->json(['id' => '/', 'name' => "$b[short_name] Portal", 'short_name' => $b['short_name'], 'description' => "$b[board_name]: learning, marks, attendance and the e-library.", 'lang' => 'en-NG', 'start_url' => '/dashboard', 'scope' => '/', 'display' => 'standalone',
            'background_color' => '#ffffff', 'theme_color' => $b['primary'], 'categories' => ['education'], 'icons' => [$icon(192, 'any'), $icon(512, 'any'), $icon(512, 'maskable')],
            'shortcuts' => [['name' => 'Practice', 'url' => '/learn/practice'], ['name' => 'Marks entry', 'url' => '/marks'], ['name' => 'E-library', 'url' => '/elibrary']]], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES);
    }

    /** The app icon, drawn from the logo in the portal branding, or from the short name while there is no logo. */
    public function icon(int $size, ?string $full = null)
    {
        abort_unless(in_array($size, [180, 192, 512], true), 404);
        $b = Branding::current();
        $out = imagecreatetruecolor($size, $size);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        $png = $b['logo'] ? Images::get("branding/$b[logo].png") : null;
        $logo = $png ? @imagecreatefromstring($png) : null;
        if ($logo) {
            // A phone may cut a maskable icon into a circle, so its picture stays in the middle.
            $room = $size * ($full ? 0.62 : 0.88);
            $scale = $room / max(imagesx($logo), imagesy($logo));
            [$w, $h] = [(int) round(imagesx($logo) * $scale), (int) round(imagesy($logo) * $scale)];
            imagecopyresampled($out, $logo, intdiv($size - $w, 2), intdiv($size - $h, 2), 0, 0, $w, $h, imagesx($logo), imagesy($logo));
        } else {
            imagefill($out, 0, 0, imagecolorallocate($out, ...array_map('hexdec', str_split(ltrim($b['primary'], '#'), 2))));
            $text = mb_substr($b['short_name'], 0, 2);
            $small = imagecreatetruecolor($tw = imagefontwidth(5) * strlen($text), $th = imagefontheight(5));
            imagefill($small, 0, 0, imagecolorallocate($small, ...array_map('hexdec', str_split(ltrim($b['primary'], '#'), 2))));
            imagestring($small, 5, 0, 0, $text, imagecolorallocate($small, 255, 255, 255));
            $w = (int) ($size * 0.5);
            $h = (int) ($w * $th / $tw);
            imagecopyresampled($out, $small, intdiv($size - $w, 2), intdiv($size - $h, 2), 0, 0, $w, $h, $tw, $th);
        }
        ob_start();
        imagepng($out, null, 9);

        return response(ob_get_clean(), 200, ['Content-Type' => 'image/png', 'X-Content-Type-Options' => 'nosniff']);
    }
}
