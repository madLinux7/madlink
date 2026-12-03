@if($avatarBreakpointClass !== null && $avatarBreakpoints !== [])
    <style data-avatar-breakpoints>
        @foreach($avatarBreakpoints as $breakpoint)
            @media (max-width: {{ $breakpoint['x'] }}px) {
                .madlink-page .{{ $avatarBreakpointClass }}[data-preview-profile-image],
                .madlink-page .{{ $avatarBreakpointClass }}[data-preview-profile-wrapper] {
                    max-width: {{ $breakpoint['max-width'] }}px;
                    max-height: {{ $breakpoint['max-height'] }}px;
                }
            }
        @endforeach
    </style>
@endif
