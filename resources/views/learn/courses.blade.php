@extends('layout')
@section('title', 'My courses')
@section('body')
<x-page-header title="My subjects" subtitle="Open a subject to see its videos, lessons, PDFs, your teacher's notes and practice."><x-button href="/learn/lessons?saved=1" variant="secondary" icon="bookmark">My bookmarks</x-button></x-page-header>
@include('learn._tabs')
@include('learn._subjects')
@endsection
