<div class="grid">
@foreach($e->fields($form,$unit??null) as $key=>$rule)
@continue(($onlyExtra??false)&&!str_starts_with($key,'x_'))
@continue($form==='learner'&&$key==='admission')
@php
$required=str_starts_with($rule,'!');
$spec=ltrim($rule,'!');
$custom=str_starts_with($key,'x_')?$refs->firstWhere('code',substr($key,2)):null;
$value=old($key,$values[$key]??'');
@endphp
<label @if($custom?->scope_id) data-scope="{{ $custom->scope_id }}" @endif>{{ $custom?->section }} {{ $custom?->name??ucfirst(str_replace('_',' ',$key)) }} {{ $required?'*':'' }}
@if($custom?->help)<small>{{ $custom->help }}</small>@endif
@if(in_array($custom?->format,['single','multiple']))
<select name="{{ $key }}{{ $custom->format==='multiple'?'[]':'' }}" @if($custom->format==='multiple') multiple @endif @required($required)>
@foreach(json_decode($custom->choices,true) as $choice)<option @selected(in_array($choice,is_array($value)?$value:explode('|',(string)$value),true))>{{ $choice }}</option>@endforeach</select>
@elseif($custom?->format==='long')<textarea name="{{ $key }}" @required($required)>{{ $value }}</textarea>
@elseif($custom?->format==='boolean')<select name="{{ $key }}" @required($required)><option value="">Select</option><option value="0" @selected($value==='0')>No</option><option value="1" @selected($value==='1')>Yes</option></select>
@elseif(str_starts_with($spec,'@'))
<select name="{{ $key }}" @required($required)><option value="">Select</option>
@foreach($refs->where('active',1)->whereIn('type',explode('|',substr($spec,1))) as $o)
<option value="{{ $o->code }}" @selected($value==$o->id||$value===$o->code||(!$value&&$o->type==='session'&&$o->eligible))>{{ $o->name }} {{ $o->parent_id?' / '.$refs[$o->parent_id]->name:'' }}</option>
@endforeach</select>
@elseif($key==='class_id')
<select name="class_id" @required($required)><option value="">Select class</option>@foreach($classes as $c)<option value="{{ $c->id }}">{{ $c->name }} / {{ $refs[$c->session]->name }} / {{ $units->get($c->unit_id)?->name }}</option>@endforeach</select>
@elseif($spec==='boolean')<input type="checkbox" name="{{ $key }}" value="1">
@else<input name="{{ $key }}" type="{{ str_starts_with($spec,'date')?'date':($key==='email'?'email':'text') }}" value="{{ $value }}" @required($required)>
@endif</label>
@endforeach</div>
