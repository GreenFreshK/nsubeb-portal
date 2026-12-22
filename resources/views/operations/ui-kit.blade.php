@extends('layout')
@section('title','UI kit')
@section('body')
<x-page-header title="UI kit" subtitle="Every shared component, rendered with the live design tokens in both themes." :crumbs="['Configuration' => '/registry/configuration', 'UI kit' => null]">
  <x-button href="/configuration/branding" variant="secondary" icon="palette">Branding</x-button>
</x-page-header>
<div class="kit">
  <div class="kit-pane" data-theme="light"><h2><x-icon name="sun"/> Light</h2>@include('operations.ui-kit-sample', ['pane' => 'light'])</div>
  <div class="kit-pane" data-theme="dark"><h2><x-icon name="moon"/> Dark</h2>@include('operations.ui-kit-sample', ['pane' => 'dark'])</div>
</div>
@endsection
