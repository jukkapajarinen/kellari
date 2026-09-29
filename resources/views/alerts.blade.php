@extends('layouts.app')

@section('title', 'Alerts')

@section('content')
    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="p-4 text-sm text-green-700 bg-green-100 border border-green-300 rounded-lg flex items-center gap-2">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                    {{ session('success') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="p-4 text-sm text-red-700 bg-red-100 border border-red-300 rounded-lg flex items-start gap-2">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
                    <ul class="list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="GET" action="{{ route('alerts.list') }}" class="flex flex-wrap items-center gap-3">
                <label for="alert-type" class="text-sm font-medium text-gray-700">Show</label>
                <select id="alert-type" name="type" onchange="this.form.submit()" class="block appearance-none border border-gray-400 bg-white px-3 py-2 pr-8 text-sm text-gray-900 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500 rounded-md shadow-sm">
                    <option value="">All alerts</option>
                    @foreach (\App\Models\Alert::TYPES as $key => $definition)
                        <option value="{{ $key }}" @selected($type === $key)>{{ $definition['label'] }}</option>
                    @endforeach
                </select>
                <noscript>
                    <button type="submit" class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700">Filter</button>
                </noscript>
                <span class="text-sm text-gray-500">{{ $alerts->total() }} {{ Str::plural('alert', $alerts->total()) }}</span>
            </form>

            <div class="bg-gray-100 rounded-xl shadow-sm ring-1 ring-gray-300 overflow-hidden">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead>
                        <tr class="bg-gray-800">
                            <th class="px-6 py-3 text-left text-xs font-medium text-white uppercase tracking-wider">Time</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-white uppercase tracking-wider">Type</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-white uppercase tracking-wider">Source</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-white uppercase tracking-wider">Message</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-white uppercase tracking-wider">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse($alerts as $alert)
                            @php $isNew = in_array($alert->id, $newIds); @endphp
                            <tr class="{{ $isNew ? 'bg-yellow-50' : '' }} hover:bg-white transition-colors">
                                <td class="px-6 py-3 text-sm text-gray-500 whitespace-nowrap">
                                    {{ $alert->created_at->format('d.m.Y - H:i:s') }}
                                    @if ($isNew)
                                        <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">New</span>
                                    @endif
                                </td>
                                <td class="px-6 py-3 text-sm font-medium text-gray-900 whitespace-nowrap">{{ $alert->type_label }}</td>
                                <td class="px-6 py-3 text-sm text-gray-700">{{ $alert->source_name }}</td>
                                <td class="px-6 py-3 text-sm text-gray-500">{{ $alert->message }}</td>
                                <td class="px-6 py-3 text-sm whitespace-nowrap">
                                    @if ($alert->resolved_at)
                                        <span class="text-gray-500" title="Resolved {{ $alert->resolved_at->format('d.m.Y - H:i:s') }}">Resolved {{ $alert->resolved_at->format('d.m.Y - H:i') }}</span>
                                    @else
                                        <span class="font-medium text-red-600">Active</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-10 text-center text-sm text-gray-500">No alerts recorded.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($alerts->hasPages())
                <div>
                    {{ $alerts->onEachSide(1)->links() }}
                </div>
            @endif

            <div class="bg-gray-100 rounded-xl shadow-sm ring-1 ring-gray-300 overflow-hidden">
                <form method="POST" action="{{ route('alerts.settings.update', array_filter(['type' => $type])) }}">
                    @csrf
                    @method('PUT')

                    <table class="min-w-full divide-y divide-gray-200">
                        <thead>
                            <tr class="bg-gray-800">
                                <th class="px-6 py-3 text-left text-xs font-medium text-white uppercase tracking-wider">Alert</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-white uppercase tracking-wider">Enabled</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-white uppercase tracking-wider">Threshold</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @foreach (\App\Models\Alert::TYPES as $key => $definition)
                                @php $setting = $settings[$key]; @endphp
                                <tr class="hover:bg-white transition-colors">
                                    <td class="px-6 py-3 text-sm font-medium text-gray-900">{{ $definition['label'] }}</td>
                                    <td class="px-6 py-3 text-sm">
                                        <input type="hidden" name="settings[{{ $key }}][enabled]" value="0">
                                        <input type="checkbox" name="settings[{{ $key }}][enabled]" value="1" @checked(old("settings.{$key}.enabled", $setting->enabled)) class="w-4 h-4 rounded border-gray-400 text-indigo-600 focus:ring-indigo-500">
                                    </td>
                                    <td class="px-6 py-3 text-sm text-gray-500">
                                        <label class="flex items-center gap-2">
                                            <span class="w-48">{{ $definition['threshold_label'] }}</span>
                                            <input type="number" name="settings[{{ $key }}][threshold]" value="{{ old("settings.{$key}.threshold", $setting->threshold) }}" min="{{ $definition['min'] }}" max="{{ $definition['max'] }}" step="{{ $definition['step'] }}" required class="block w-24 appearance-none border border-gray-300 focus:border-indigo-500 bg-white px-2 py-1 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 rounded-md">
                                            <span>{{ $definition['unit'] }}</span>
                                        </label>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    <div class="p-4 flex justify-end border-t border-gray-200">
                        <button type="submit" class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:bg-gray-700 active:bg-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150 whitespace-nowrap">
                            {{ __('Save Settings') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
