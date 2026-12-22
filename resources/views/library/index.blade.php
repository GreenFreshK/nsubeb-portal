@extends('layout')
@section('title', 'E-library')
@section('body')
<x-page-header title="E-library" subtitle="Books and stories to read, listen to or watch.">@if($manages)<x-button href="/elibrary/manage" variant="secondary" icon="settings-2">Manage the library</x-button><x-button href="/elibrary/new" icon="plus">Add a book</x-button>@endif</x-page-header>
<form class="card lb-find" method="get" role="search"><label class="lb-words">Search<input type="search" name="q" value="{{ $f['q'] ?? '' }}" maxlength="100" placeholder="Title, writer or topic"></label>
@if($subjects->count() > 1)<label>Subject<select name="subject" data-plain data-autosubmit><option value="">All subjects</option>@foreach($subjects as $c)<option value="{{ $c->id }}" @selected((int) ($f['subject'] ?? 0) === (int) $c->id)>{{ $c->name }}</option>@endforeach</select></label>@endif
@if($levels->count() > 1)<label>Class<select name="level" data-plain data-autosubmit><option value="">All classes</option>@foreach($levels as $c)<option value="{{ $c->id }}" @selected((int) ($f['level'] ?? 0) === (int) $c->id)>{{ $c->name }}</option>@endforeach</select></label>@endif
@if(count($formats) > 1)<label>Kind<select name="format" data-plain data-autosubmit><option value="">All kinds</option>@foreach($formats as $k => $name)<option value="{{ $k }}" @selected(($f['format'] ?? '') === $k)>{{ $name[0] }}</option>@endforeach</select></label>@endif
@if($f['category'] ?? null)<input type="hidden" name="category" value="{{ $f['category'] }}">@endif
<button><x-icon name="search"/>Search</button></form>
@if($categories->count() > 1)@php $keep = array_filter(array_diff_key($f, ['category' => 1])); @endphp<nav class="lb-chips" aria-label="Categories"><a href="/elibrary?{{ http_build_query($keep) }}" @if(! ($f['category'] ?? null)) aria-current="page" @endif>All</a>@foreach($categories as $c)<a href="/elibrary?{{ http_build_query($keep + ['category' => $c->id]) }}" @if((int) ($f['category'] ?? 0) === (int) $c->id) aria-current="page" @endif>{{ $c->name }}</a>@endforeach</nav>@endif
@if($recent->isNotEmpty())<h2 class="lh-h">Read again</h2>@include('library._shelf', ['books' => $recent])@endif
@if($items->isEmpty())<x-card>@if($filtered)<x-empty icon="search" title="No book found"><a href="/elibrary">Show all books</a></x-empty>@else<x-empty icon="library" title="No books yet">{{ $manages ? 'Add the first book. Another library officer approves it.' : 'Books for you will show here.' }}</x-empty>@endif</x-card>
@else<h2 class="lh-h">{{ $filtered ? 'Books found' : 'All books' }}</h2>@include('library._shelf', ['books' => $items])<x-pagination :rows="$items"/>@endif
@endsection
