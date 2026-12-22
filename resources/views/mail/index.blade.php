@extends('layout')
@section('title', 'Messages to staff')
@section('body')
<x-page-header title="Messages to staff" subtitle="Write once and reach all staff, a group or one person, by email and in the portal.">@if($manage)<x-button href="/mail/settings" variant="secondary" icon="sliders-horizontal">Email settings</x-button>@endif<x-button href="/mail/write" icon="pencil">Write a message</x-button></x-page-header>
@unless($ready)<x-alert type="warning"><strong>Emails are not going out yet.</strong> Brevo has to be set up first{{ $manage ? ', under Email settings' : '' }}. Until then staff find your messages in the portal.</x-alert>@endunless
<x-card>@if($rows->isEmpty())<x-empty icon="send" title="No messages yet" action="Write the first message" href="/mail/write">What you send appears here, with how many people opened it.</x-empty>@else
<div class="table-wrap plain"><table><thead><tr><th>Subject</th><th>To</th><th>Sent</th><th class="n">Staff</th><th class="n">Emails</th><th class="n">Opened in the portal</th></tr></thead><tbody>
@foreach($rows as $m)<tr><td><a href="{{ $m->state === 'draft' ? '/mail/write/' : '/mail/' }}{{ $m->id }}"><strong>{{ $m->subject }}</strong></a><br><small class="muted">{{ $m->writer }}</small></td><td>{{ App\StaffMail::words(json_decode($m->audience, true)) }}</td>
<td>@if($m->state === 'draft')<span class="pill pill-closed">Draft</span>@else{{ \Illuminate\Support\Carbon::parse($m->sent_at)->timezone('Africa/Lagos')->format('j M Y, g:i a') }}@endif</td><td class="n">{{ $m->state === 'draft' ? '' : number_format($m->people) }}</td>
<td class="n">@if($m->state === 'sent'){{ number_format($m->emailed) }}@if($m->waiting) <span class="pill pill-planned">{{ number_format($m->waiting) }} waiting</span>@endif @if($m->failed) <span class="pill pill-danger">{{ number_format($m->failed) }} not sent</span>@endif @endif</td><td class="n">{{ $m->state === 'draft' ? '' : number_format($m->opened) }}</td></tr>@endforeach
</tbody></table></div><div class="table-foot"><span>{{ number_format($rows->total()) }} in all</span><x-pagination :rows="$rows"/></div>@endif</x-card>
@endsection
