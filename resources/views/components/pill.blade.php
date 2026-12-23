@props(['tone' => 'dim', 'icon' => null])
<span class="pill {{ $tone === 'dim' ? 'dim' : "tone-{$tone}" }}">@if ($icon)<x-icon :name="$icon" style="width:.875rem;height:.875rem"/>@endif{{ $slot }}</span>
