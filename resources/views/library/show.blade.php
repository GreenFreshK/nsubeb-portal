@extends('layout')
@section('title', $item->title)
@section('body')
@php
[$kind, $icon] = App\ELibrary::FORMATS[$item->format];
$size = $item->size ? ($item->size >= 1048576 ? round($item->size / 1048576, 1).' MB' : max(1, round($item->size / 1024)).' KB') : null;
$note = ['draft' => $mine ? 'This is your draft. Readers cannot see it until another library officer approves it.' : 'This is a draft. Check it, then approve it or withdraw it.'][$preview] ?? 'Readers cannot open this item now.';
@endphp
<article class="ln"><p class="no-print"><a class="ln-back" href="{{ $preview ? '/elibrary/manage' : '/elibrary' }}"><x-icon name="arrow-left"/>{{ $preview ? 'Manage the library' : 'E-library' }}</a></p>
@if($preview)<x-alert type="warning">{{ $note }}</x-alert>@endif
<header class="card lb-top bh-{{ ['blue', 'purple', 'green', 'orange'][($item->subject ?? $item->category) % 4] }}"><span class="lb-cover" aria-hidden="true"><x-icon :name="$icon"/><strong>{{ $item->title }}</strong></span>
<div><p class="lh-over">{{ $item->subject_name ?? $item->category_name }} · {{ $item->level_name ?? 'All classes' }}</p><h1>{{ $item->title }}</h1>@if($item->creator)<p class="muted">By {{ $item->creator }}</p>@endif
@if($item->description)<p>{{ $item->description }}</p>@endif
@if($item->format !== 'text')<p class="muted">{{ $kind }}{{ $size ? " · $size" : '' }}{{ $item->format !== 'text' && $item->licence !== 'download' ? ' · read in the portal only' : '' }}</p>@endif
<div class="page-actions no-print">@if($item->format === 'pdf')@if($preview)<x-button href="/elibrary/{{ $item->id }}/read" target="_blank" rel="noopener" icon="book-open">Read now</x-button>@else<x-button href="/elibrary/{{ $item->id }}/book" icon="book-open">Read now</x-button>@endif @endif
@if($item->offline && ! $preview && in_array($item->format, ['text', 'pdf'], true))<button type="button" class="btn btn-secondary" hidden data-save-book="{{ json_encode(['id' => (int) $item->id, 'title' => $item->title, 'format' => $item->format, 'size' => (int) ($item->size ?: strlen((string) $item->body)), 'until' => $item->licence_expires]) }}"><x-icon name="download"/><span></span></button>@endif
@if($item->licence === 'download' && $item->file_id && ! $preview)<x-button href="/elibrary/{{ $item->id }}/download" variant="secondary" icon="download">Download</x-button>@endif
@if($preview === 'draft' && $mine)<x-button href="/elibrary/{{ $item->id }}/edit" variant="secondary" icon="pencil">Change</x-button>@endif
@if($manages && $item->state !== 'withdrawn')<form method="post" action="/elibrary" class="page-actions">@csrf<input type="hidden" name="item" value="{{ $item->id }}">@if($preview === 'draft' && ! $mine)<button class="btn btn-success" name="action" value="publish"><x-icon name="check"/>Approve and publish</button>@endif
<button class="btn btn-secondary" name="action" value="withdraw" data-confirm="Withdraw this item? Readers will no longer be able to open it."><x-icon name="x"/>Withdraw</button></form>@endif</div></div></header>
@if($item->format === 'text')<div class="card"><div class="rich ln-body">@foreach(preg_split('/\R[ \t]*\R/', trim($item->body)) as $part)
@if(str_starts_with($part, '# '))<h2>{{ substr($part, 2) }}</h2>
@else<p>{!! nl2br(e($part)) !!}</p>
@endif
@endforeach</div></div>
@elseif($item->format === 'audio')<div class="card"><audio controls preload="metadata" src="/elibrary/{{ $item->id }}/read"></audio></div>
@elseif($item->format === 'video')<div class="card"><video controls preload="metadata" src="/elibrary/{{ $item->id }}/read"></video></div>
@endif
@if($more->isNotEmpty())<section class="no-print"><h2 class="lh-h">More like this</h2>@include('library._shelf', ['books' => $more])</section>@endif</article>
@endsection
