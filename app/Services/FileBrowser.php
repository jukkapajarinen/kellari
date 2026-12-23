<?php

namespace App\Services;

use App\Models\Share;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Looks around in the shares and adds files to them.
 *
 * Nothing outside the shares can be reached. That is decided by where
 * something really is once links and ".." are resolved. Hidden files are left
 * out as well.
 */
class FileBrowser
{
    /**
     * Unfinished uploads are hidden files next to where the file will be, so
     * finishing one is a rename and never a copy between drives.
     */
    private const PART_PREFIX = '.kellari-upload-';

    private const PART_MAX_AGE = 86400;

    /**
     * Where an absolute path really leads, or null when it doesn't exist, is
     * hidden or isn't in a share.
     */
    public function resolve(string $path): ?string
    {
        if (! str_starts_with($path, '/') || str_contains($path, "\0")) {
            return null;
        }

        $real = realpath($path);

        return $real !== false && $this->sharesOf($real)->isNotEmpty() ? $real : null;
    }

    /**
     * The shares that a resolved path is in and not hidden in. More than one when a folder is
     * shared twice or a share is inside another. Pass all shares when looking
     * up many paths, to query them only once.
     *
     * @param  Collection<int, Share>|null  $all
     * @return Collection<int, Share>
     */
    public function sharesOf(string $real, ?Collection $all = null): Collection
    {
        return ($all ?? Share::orderBy('name')->get())->filter(function (Share $share) use ($real) {
            $root = realpath($share->path);

            if ($root === false || $real === $root) {
                return $real === $root;
            }

            $prefix = rtrim($root, '/').'/';

            return str_starts_with($real, $prefix) && ! preg_match('#(^|/)\.#', substr($real, strlen($prefix)));
        })->values();
    }

    /**
     * What is in a resolved folder, folders first. Null when it can't be read.
     *
     * @return array<int, array{name: string, path: string, directory: bool, size: int, modified: int, file: bool}>|null
     */
    public function list(string $directory): ?array
    {
        $names = @scandir($directory);

        if ($names === false) {
            return null;
        }

        $all = Share::orderBy('name')->get();
        $entries = [];

        foreach ($names as $name) {
            $path = rtrim($directory, '/')."/{$name}";

            // Links to outside the shares can't be opened, so don't offer them.
            if ($name[0] === '.' || ! ($stat = @stat($path)) || (is_link($path) && $this->sharesOf((string) realpath($path), $all)->isEmpty())) {
                continue;
            }

            $entries[] = [
                'name' => $name,
                'path' => $path,
                'directory' => is_dir($path),
                'size' => $stat['size'],
                'modified' => $stat['mtime'],
                'file' => is_file($path),
            ];
        }

        usort($entries, fn (array $a, array $b) => $b['directory'] <=> $a['directory'] ?: strnatcasecmp($a['name'], $b['name']));

        return $entries;
    }

    /**
     * Counts and size of what list() returned. The size is that of the files
     * right there: adding up subfolders would mean reading the whole drive.
     *
     * @param  array<int, array{directory: bool, size: int}>  $entries
     * @return array{counts: string, size: int|null}
     */
    public function totals(array $entries): array
    {
        [$folders, $files] = collect($entries)->partition('directory');

        $counts = collect(['folder' => $folders->count(), 'file' => $files->count()])->filter()
            ->map(fn (int $count, string $what) => number_format($count).' '.Str::plural($what, $count));

        return ['counts' => $counts->implode(', ') ?: '0 files', 'size' => $files->isEmpty() ? null : $files->sum('size')];
    }

    /**
     * Save one piece of an upload. The browser sends a file in pieces because
     * PHP and nginx limit the size of a request. Sending a piece again is
     * fine: everything after its offset is replaced.
     *
     * @return bool whether the file is now complete
     */
    public function storePiece(string $directory, string $name, string $id, int $offset, int $size, Request $request): bool
    {
        $target = "{$directory}/{$name}";
        $part = $directory.'/'.self::PART_PREFIX.$id;

        $this->failIf(file_exists($target) || is_link($target), 409, 'A file or folder with that name already exists.');
        $this->failIf(is_link($part), 409, 'The upload could not be started.');

        if ($offset === 0) {
            $this->removeAbandonedParts($directory);
            $this->failIf(@disk_free_space($directory) < $size, 507, 'Not enough free space.');
        }

        $file = @fopen($part, $offset === 0 ? 'cb' : 'r+b');
        $this->failIf($file === false, 409, $offset === 0 ? 'Kellari may not write to this folder.' : 'The upload was interrupted. Start it again.');

        try {
            $this->failIf(! flock($file, LOCK_EX | LOCK_NB), 409, 'The previous piece is still being saved.');
            $this->failIf(fstat($file)['size'] < $offset, 409, 'Part of the file is missing. Start the upload again.');

            ftruncate($file, $offset);
            fseek($file, $offset);

            $expected = (int) $request->header('Content-Length', '0');
            $written = @stream_copy_to_stream($request->getContent(true), $file);

            $this->failIf($written !== $expected || ! fflush($file), 507, 'The file could not be saved. The drive may be full.');
            $this->failIf($offset + $written > $size, 422, 'The file changed while it was being uploaded.');
        } finally {
            fclose($file);
        }

        if ($offset + $written < $size) {
            return false;
        }

        $this->failIf(file_exists($target) || is_link($target), 409, 'A file or folder with that name already exists.');
        $this->failIf(! @rename($part, $target), 500, 'The file could not be saved under its name.');

        return true;
    }

    public function cancel(string $directory, string $id): void
    {
        @unlink($directory.'/'.self::PART_PREFIX.$id);
    }

    /**
     * Uploads whose browser went away. Anything still in progress is written
     * to all the time, so it is never this old.
     */
    private function removeAbandonedParts(string $directory): void
    {
        foreach (@scandir($directory) ?: [] as $name) {
            if (preg_match('/^'.preg_quote(self::PART_PREFIX, '/').'[0-9a-f]{32}$/D', $name)
                && @filemtime("{$directory}/{$name}") < time() - self::PART_MAX_AGE) {
                @unlink("{$directory}/{$name}");
            }
        }
    }

    private function failIf(bool $condition, int $status, string $message): void
    {
        if ($condition) {
            throw new HttpException($status, $message);
        }
    }
}
