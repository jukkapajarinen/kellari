<?php

namespace App\Jobs;

use App\Models\Camera;
use App\Services\AlertMonitor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Grabs one still frame from each camera's ONVIF/RTSP stream and stores it,
 * base64-encoded, on the camera's row, so the dashboard can serve a cheap,
 * periodically refreshed snapshot instead of holding a request open to proxy
 * a live stream.
 *
 * Each capture is also compared against the previous one to detect movement,
 * and consecutive failures are counted to detect an unreachable camera.
 */
class CaptureCameras implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Size of the grayscale thumbnail compared between captures.
     */
    private const MOTION_WIDTH = 64;
    private const MOTION_HEIGHT = 48;

    /**
     * How much a thumbnail pixel's brightness (0-255) must change to count
     * as changed, so sensor noise and JPEG artifacts are ignored.
     */
    private const MOTION_PIXEL_DELTA = 30;

    public function handle(): void
    {
        $alerts = new AlertMonitor();

        foreach (Camera::all() as $camera) {
            $process = new Process([
                config('services.onvif.ffmpeg_binary'),
                '-rtsp_transport', 'tcp',
                '-i', $camera->stream_url,
                '-frames:v', '1',
                '-vf', "scale='min(iw,{$camera->max_width})':-2",
                '-q:v', (string) $camera->quality,
                '-f', 'image2pipe',
                '-vcodec', 'mjpeg',
                'pipe:1',
            ]);
            $process->setTimeout(15);

            try {
                $process->mustRun();

                $camera->snapshot = base64_encode($process->getOutput());
                $camera->snapshot_captured_at = now();
                $camera->failed_attempts = 0;

                $frame = $this->motionFrame($process->getOutput());
                $previous = $camera->motion_frame !== null ? base64_decode($camera->motion_frame) : null;
                $changedPercent = $frame !== null && $previous !== null ? $this->changedPercent($previous, $frame) : null;
                $camera->motion_frame = $frame !== null ? base64_encode($frame) : null;

                $camera->save();

                Log::info("Captured snapshot for camera {$camera->name}.");

                $alerts->checkCameraMotion($camera, $changedPercent);
            } catch (ProcessFailedException $e) {
                $camera->failed_attempts++;
                $camera->save();

                Log::error("Failed to capture snapshot for camera {$camera->name}: {$e->getMessage()}");
            }

            $alerts->checkCameraReachability($camera);
        }
    }

    /**
     * Shrink a JPEG snapshot into a tiny raw grayscale frame for motion
     * comparison. Done with ffmpeg rather than GD so no extra PHP extension
     * is needed.
     */
    private function motionFrame(string $jpeg): ?string
    {
        $process = new Process([
            config('services.onvif.ffmpeg_binary'),
            '-loglevel', 'error',
            '-f', 'image2pipe',
            '-i', 'pipe:0',
            '-vf', 'scale=' . self::MOTION_WIDTH . ':' . self::MOTION_HEIGHT . ',format=gray',
            '-f', 'rawvideo',
            'pipe:1',
        ]);
        $process->setInput($jpeg);
        $process->setTimeout(10);
        $process->run();

        $frame = $process->getOutput();

        return $process->isSuccessful() && strlen($frame) === self::MOTION_WIDTH * self::MOTION_HEIGHT ? $frame : null;
    }

    /**
     * Percentage of pixels whose brightness changed noticeably between two
     * frames of equal size.
     */
    private function changedPercent(string $previous, string $current): ?float
    {
        $length = strlen($current);

        if ($length === 0 || strlen($previous) !== $length) {
            return null;
        }

        $changed = 0;

        for ($i = 0; $i < $length; $i++) {
            if (abs(ord($current[$i]) - ord($previous[$i])) > self::MOTION_PIXEL_DELTA) {
                $changed++;
            }
        }

        return $changed / $length * 100;
    }
}
