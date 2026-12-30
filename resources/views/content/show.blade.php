@extends('layout')
@section('title', App\Content::KINDS[$kind][1])
@section('body')
<x-page-header :title="$kind === 'question' ? 'Question '.$row->id : $row->title" :subtitle="$names[$row->level].' · '.$names[$row->subject].' · '.App\AcademicCalendar::TERM_NAMES[$row->term].($row->week ? ', week '.$row->week : '').($row->topic ? ' · '.$row->topic : '')"><x-button href="{{ $canWrite ? '/content' : '/content/review' }}" variant="secondary" icon="arrow-left">Back</x-button>@if($canWrite && App\Content::editable($row))<x-button href="{{ App\ContentPages::edit($kind, $row->id) }}" icon="pencil">Change</x-button>@endif</x-page-header>
<section class="card"><div class="toolbar-row"><x-badge :type="['published' => 'success', 'returned' => 'danger', 'submitted' => 'warning'][$row->state] ?? null">{{ App\Content::STATES[$row->state] }}</x-badge><span class="muted">Version {{ $row->version }}@foreach($versions as $v) @if($v->id !== $row->id) · <a href="/content/{{ $kind }}/{{ $v->id }}">version {{ $v->version }} ({{ strtolower(App\Content::STATES[$v->state]) }})</a>@endif @endforeach</span></div>
@if($kind === 'question')
@php $copy = App\Questions::copy($row); @endphp
@include('questions._face', ['q' => $copy, 'alts' => App\Questions::alts([$copy])])
<p class="muted">{{ App\Questions::TYPES[$row->type] }} · {{ App\Questions::DIFFICULTY[$row->difficulty] }} · {{ App\Marks::num($row->marks) }} {{ Str::plural('mark', (float) $row->marks) }}</p>
@elseif($kind === 'test')
<p>{{ App\Cbt::KINDS[$row->kind] }} test with {{ count(App\Cbt::chosen($row)) }} questions{{ $row->draw ? ", $row->draw drawn for each learner" : '' }}.</p><x-button href="/cbt/tests/{{ $row->id }}" variant="secondary" icon="eye">See the settings and questions</x-button>
@else
@if($row->objectives)<div class="ln-goals"><strong>Objectives</strong><p>{!! nl2br(e($row->objectives)) !!}</p></div>@endif
@if($kind === 'video')
<p><x-badge :type="$row->video_state === 'ready' ? 'success' : 'warning'">{{ App\LearningItems::VIDEO[$row->video_state] }}</x-badge> @if($row->seconds) {{ gmdate($row->seconds >= 3600 ? 'G:i:s' : 'i:s', $row->seconds) }} @endif @if($row->captions) · captions added @endif</p>
@if($row->video_state === 'ready' && App\Bunny::embed($row->video_id))<div class="vd-frame"><iframe src="{{ App\Bunny::embed($row->video_id) }}" title="{{ $row->title }}" allow="encrypted-media; picture-in-picture" allowfullscreen></iframe></div>@endif
@if(! App\Bunny::ready())<x-alert type="warning">Video storage not configured. The words of this video lesson can be written now; the file can be uploaded when the storage is set up.</x-alert>
@elseif($canWrite && App\Content::editable($row))
<div id="video-upload" data-id="{{ $row->id }}" data-title="{{ $row->title }}" class="vd-up"><label>Video file<input type="file" accept="video/*"></label><progress hidden></progress><p role="status" class="muted">The file goes straight to the video storage.</p></div>
@if($row->video_id)<form method="post" action="/content/video/{{ $row->id }}/refresh">@csrf<button class="btn btn-secondary btn-sm"><x-icon name="rotate-ccw"/>Check again</button></form>@endif
<script defer src="/vendor/tus/tus.min.js"></script><script defer src="/lesson.js?v={{ filemtime(public_path('lesson.js')) }}"></script>
@endif
@endif
<div class="rich ln-body">{!! $row->body !!}</div>
@foreach(json_decode($row->files ?? '[]', true) ?: [] as $f)<p><a href="/learn/file/{{ $f['id'] }}" target="_blank"><x-icon name="file-text"/> {{ $f['name'] }}</a></p>@endforeach
@if($row->transcript)<details><summary>Transcript</summary><p>{!! nl2br(e($row->transcript)) !!}</p></details>@endif
@endif</section>
<section class="card"><h2>Steps</h2>
<form method="post" class="cd-act">@csrf @if($canPublish || ($reviews && $row->state === 'submitted'))<label>Comment<textarea name="comment" rows="2" maxlength="500"></textarea></label>@endif<span class="page-actions">
@if($canWrite && App\Content::editable($row))<button name="action" value="submit"><x-icon name="send"/>Send for review</button><button class="btn btn-secondary" name="action" value="archive" data-confirm="Put this item away?">Put away</button>@endif
@if($canWrite && $row->state === 'submitted')<button class="btn btn-secondary" name="action" value="withdraw">Take back</button>@endif
@if($reviews && $row->state === 'submitted')<button class="btn btn-secondary" name="action" value="return"><x-icon name="undo-2"/>Return with the comment</button>@endif
@if($canPublish)<button class="btn btn-success" name="action" value="publish"><x-icon name="check"/>Publish</button>@endif
@if($canWrite && $row->state === 'published')<button class="btn btn-secondary" name="action" value="revise"><x-icon name="copy"/>Make a new version</button>@endif
@if($reviews && $row->state === 'published')<button class="btn btn-secondary" name="action" value="archive" data-confirm="Take this away from learners?">Archive</button>@endif</span></form>
<ul class="cd-steps">@foreach($steps as $s)<li><strong>{{ App\Content::STATES[$s->to_stage] ?? ucfirst($s->to_stage) }}</strong> by {{ $s->officer_name }}, {{ date('j M Y, H:i', strtotime($s->created_at)) }}@if($s->comment)<br>{{ $s->comment }}@endif</li>@endforeach</ul></section>
@include('questions._math')
@endsection
