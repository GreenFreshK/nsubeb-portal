{{-- One board member or director. $v: the published entry. --}}
<a class="person" href="/read/{{ $v->entry->slug }}"><span class="pic">@if($image = $v->cover())<img loading="lazy" src="/media/{{ $image->key }}?small=1" width="400" height="500" alt="{{ $image->alt }}">@else<span class="initials" aria-hidden="true">{{ App\Ui::initials(preg_replace('/^(\S+\.\s+)+|\(.*$/', '', $v->title)) }}</span>@endif</span>
<strong>{{ $v->title }}</strong><span class="role">{{ $v->options['role'] ?? '' }}</span></a>
