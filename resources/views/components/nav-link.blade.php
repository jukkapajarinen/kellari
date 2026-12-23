@props(['route', 'icon', 'active' => null])
@php $isActive = request()->routeIs($active ?? $route); @endphp
<a href="{{ route($route) }}" class="nav {{ $isActive ? 'on' : '' }}" @if ($isActive) aria-current="page" @endif><x-icon :name="$icon"/>{{ $slot }}</a>
