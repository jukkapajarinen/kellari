<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\AlertSetting;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AlertController
{
    /**
     * Display recorded alerts, newest first, along with the alert settings.
     * Viewing the list marks every alert as seen.
     */
    public function list(Request $request)
    {
        $type = $request->query('type');

        if (! array_key_exists((string) $type, Alert::TYPES)) {
            $type = null;
        }

        $alerts = Alert::when($type, fn ($query) => $query->where('type', $type))
            ->latest()
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        // Capture which rows are new before they're marked seen, so they can
        // still be highlighted on this visit.
        $newIds = $alerts->getCollection()->whereNull('seen_at')->pluck('id')->all();

        Alert::unseen()->update(['seen_at' => now()]);

        return view('alerts', [
            'alerts' => $alerts,
            'newIds' => $newIds,
            'type' => $type,
            'settings' => AlertSetting::allByType(),
        ]);
    }

    /**
     * Update the on/off state and threshold of every alert type.
     */
    public function updateSettings(Request $request)
    {
        $rules = [];

        foreach (Alert::TYPES as $type => $definition) {
            $rules["settings.{$type}.enabled"] = 'nullable|boolean';
            $rules["settings.{$type}.threshold"] = ['required', 'numeric', "min:{$definition['min']}", "max:{$definition['max']}"];
        }

        $validated = $request->validate($rules, [], collect(Alert::TYPES)
            ->mapWithKeys(fn (array $definition, string $type) => ["settings.{$type}.threshold" => "{$definition['label']} threshold"])
            ->all());

        foreach (Alert::TYPES as $type => $definition) {
            AlertSetting::updateOrCreate(['type' => $type], [
                'enabled' => (bool) ($validated['settings'][$type]['enabled'] ?? false),
                'threshold' => $validated['settings'][$type]['threshold'],
            ]);
        }

        return redirect()->route('alerts.list', $request->only('type'))->with('success', 'Alert settings saved.');
    }
}
