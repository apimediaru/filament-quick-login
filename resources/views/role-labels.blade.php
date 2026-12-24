@if ($labels !== [])
    <span class="fi-quick-login-roles" @isset($labelId) id="{{ $labelId }}" @endisset>
        @foreach ($labels as $label){{ $label }}@unless ($loop->last), @endunless @endforeach
    </span>
@endif
