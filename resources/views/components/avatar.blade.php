@props(['name', 'size' => null, 'photo' => null])
<span {{ $attributes->class(['avatar', 'avatar-sm' => $size === 'sm', 'has-photo' => $photo]) }} aria-hidden="true">@if($photo)<img src="{{ $photo }}" alt="">@else{{ App\Ui::initials($name) }}@endif</span>
