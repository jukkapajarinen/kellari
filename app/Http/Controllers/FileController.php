<?php

namespace App\Http\Controllers;

use App\Nas\Share;
use App\Services\ActionLog;
use App\Services\FileBrowser;
use App\Services\Shares;
use App\Services\StorageInspector;
use App\Support\Bytes;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The file browser: look around in the shares, download and upload.
 *
 * The paths are called "folder" and "file" because bootstrap/app.php keeps
 * those two from being trimmed: file names may start or end with a space.
 */
class FileController
{
    public function __construct(private FileBrowser $files, private Shares $shares, private StorageInspector $storage)
    {
    }

    /**
     * A folder in a share, or without one the shares themselves.
     */
    public function show(Request $request)
    {
        $folder = $this->path($request, 'folder');

        if ($folder === '') {
            return $this->shares();
        }

        $directory = $this->files->resolve($folder);
        abort_if($directory === null || ! is_dir($directory), 404);

        $shares = $this->files->sharesOf($directory);
        $mounted = $this->mounted($shares)->isNotEmpty();
        $entries = $mounted ? $this->files->list($directory) : null;

        return view('folder', [
            'folder' => $directory,
            // The outermost one, so that every folder in the path can be opened.
            'share' => $shares->sortBy(fn (Share $share) => strlen(realpath($share->path)))->first(),
            'mounted' => $mounted,
            'entries' => $entries,
            'total' => $entries !== null ? $this->files->totals($entries) : null,
            'uploadProblem' => $this->uploadProblem($directory),
        ]);
    }

    private function shares()
    {
        $shares = $this->shares->all();
        $mounted = $this->mounted($shares);
        $entries = $shares->mapWithKeys(fn (Share $share) => [
            $share->id => $mounted->contains($share) ? $this->files->list($share->path) : null,
        ]);

        return view('files', [
            'shares' => $shares,
            'mounted' => $mounted,
            'totals' => $entries->map(fn (?array $list) => $list === null ? null : $this->files->totals($list)),
            // A folder that is shared more than once counts once.
            'total' => $this->files->totals($shares->unique('path')->flatMap(fn (Share $share) => $entries[$share->id] ?? [])->all()),
        ]);
    }

    public function download(Request $request)
    {
        $file = $this->path($request, 'file');
        $path = $this->files->resolve($file);
        abort_if($path === null || ! is_file($path), 404);
        abort_if($this->mounted($this->files->sharesOf($path))->isEmpty(), 403, 'Drive not mounted');
        abort_unless(is_readable($path), 403, "Kellari can't read this file.");

        // Players and download managers ask for a file in many parts.
        if (! $request->isMethod('HEAD') && in_array($request->header('Range', 'bytes=0-'), ['', 'bytes=0-'], true)) {
            ActionLog::record("Downloaded {$path}");
        }

        // A large file on a fast network can use up PHP's time limit.
        set_time_limit(0);

        $name = str_replace(['/', '\\'], '_', mb_scrub(basename($file)));

        // Always as an attachment, so an HTML file in a share can't run as part of Kellari.
        return (new BinaryFileResponse($path, 200, ['X-Content-Type-Options' => 'nosniff']))
            ->setContentDisposition('attachment', $name, preg_replace('/[^\x20-\x7e]|[%"]/', '_', Str::ascii($name)));
    }

    /**
     * Receive one piece of a file as the raw request body.
     */
    public function upload(Request $request)
    {
        $directory = $this->uploadDirectory($request);

        $input = $request->validate([
            'file' => ['required', 'string', $this->nameRule()],
            'upload' => ['required', 'string', 'regex:/^[0-9a-f]{32}$/D'],
            'offset' => 'required|integer|min:0',
            'size' => 'required|integer|min:0|gte:offset',
        ]);

        $done = $this->files->storePiece($directory, $input['file'], $input['upload'], (int) $input['offset'], (int) $input['size'], $request);

        if ($done) {
            ActionLog::record("Uploaded {$directory}/{$input['file']} (".Bytes::format((int) $input['size']).')');
        }

        return response()->json(['done' => $done]);
    }

    public function cancel(Request $request)
    {
        $directory = $this->uploadDirectory($request);
        $input = $request->validate(['upload' => ['required', 'string', 'regex:/^[0-9a-f]{32}$/D']]);

        $this->files->cancel($directory, $input['upload']);
        ActionLog::record("Upload to {$directory} was cancelled or failed", failed: true);

        return response()->noContent();
    }

    private function uploadDirectory(Request $request): string
    {
        $directory = $this->files->resolve($this->path($request, 'folder'));
        abort_if($directory === null || ! is_dir($directory), 404, 'The folder no longer exists.');

        $problem = $this->uploadProblem($directory);
        abort_if($problem !== null, 403, $problem ?? '');

        return $directory;
    }

    /**
     * Why files can't be uploaded to a resolved folder, or null if they can.
     */
    private function uploadProblem(string $directory): ?string
    {
        $shares = $this->files->sharesOf($directory);

        return match (true) {
            $this->mounted($shares)->isEmpty() => 'Drive not mounted',
            ! $this->mounted($shares)->contains->accepts_uploads => 'Read-only share',
            ! is_writable($directory) => 'No permission to write here',
            default => null,
        };
    }

    /**
     * Without its drive, a share's folder is an empty mount point on the
     * system disk, where uploads must not end up.
     *
     * @param  Collection<int, Share>  $shares
     * @return Collection<int, Share>
     */
    private function mounted(Collection $shares): Collection
    {
        $volumes = $this->storage->volumes();

        return $shares->filter(fn (Share $share) => $share->findVolume($volumes)?->present ?? true);
    }

    private function path(Request $request, string $key): string
    {
        $value = $request->query($key) ?? '';
        abort_unless(is_string($value), 404);

        return $value;
    }

    private function nameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! is_string($value) || strlen($value) > 255 || preg_match('#^\.|[/\x00-\x1f\x7f]#', $value)) {
                $fail('Files with this name can\'t be uploaded: it is hidden, too long or has characters that are not allowed.');
            }
        };
    }
}
