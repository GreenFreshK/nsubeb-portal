@extends('layout')
@section('title', $mine ? 'My school record' : 'School record')
@section('body')
<x-page-header :title="$mine ? 'My school record' : trim($p->first_name.' '.$p->middle_name.' '.$p->surname)" :subtitle="$p->identifier.' · '.$schools.' '.Str::plural('school', $schools).' on record'">
@unless($mine)<x-button href="/registry/learner/{{ $p->id }}" variant="secondary" icon="circle-user">Profile</x-button>@endunless
</x-page-header>
@if($papers->isNotEmpty())<section class="card rc-papers"><div class="ba-title"><span class="ba-badge"><x-icon name="graduation-cap"/></span><div><h2>{{ Str::plural('Certificate', $papers->count()) }}</h2><p class="muted">Given for finishing Primary 6 or JSS 3.</p></div></div>
<div class="rc-cards">@foreach($papers as $x)<a class="btn btn-success btn-sm" href="/certificates/{{ $x->id }}"><x-icon name="eye"/>{{ $x->body->stage }}, {{ $x->session }}</a><a class="btn btn-secondary btn-sm" href="/certificates/pdf?ids[]={{ $x->id }}"><x-icon name="printer"/>Download</a>@endforeach</div></section>@endif
@if($classes->isEmpty())<x-card><x-empty icon="book-open" title="No classes yet">The record begins with the first class.</x-empty></x-card>@endif
<ol class="rc-line">@foreach($classes as $c)
<li class="{{ $c->current ? 'now' : '' }}"><article class="card"><header><div><h2>{{ $c->class }} <span class="muted">{{ $c->session }}</span></h2><p class="muted"><x-icon name="school"/> {{ $c->school }}{{ $c->lgea ? ', '.$c->lgea : '' }}</p></div>
@if($c->current)<span class="pill pill-open">Now</span>@elseif($c->end)<span class="pm-tag pm-{{ $c->end->outcome }}">{{ App\Promotion::OUTCOMES[$c->end->outcome] }}{{ $c->end->reason && ! $mine ? ': '.$c->end->reason : '' }}</span>@endif</header>
<p>{{ date('j M Y', strtotime($c->starts)) }} to {{ $c->ends ? date('j M Y', strtotime($c->ends)) : 'today' }}@if($c->days) · Present {{ (int) $c->days->present }} of {{ $c->days->marked }} days marked @endif</p>
@if($c->cards->isNotEmpty())<div class="rc-cards">@foreach($c->cards as $card)<a class="btn btn-secondary btn-sm" href="/results/card?sheet={{ $card->id }}&person={{ $p->id }}"><x-icon name="file-text"/>{{ $card->term }} report card</a>@endforeach</div>@else<p class="muted">No report card released{{ $c->current ? ' yet' : '' }}.</p>@endif</article></li>@endforeach</ol>
@if($moves->isNotEmpty())<section class="card"><h2>Transfers</h2><div class="en-table"><table><thead><tr><th>Date</th><th>From</th><th>To</th><th>Reason</th></tr></thead><tbody>@foreach($moves as $m)<tr><td>{{ date('j M Y', strtotime($m->effective)) }}</td><td>{{ $m->from }}</td><td>{{ $m->to }}</td><td>{{ $m->why }}</td></tr>@endforeach</tbody></table></div></section>@endif
@endsection
