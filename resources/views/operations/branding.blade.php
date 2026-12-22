@extends('layout')
@section('title','Branding')
@section('body')
<x-page-header title="Portal branding" subtitle="Applies to the admin portal and the sign-in page. The public website keeps its own CMS branding." :crumbs="['Configuration' => '/registry/configuration', 'Branding' => null]">
  <x-button href="/ui-kit" variant="secondary" icon="component">Preview in UI kit</x-button>
</x-page-header>
<x-alert type="info">Changes are saved as a draft and take effect when published. Every version is kept. Colours are checked for contrast: white text on the primary colour must reach 4.5:1 and the accent must reach 3:1 against white.</x-alert>
<div class="grid">
<x-card title="New version">
<form method="post" enctype="multipart/form-data">@csrf
  <x-input name="state_name" label="State name" :value="$brand['state_name']" required maxlength="80"/>
  <x-input name="board_name" label="Board name" :value="$brand['board_name']" required maxlength="120"/>
  <x-input name="short_name" label="Short name" :value="$brand['short_name']" required maxlength="16" help="Shown beside the logo in the sidebar."/>
  <div class="grid">
    <x-input name="primary" label="Primary colour" type="color" :value="$brand['primary']"/>
    <x-input name="accent" label="Accent colour" type="color" :value="$brand['accent']"/>
  </div>
  <label for="f-report_header">Report header lines (up to four)<textarea id="f-report_header" name="report_header" rows="3">{{ old('report_header', implode("\n", $brand['report_header'])) }}</textarea></label>
  <x-input name="report_footer" label="Report footer text" :value="$brand['report_footer']" maxlength="300"/>
  <x-input name="signatory" label="Default signatory title" :value="$brand['signatory']" maxlength="80"/>
  <x-file name="logo" label="Logo" accept="image/png,image/jpeg,image/webp" help="PNG, JPEG or WebP, up to 512 KB. Re-encoded to PNG, at most 512 pixels."/>
  @if($brand['logo'])<x-checkbox name="remove_logo" label="Remove the current logo"/>@endif
  <x-file name="favicon" label="Favicon" accept="image/png,image/jpeg,image/webp" help="Square PNG, JPEG or WebP, up to 64 KB."/>
  <x-input name="effective" label="Effective from" type="date" :value="today()->toDateString()"/>
  <x-button icon="check">Save draft</x-button>
</form>
</x-card>
<x-card title="Current branding">
  <p>@if($brand['logo'])<img src="/brand/asset/{{ $brand['logo'] }}" alt="Current logo" width="72">@else<span class="crest">{{ mb_substr($brand['short_name'], 0, 2) }}</span>@endif</p>
  <p><strong>{{ $brand['board_name'] }}</strong><br>{{ $brand['state_name'] }} &middot; {{ $brand['short_name'] }}</p>
  <p class="muted">Report header: {{ implode(' / ', $brand['report_header']) ?: 'none' }}<br>Footer: {{ $brand['report_footer'] ?: 'none' }}<br>Signatory: {{ $brand['signatory'] ?: 'none' }}</p>
  <h3>Versions</h3>
  <x-table :headers="['Version', 'State', 'Effective', 'Actions']">
  @foreach($versions as $v)<tr><td>v{{ $v->version }}</td><td><x-badge :type="$v->state === 'published' ? 'success' : ($v->state === 'draft' ? 'warning' : null)">{{ $v->state }}</x-badge></td><td>{{ $v->effective }}</td>
  <td><form method="post" class="inline">@csrf<input type="hidden" name="id" value="{{ $v->id }}">@if($v->state==='draft')<x-button size="sm" name="action" value="publish">Publish</x-button>@endif @if(in_array($v->state,['draft','published']))<x-button size="sm" variant="secondary" name="action" value="archive" data-confirm="Archive this branding version?">Archive</x-button>@endif</form></td></tr>@endforeach
  </x-table>
</x-card>
</div>
@endsection
