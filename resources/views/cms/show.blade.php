@extends('layout')
@section('title','Editorial preview')
@section('body')
@include('cms.nav')
<small>{{ $entry->state }} &middot; Version {{ $entry->sequence }} &middot; {{ $entry->live?'Public release v'.$entry->live:'No public release' }}</small>
<h1>{{ $v->title }}</h1>
<div class="card">
@if($feedback)<p>Latest review note &middot; {{ json_decode($feedback)->reason }}</p>@endif
@if($entry->live)<p>Release v{{ $entry->live }} is visible from its publication date. <a href="/read/{{ $entry->slug }}">Check public URL</a></p>@endif
@if($v->publish_at)<p>Publication date {{ $v->publish_at }} UTC</p>@endif
@if($cms->two()&&$v->author_id===auth()->id())<p>Another authorised officer must approve and publish this revision.</p>@endif
<div class="row">
@if((!isset(config('website.privileged')[$entry->type])||$cms->can(config('website.privileged')[$entry->type]))&&$cms->can('edit')&&!in_array($entry->state,['submitted','approved']))<a class="button" href="/admin/website/{{ $entry->id }}/edit">Edit draft</a>@endif
@foreach(App\Publishing::FLOW as $action=>[$from,$to,$right])
@continue(!$cms->can($right))
@continue($action==='archive'?($entry->live||!in_array($entry->state,['withdrawn','draft'])):($action==='unpublish'?!$entry->live:$entry->state!==$from))
@continue($cms->two()&&in_array($action,['approve','publish'])&&$v->author_id===auth()->id())
<form method="post" action="/admin/website/{{ $entry->id }}/{{ $action }}">@csrf<input type="hidden" name="version" value="{{ $entry->lock_version }}">
@if(in_array($action,['return','unpublish']))<label>Reason<input name="reason" required maxlength="400"></label>@endif
<button>{{ ['submit'=>'Submit for review','return'=>'Request corrections'][$action]??ucfirst($action) }}</button></form>
@endforeach</div></div>
<article class="card"><small>Private preview</small>@include('site.content',['preview'=>true])</article>
@if(in_array($entry->type,['branding','navigation','service']))
<section class="card"><h2>Publication settings</h2>
@foreach($v->options as $key=>$setting)
@if($key==='blocks')<h3>Homepage order</h3>@foreach(collect($setting)->sort() as $block=>$position)<p>{{ ucfirst($block) }} / {{ $position?:'Hidden' }}</p>@endforeach
@elseif(is_scalar($setting))<p>{{ ucfirst($key) }} / {{ $setting }}</p>@endif
@endforeach
@if($entry->type==='service'&&empty($v->options['url']))<p>Unavailable</p>@endif
</section>
@endif
<section class="card"><h2>Revision history</h2>
@foreach($history as $record)<details><summary>v{{ $record->number }} &middot; {{ $record->title }} &middot; {{ $record->created_at }}</summary>@include('site.content',['preview'=>true,'v'=>$record])</details>@endforeach
@include('cms.pager',['rows'=>$history])</section>@endsection