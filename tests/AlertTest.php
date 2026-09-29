<?php

namespace Tests;

use App\Models\Alert;
use App\Models\AlertSetting;
use App\Models\Camera;
use App\Models\Sensor;
use App\Models\User;
use App\Services\AlertMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;

class AlertTest extends TestCase
{
    use RefreshDatabase;

    private function sensor(): Sensor
    {
        return Sensor::create(['name' => 'Kitchen', 'mac' => 'AA:BB:CC:DD:EE:FF', 'reachable' => true, 'order' => 0]);
    }

    private function camera(): Camera
    {
        return Camera::create(['name' => 'Yard', 'stream_url' => 'rtsp://example', 'max_width' => 960, 'quality' => 5, 'order' => 0]);
    }

    public function test_repeated_readings_do_not_duplicate_alerts(): void
    {
        $sensor = $this->sensor();

        foreach ([85.0, 85.0, 86.5] as $humidity) {
            (new AlertMonitor())->checkSensorReading($sensor, 50, 20, $humidity);
        }

        $this->assertSame(1, Alert::where('type', Alert::HUMIDITY_HIGH)->count());
        $this->assertSame(1, Alert::count());
    }

    public function test_alert_is_resolved_and_rearmed_when_condition_clears(): void
    {
        $sensor = $this->sensor();

        (new AlertMonitor())->checkSensorReading($sensor, 50, -2, 50);
        (new AlertMonitor())->checkSensorReading($sensor, 50, 5, 50);

        $this->assertNotNull(Alert::first()->resolved_at);

        (new AlertMonitor())->checkSensorReading($sensor, 50, -1, 50);

        $this->assertSame(2, Alert::where('type', Alert::TEMPERATURE_LOW)->count());
        $this->assertSame(1, Alert::active()->count());
    }

    public function test_disabled_alert_type_does_not_fire_and_thresholds_apply(): void
    {
        $sensor = $this->sensor();

        AlertSetting::where('type', Alert::BATTERY_LOW)->update(['enabled' => false]);
        AlertSetting::where('type', Alert::TEMPERATURE_HIGH)->update(['threshold' => 25]);

        (new AlertMonitor())->checkSensorReading($sensor, 5, 30, 50);

        $this->assertSame([Alert::TEMPERATURE_HIGH], Alert::pluck('type')->all());
    }

    public function test_camera_unreachable_alert_needs_threshold_attempts(): void
    {
        $camera = $this->camera();

        foreach ([1, 2] as $attempts) {
            $camera->failed_attempts = $attempts;
            (new AlertMonitor())->checkCameraReachability($camera);
        }
        $this->assertSame(0, Alert::count());

        foreach ([3, 4] as $attempts) {
            $camera->failed_attempts = $attempts;
            (new AlertMonitor())->checkCameraReachability($camera);
        }
        $this->assertSame(1, Alert::where('type', Alert::CAMERA_UNREACHABLE)->count());

        $camera->failed_attempts = 0;
        (new AlertMonitor())->checkCameraReachability($camera);
        $this->assertSame(0, Alert::active()->count());
    }

    public function test_camera_motion_alert(): void
    {
        $camera = $this->camera();

        (new AlertMonitor())->checkCameraMotion($camera, null);
        (new AlertMonitor())->checkCameraMotion($camera, 1.0);
        $this->assertSame(0, Alert::count());

        (new AlertMonitor())->checkCameraMotion($camera, 12.0);
        (new AlertMonitor())->checkCameraMotion($camera, 20.0);
        $this->assertSame(1, Alert::where('type', Alert::CAMERA_MOTION)->count());
    }

    public function test_alerts_page_paginates_filters_and_marks_seen(): void
    {
        $sensor = $this->sensor();

        foreach (range(1, 55) as $i) {
            Alert::create(['type' => Alert::BATTERY_LOW, 'source_type' => $sensor->getMorphClass(), 'source_id' => $sensor->id, 'source_name' => 'Kitchen', 'message' => "battery {$i}"]);
        }
        Alert::create(['type' => Alert::HUMIDITY_HIGH, 'source_type' => $sensor->getMorphClass(), 'source_id' => $sensor->id, 'source_name' => 'Kitchen', 'message' => 'humid']);

        $user = User::factory()->create();

        $this->actingAs($user)->get('/dashboard')->assertSee('(56)');

        $response = $this->actingAs($user)->get('/alerts');
        $response->assertOk();
        $this->assertSame(50, $response->viewData('alerts')->count());
        $this->assertSame(2, $response->viewData('alerts')->lastPage());
        $this->assertSame(0, Alert::unseen()->count());

        $filtered = $this->actingAs($user)->get('/alerts?type=' . Alert::HUMIDITY_HIGH);
        $this->assertSame(['humid'], $filtered->viewData('alerts')->pluck('message')->all());
    }

    public function test_settings_can_be_updated(): void
    {
        $settings = collect(Alert::TYPES)->map(fn ($d) => ['enabled' => '1', 'threshold' => $d['threshold']])->all();
        $settings[Alert::HUMIDITY_HIGH] = ['enabled' => '0', 'threshold' => 75];

        $this->actingAs(User::factory()->create())
            ->put('/alerts/settings', ['settings' => $settings])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/alerts');

        $setting = AlertSetting::where('type', Alert::HUMIDITY_HIGH)->first();
        $this->assertFalse($setting->enabled);
        $this->assertSame(75.0, $setting->threshold);
    }
}
