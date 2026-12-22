@php $prefix = isset($preview) ? '/admin/website/media/' : '/media/'; $names = ['role' => 'Position', 'address' => 'Address', 'phone' => 'Phone', 'email' => 'Email', 'location' => 'Location', 'progress' => 'Status', 'start' => 'Started', 'finish' => 'Completion', 'value' => 'Figure', 'source' => 'Source', 'as_of' => 'Date of the figure']; @endphp
@if($v->summary)<p class="lead">{{ $v->summary }}</p>@endif
@if($v->options['byline'] ?? null)<p>By {{ $v->options['byline'] }}</p>@endif
@php $facts = array_filter(array_intersect_key($v->options ?? [], $names), fn ($x) => filled($x)); @endphp
@if($facts || $v->lga_id)<dl class="facts">@if($v->lga_id)<div><dt>Local government</dt><dd>{{ DB::table('lgas')->where('id', $v->lga_id)->value('name') }}</dd></div>@endif
@foreach(array_intersect_key($names, $facts) as $field => $label)<div><dt>{{ $label }}</dt><dd>{{ $field === 'value' ? number_format((float) $facts[$field]) : (in_array($field, ['start', 'finish', 'as_of']) ? date('j F Y', strtotime($facts[$field])) : $facts[$field]) }}</dd></div>@endforeach</dl>@endif
@if($v->options['url'] ?? null)<p><a rel="noopener noreferrer" href="{{ $v->options['url'] }}">{{ $v->title }}</a></p>@endif
<div class="rich">{!! $v->html() !!}</div>
@if($v->entry->type === 'video')<a class="player btn" href="{{ config('website.video_hosts')[$v->options['provider']].$v->options['video_id'] }}" rel="noopener noreferrer">Play the video</a>@endif
@foreach($v->media as $asset)
<figure>@if($asset->kind === 'image')<img loading="lazy" src="{{ $prefix.$asset->key }}" srcset="{{ $prefix.$asset->key }}?small=1 640w, {{ $prefix.$asset->key }} 1600w" sizes="(max-width:820px) 92vw,780px" alt="{{ $asset->alt }}">@else<a class="btn" href="{{ $prefix.$asset->key }}" data-pdf>Download PDF &middot; {{ $asset->alt }}</a>@endif
@if($asset->caption)<figcaption>{{ $asset->caption }}</figcaption>@endif</figure>
@endforeach
