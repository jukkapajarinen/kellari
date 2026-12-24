<?php

namespace App\Http\Controllers;

use App\Models\Sensor;
use App\Services\ActionLog;
use App\Services\ActivityLog;
use Illuminate\Http\Request;

class SensorController
{
    private const MAC = 'regex:/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/iD';

    private const MESSAGES = ['mac.regex' => 'The MAC address must look like A4:C1:38:00:00:00.'];

    /**
     * Display the sensor list along with the add-sensor form.
     */
    public function list()
    {
        $sensors = Sensor::with('latestData')->orderBy('order')->get();

        return view('sensors', [
            'sensors' => $sensors,
            'logEntries' => ActivityLog::latestEntriesFor($sensors->pluck('mac')->all()),
        ]);
    }

    /**
     * Store a newly created sensor in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'mac' => ['required', 'string', self::MAC, 'unique:sensors,mac'],
        ], self::MESSAGES);

        $nextOrder = (int) Sensor::max('order') + 1;

        $sensor = Sensor::create($request->only('name', 'mac') + ['reachable' => false, 'order' => $nextOrder]);

        ActionLog::record("Added sensor {$sensor->name} ({$sensor->mac})");

        return redirect()->route('sensors.list')->with('success', 'Sensor added successfully.');
    }

    /**
     * Update an existing sensor's name/MAC address in storage.
     */
    public function update(Request $request, Sensor $sensor)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'mac' => ['required', 'string', self::MAC, 'unique:sensors,mac,'.$sensor->id],
        ], self::MESSAGES);

        $old = $sensor->getAttributes();
        $sensor->update($request->only('name', 'mac'));

        $changes = ActionLog::changes($old, $sensor->getAttributes(), ['name' => 'name', 'mac' => 'MAC']);
        ActionLog::record($changes ? "Edited sensor {$old['name']} ({$changes})" : "Saved sensor {$old['name']} without changes");

        return redirect()->route('sensors.list')->with('success', 'Sensor updated successfully.');
    }

    /**
     * Move the given sensor one place earlier in the list.
     */
    public function moveUp(Sensor $sensor)
    {
        $previous = Sensor::where('order', '<', $sensor->order)->orderBy('order', 'desc')->first();

        if ($previous) {
            $this->swapOrder($sensor, $previous);
            ActionLog::record("Moved sensor {$sensor->name} up");
        }

        return redirect()->route('sensors.list');
    }

    /**
     * Move the given sensor one place later in the list.
     */
    public function moveDown(Sensor $sensor)
    {
        $next = Sensor::where('order', '>', $sensor->order)->orderBy('order')->first();

        if ($next) {
            $this->swapOrder($sensor, $next);
            ActionLog::record("Moved sensor {$sensor->name} down");
        }

        return redirect()->route('sensors.list');
    }

    /**
     * Swap the order values of two sensors.
     */
    private function swapOrder(Sensor $a, Sensor $b)
    {
        [$orderA, $orderB] = [$a->order, $b->order];

        $a->update(['order' => $orderB]);
        $b->update(['order' => $orderA]);
    }

    /**
     * Remove the given sensor from storage.
     */
    public function destroy(Sensor $sensor)
    {
        $sensor->delete();
        ActionLog::record("Removed sensor {$sensor->name} ({$sensor->mac})");

        return redirect()->route('sensors.list')->with('success', 'Sensor removed successfully.');
    }
}
