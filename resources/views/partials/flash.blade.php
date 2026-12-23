@if (session('success'))
    <div class="note tone-ok"><x-icon name="check"/><div>{{ session('success') }}</div></div>
@endif

@foreach (['default', 'apply'] as $bag)
    @if ($errors->getBag($bag)->any())
        <div class="note tone-bad">
            <x-icon name="warning"/>
            <ul>
                @foreach ($errors->getBag($bag)->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
@endforeach
