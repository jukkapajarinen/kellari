<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\AlertSetting;
use App\Models\Camera;
use App\Models\Sensor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Turns sensor readings and camera capture results into rows in the alerts
 * table. Alerts are edge-triggered: one is recorded when its condition starts
 * holding for a given sensor/camera, stays open while the condition keeps
 * holding (so repeated identical readings don't add rows), and is resolved
 * once the condition clears, which re-arms it for the next occurrence.
 */
class AlertMonitor
{
    /** @var Collection<string, AlertSetting> */
    private Collection $settings;

    public function __construct()
    {
        $this->settings = AlertSetting::allByType();
    }

    public function checkSensorReading(Sensor $sensor, float $battery, float $temperature, float $humidity): void
    {
        $this->evaluate(Alert::BATTERY_LOW, $sensor, $battery,
            fn (float $threshold) => $battery < $threshold,
            fn (float $threshold) => "Battery at {$battery}% is below {$threshold}%");

        $this->evaluate(Alert::HUMIDITY_LOW, $sensor, $humidity,
            fn (float $threshold) => $humidity < $threshold,
            fn (float $threshold) => "Humidity at {$humidity}% is under {$threshold}%");

        $this->evaluate(Alert::HUMIDITY_HIGH, $sensor, $humidity,
            fn (float $threshold) => $humidity > $threshold,
            fn (float $threshold) => "Humidity at {$humidity}% is over {$threshold}%");

        $this->evaluate(Alert::TEMPERATURE_LOW, $sensor, $temperature,
            fn (float $threshold) => $temperature < $threshold,
            fn (float $threshold) => "Temperature at {$temperature} °C is under {$threshold} °C");

        $this->evaluate(Alert::TEMPERATURE_HIGH, $sensor, $temperature,
            fn (float $threshold) => $temperature > $threshold,
            fn (float $threshold) => "Temperature at {$temperature} °C is over {$threshold} °C");
    }

    /**
     * @param  float|null  $changedPercent  share of pixels that changed since the previous capture, or null when there is nothing to compare against
     */
    public function checkCameraMotion(Camera $camera, ?float $changedPercent): void
    {
        if ($changedPercent === null) {
            return;
        }

        $rounded = round($changedPercent, 1);

        $this->evaluate(Alert::CAMERA_MOTION, $camera, $rounded,
            fn (float $threshold) => $changedPercent >= $threshold,
            fn (float $threshold) => "Movement detected ({$rounded}% of the image changed)");
    }

    public function checkCameraReachability(Camera $camera): void
    {
        $attempts = $camera->failed_attempts;

        $this->evaluate(Alert::CAMERA_UNREACHABLE, $camera, $attempts,
            fn (float $threshold) => $attempts >= $threshold,
            fn () => "Camera not reachable after {$attempts} attempts");
    }

    /**
     * Open an alert when the condition starts to hold and resolve it when it
     * stops. A disabled alert type resolves any alert it left open.
     *
     * @param  callable(float): bool  $condition
     * @param  callable(float): string  $message
     */
    private function evaluate(string $type, Model $source, ?float $value, callable $condition, callable $message): void
    {
        $setting = $this->settings[$type];

        $active = Alert::active()
            ->where('type', $type)
            ->whereMorphedTo('source', $source)
            ->first();

        $triggered = $setting->enabled && $condition($setting->threshold);

        if ($triggered && ! $active) {
            $alert = Alert::create([
                'type' => $type,
                'source_type' => $source->getMorphClass(),
                'source_id' => $source->getKey(),
                'source_name' => $source->name,
                'message' => $message($setting->threshold),
                'value' => $value,
            ]);

            Log::warning("Alert {$alert->type_label} for {$source->name}: {$alert->message}");
        } elseif (! $triggered && $active) {
            $active->update(['resolved_at' => now()]);
        }
    }
}
