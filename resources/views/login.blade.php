@extends('layouts.guest')

@section('title', 'Login')

@section('content')
    <form method="POST" action="{{ route('login') }}" class="space-y-4">
        @csrf

        @foreach ($errors->all() as $message)
            <div class="note tone-bad"><svg class="icon" aria-hidden="true"><use href="/icons.svg#warning"/></svg><div>{{ $message }}</div></div>
        @endforeach

        <div>
            <label for="username" class="label">{{ __('Username') }}</label>
            <input id="username" class="input" type="text" name="username" value="{{ is_string(old('username')) ? old('username') : '' }}" required autofocus autocapitalize="none" autocomplete="username">
        </div>

        <div>
            <label for="password" class="label">{{ __('Password') }}</label>
            <input id="password" class="input" type="password" name="password" required autocomplete="current-password">
        </div>

        <button type="submit" class="btn w-full">{{ __('Log in') }}</button>
    </form>
@endsection
