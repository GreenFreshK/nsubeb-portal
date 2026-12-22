<div class="quick">
@foreach(['/login' => ['Learn online', 'Lessons, e-library, practice and results', 'book-open'], '/chairman' => ['Welcome message', 'From the Executive Chairman', 'message-circle'], '/verify' => ['Check a certificate', 'Confirm a pupil’s certificate', 'shield'], '/contact' => ['Reach the Board', 'Address, phone and live chat', 'phone']] as $url => [$label, $words, $icon])
<a href="{{ $url }}"><span class="badge"><x-site-icon :i="$icon"/></span><span><strong>{{ $label }}</strong><small>{{ $words }}</small></span></a>
@endforeach
</div>
