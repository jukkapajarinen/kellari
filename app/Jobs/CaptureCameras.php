<?php

namespace App\Jobs;

use App\Models\Camera;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Grabs one still frame from each camera's ONVIF/RTSP stream and stores it,
 * base64-encoded, on the camera's row, so the dashboard can serve a cheap,
 * periodically refreshed snapshot instead of holding a request open to proxy
 * a live stream.
 */
class CaptureCameras implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        foreach (Camera::all() as $camera) {
            $process = new Process([
                config('services.onvif.ffmpeg_binary'),
                '-rtsp_transport', 'tcp',
                // Never files on this machine, whatever the camera answers.
                '-protocol_whitelist', 'rtsp,rtsps,rtp,srtp,tcp,udp,tls,crypto',
                '-i', $camera->stream_url,
                '-frames:v', '1',
                '-vf', "scale='min(iw,{$camera->max_width})':-2",
                '-q:v', (string) $camera->quality,
                '-f', 'image2pipe',
                '-vcodec', 'mjpeg',
                'pipe:1',
            ]);
            $process->setTimeout(30);

            try {
                $process->mustRun();

                $camera->snapshot = base64_encode($process->getOutput());
                $camera->snapshot_captured_at = now();
                $camera->save();

                Log::info("Captured snapshot for camera {$camera->name}.");
            } catch (ProcessFailedException|ProcessTimedOutException $e) {
                Log::error("Failed to capture snapshot for camera {$camera->name}: {$this->reason($e)}");
            }
        }
    }

    /**
     * What went wrong in one line. The exception's own message has the whole
     * command in it, and with that the camera's password.
     */
    private function reason(ProcessFailedException|ProcessTimedOutException $e): string
    {
        if ($e instanceof ProcessTimedOutException) {
            return 'No picture within 30 seconds';
        }

        $output = $e->getProcess()->getErrorOutput();
        $answer = preg_match('/method \w+ failed: (\d{3})/', $output, $match) ? (int) $match[1] : null;

        return match (true) {
            // Some cameras say 406 to a wrong password.
            in_array($answer, [401, 403, 406], true) => "The camera refused the login ({$answer}). Check the user and password in the stream URL",
            in_array($answer, [404, 454], true) => "The camera has no stream at this address ({$answer})",
            str_contains($output, 'Connection refused') => 'The camera refused the connection. Check the port',
            (bool) preg_match('/No route to host|timed out/', $output) => "The camera can't be reached. Check that it is on, and its address",
            default => preg_replace('~://\S*@~', '://', collect(explode("\n", trim($output)))->last()) ?: "ffmpeg stopped with exit code {$e->getProcess()->getExitCode()}",
        };
    }
}
