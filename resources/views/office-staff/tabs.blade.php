@php $at = isset($f['office']) ? '?office='.$f['office'] : ''; @endphp
<nav class="tabs" aria-label="Management staff"><a href="/office-staff{{ $at }}" @if($on === 'people') aria-current="page" @endif>People</a><a href="/office-staff/departments{{ $at }}" @if($on === 'departments') aria-current="page" @endif>Figures by department</a>
@if($canAdd)<a href="/staff/logins{{ isset($f['office']) ? '?school='.$f['office'] : '' }}">Logins</a>@endif
@if(App\Ops::root('references.manage'))<a href="/staff-lists#subeb-department">Departments and designations</a>@endif</nav>
