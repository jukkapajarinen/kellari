@props(['name'])
<svg {{ $attributes->class('icon') }} viewBox="0 0 24 24" aria-hidden="true">
    @switch($name)
        @case('dashboard') <path d="M4 4h7v9H4zM13 4h7v5h-7zM13 11h7v9h-7zM4 15h7v5H4z"/> @break
        @case('disk') <rect x="3" y="4" width="18" height="7" rx="2"/><rect x="3" y="13" width="18" height="7" rx="2"/><path d="M7 7.5h.01M7 16.5h.01M11 7.5h6M11 16.5h6"/> @break
        @case('share') <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/> @break
        @case('file') <path d="M6 3h8l4 4v14H6zM14 3v4h4"/> @break
        @case('sensor') <path d="M14 14V5a2 2 0 0 0-4 0v9a4 4 0 1 0 4 0zM12 9v8"/> @break
        @case('camera') <rect x="3" y="6" width="12" height="12" rx="2"/><path d="m15 11 6-4v10l-6-4z"/> @break
        @case('lock') <rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/> @break
        @case('unlock') <rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 7.5-2"/> @break
        @case('check') <path d="m5 13 4 4L19 7"/> @break
        @case('warning') <path d="M12 4 2.8 19.5h18.4zM12 10v4M12 17h.01"/> @break
        @case('chevron') <path d="m9 6 6 6-6 6"/> @break
        @case('menu') <path d="M4 6h16M4 12h16M4 18h16"/> @break
    @endswitch
</svg>
