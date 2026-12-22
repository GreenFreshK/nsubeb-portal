{{-- Customer service button, on the public website and in the portal. Without a script it is a link to /chat. --}}
@php $chat = App\Support::widget(); @endphp
@if($chat)
<link rel="stylesheet" href="/chat.css"><script defer src="/chat.js"></script>
<div class="wc-box" data-chat="button" data-title="{{ $chat['title'] }}" data-has="{{ $chat['has'] ? 1 : '' }}">
<a class="wc-launch" href="/chat" role="button" aria-expanded="false" aria-label="{{ $chat['title'] }}"><svg class="wc-i" aria-hidden="true"><use href="/vendor/lucide/icons.svg#message-circle"></use></svg><span class="wc-word">Chat with us</span></a>
</div>
@endif
