@extends('layout')
@section('title','Test results')
@section('body')
@include('education.nav')
<h1>{{ $test->title }}</h1>
<table><thead><tr><th>Learner</th><th>Attempt</th><th>Started</th><th>Submitted</th><th>Score</th></tr></thead><tbody>@forelse($rows as $r)<tr><td>{{ $r->surname }}, {{ $r->first_name }}</td><td>{{ $r->attempt }}</td><td>{{ $r->started_at }}</td><td>{{ $r->submitted_at ?? 'In progress' }}</td><td>{{ $r->score ?? '-' }} / {{ $r->maximum }}</td></tr>@empty<tr><td colspan="5">No attempts yet.</td></tr>@endforelse</tbody></table>
@endsection
