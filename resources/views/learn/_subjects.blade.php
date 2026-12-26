{{-- The subjects of the learner's class, one card each (owner request, 26 December 2026). A card opens the subject with
     everything in it: videos, lessons to read, PDFs, the teacher's notes and practice. --}}
@php
    $icon = fn ($n) => match (true) { (bool) preg_match('/math|numer/i', $n) => 'hash', (bool) preg_match('/english|language|literac|hausa|yoruba|igbo|french|arabic/i', $n) => 'book-open', (bool) preg_match('/scien|basic tech|agric|health/i', $n) => 'lightbulb', (bool) preg_match('/social|civic|history|religio|islam|christian/i', $n) => 'globe', (bool) preg_match('/art|music|creative|cultural/i', $n) => 'palette', (bool) preg_match('/computer|digital|ict/i', $n) => 'monitor', default => 'notebook' };
@endphp
@if(! $courses)<x-card><x-empty icon="book-open" title="No subjects yet">The subjects of your class will show here.</x-empty></x-card>@endif
<div class="sj-grid">@foreach($courses as $n => $c)@php $pct = $c->total ? intdiv($c->done * 100, $c->total) : 0; $url = $c->term ? '/learn/course/'.$c->subject->id.'/'.$c->term.($c->next ? '?item='.$c->next->kind.'-'.$c->next->root_id : '') : null; @endphp
@if($url)<a class="sj-card sj-{{ $n % 6 }}" href="{{ $url }}">@else<div class="sj-card sj-{{ $n % 6 }} is-empty">@endif
<span class="sj-top"><span class="sj-icon"><x-icon :name="$icon($c->subject->name)"/></span>@if($c->term)<small>{{ App\AcademicCalendar::TERM_NAMES[$c->term] }}</small>@endif</span>
<strong class="sj-name">{{ $c->subject->name }}</strong>
@if($c->total)
<span class="sj-counts">@if($c->videos)<span><x-icon name="play"/>{{ $c->videos }} {{ Str::plural('video', $c->videos) }}</span>@endif @if($c->lessons)<span><x-icon name="book-open"/>{{ $c->lessons }} to read</span>@endif @if($c->pdfs)<span><x-icon name="file-text"/>{{ $c->pdfs }} PDF</span>@endif @if($c->notes)<span><x-icon name="notebook-pen"/>{{ $c->notes }} from teacher</span>@endif @if($c->practice)<span><x-icon name="target"/>{{ $c->practice }} practice</span>@endif</span>
<span class="sj-progress"><progress max="100" value="{{ $pct }}" aria-label="{{ $c->subject->name }}: {{ $pct }}% done"></progress><b>{{ $pct }}%</b></span>
<span class="sj-go">@if($c->next)<x-icon name="{{ $c->next->kind === 'video' ? 'play' : 'book-open' }}"/>{{ $c->started ? 'Continue' : 'Start' }}: {{ Str::limit($c->next->title, 34) }}@else<x-icon name="circle-check"/>All done. Well done!@endif</span>
@else<span class="sj-counts muted">Lessons for this subject are coming soon.</span>@endif
@if($url)</a>@else</div>@endif
@endforeach</div>
