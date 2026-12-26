<?php

namespace App\Http\Controllers;

use App\Nas\Share;
use App\Services\ActionLog;
use App\Services\FileBrowser;
use App\Services\Shares;
use App\Services\Trash;
use App\Support\Bytes;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The file browser: look around in the shares, download, upload,
 * make folders, rename and delete.
 *
 * The paths are called "folder" and "file" because bootstrap/app.php keeps
 * those two from being trimmed: file names may start or end with a space.
 */
class FileController
{
    public function __construct(private FileBrowser $files, private Shares $shares, private Trash $trash)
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
        $mounted = $this->files->mounted($shares)->isNotEmpty();
        $entries = $mounted ? $this->files->list($directory) : null;
        $sort = $this->sorting($request);

        return view('folder', [
            'folder' => $directory,
            // The outermost one, so that every folder in the path can be opened.
            'share' => $shares->sortBy(fn (Share $share) => strlen(realpath($share->path)))->first(),
            'mounted' => $mounted,
            'entries' => $entries !== null ? $this->files->sort($entries, ...$sort) : null,
            'sort' => $sort,
            'total' => $entries !== null ? $this->files->totals($entries) : null,
            'writeProblem' => $this->files->writeProblem($directory),
        ]);
    }

    private function shares()
    {
        $shares = $this->shares->all();
        $mounted = $this->files->mounted($shares);
        $entries = $shares->mapWithKeys(fn (Share $share) => [
            $share->id => $mounted->contains($share) ? $this->files->list($share->path) : null,
        ]);

        return view('files', [
            'shares' => $shares,
            'mounted' => $mounted,
            'trashCount' => $this->trash->count(),
            'totals' => $entries->map(fn (?array $list) => $list === null ? null : $this->files->totals($list)),
            // A folder that is shared more than once counts once.
            'total' => $this->files->totals($shares->unique('path')->flatMap(fn (Share $share) => $entries[$share->id] ?? [])->all()),
        ]);
    }

    /**
     * The chosen order, which stays the same in other folders until logging out.
     *
     * @return array{string, string} what to sort by, asc or desc
     */
    private function sorting(Request $request): array
    {
        $sort = [$request->query('sort'), $request->query('order')];

        if (in_array($sort[0], ['name', 'size', 'modified'], true) && in_array($sort[1], ['asc', 'desc'], true)) {
            $request->session()->put('files-sort', $sort);
        }

        return $request->session()->get('files-sort', ['name', 'asc']);
    }

    public function download(Request $request)
    {
        $file = $this->path($request, 'file');
        $path = $this->files->resolve($file);
        abort_if($path === null || ! is_file($path), 404);
        abort_if($this->files->mounted($this->files->sharesOf($path))->isEmpty(), 403, 'Drive not mounted');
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
        $directory = $this->writableDirectory($request);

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
        $directory = $this->writableDirectory($request);
        $input = $request->validate(['upload' => ['required', 'string', 'regex:/^[0-9a-f]{32}$/D']]);

        $this->files->cancel($directory, $input['upload']);
        ActionLog::record("Upload to {$directory} was cancelled or failed", failed: true);

        return response()->noContent();
    }

    public function createFolder(Request $request)
    {
        $directory = $this->writableDirectory($request);
        $name = $this->newName($request);

        return $this->change($directory, function () use ($directory, $name) {
            $this->files->createFolder($directory, $name);
            ActionLog::record("Made the folder {$directory}/{$name}");

            return "Folder {$name} made.";
        });
    }

    public function rename(Request $request)
    {
        $directory = $this->writableDirectory($request);
        $name = $this->newName($request);

        return $this->change($directory, function () use ($request, $directory, $name) {
            $item = $this->files->item($directory, $this->path($request, 'file'));
            $this->files->rename($item, $name);
            ActionLog::record("Renamed {$item} to {$name}");

            return basename($item)." is now called {$name}.";
        });
    }

    /**
     * Move a file or folder to the trash.
     */
    public function delete(Request $request)
    {
        $directory = $this->writableDirectory($request);

        return $this->change($directory, function () use ($request, $directory) {
            $item = $this->files->item($directory, $this->path($request, 'file'));
            $this->trash->add($item);
            ActionLog::record("Moved {$item} to the trash");

            return basename($item).' moved to the trash.';
        });
    }

    /**
     * Back to the folder, with what the action says or why it failed.
     *
     * @param  callable(): string  $action
     */
    private function change(string $directory, callable $action): RedirectResponse
    {
        $redirect = redirect()->route('files.show', ['folder' => $directory]);

        try {
            return $redirect->with('success', mb_scrub($action()));
        } catch (HttpException $e) {
            return $redirect->withErrors(mb_scrub($e->getMessage()));
        }
    }

    private function newName(Request $request): string
    {
        return $request->validate(['name' => ['required', 'string', $this->nameRule()]])['name'];
    }

    private function writableDirectory(Request $request): string
    {
        $directory = $this->files->resolve($this->path($request, 'folder'));
        abort_if($directory === null || ! is_dir($directory), 404, 'The folder no longer exists.');

        $problem = $this->files->writeProblem($directory);
        abort_if($problem !== null, 403, $problem ?? '');

        return $directory;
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
                $fail('This name can\'t be used: it is hidden, too long or has characters that are not allowed.');
            }
        };
    }
}
