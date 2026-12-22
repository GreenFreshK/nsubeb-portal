{{-- One department, with who leads it when a leader names it. --}}
<a class="dept" href="/read/{{ $v->entry->slug }}"><span class="badge"><x-site-icon :i="$v->options['icon'] ?? 'building-2'"/></span><h3>{{ $v->title }}</h3><p>{{ $v->summary }}</p>
@if($led = $heads[$v->entry->slug] ?? null)<span class="led">@if($image = $led->cover())<img loading="lazy" src="/media/{{ $image->key }}?small=1" width="44" height="44" alt="">@endif<span><strong>{{ $led->title }}</strong>{{ \Illuminate\Support\Str::before($led->options['role'] ?? '', ',') }}</span></span>@endif</a>
