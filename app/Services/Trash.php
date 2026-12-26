<?php

namespace App\Services;

use App\Nas\Share;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpKernel\Exception\HttpException;
use UnexpectedValueException;

/**
 * Files deleted in Kellari, until they are deleted for good.
 *
 * Every share has its own trash, a hidden folder in it, so deleting is a rename
 * and never a copy between drives. Each deleted thing has a folder there, named
 * after when it was deleted, with the thing itself and a note of where it was.
 *
 * Whoever may write to a share can also change its trash, so nothing in there
 * is trusted: links aren't followed, and things only go back into their share.
 */
class Trash
{
    private const FOLDER = '.kellari-trash';

    private const ID = '/^(\d{9,11})-[0-9a-f]{8}$/D';

    public function __construct(private FileBrowser $files, private Shares $shares)
    {
    }

    /**
     * Everything in the trash of the shares that can be written to, newest first.
     *
     * @return Collection<int, array{id: string, root: string, name: string, path: string, user: string, time: int, directory: bool, size: float}>
     */
    public function all(): Collection
    {
        return $this->roots()
            ->flatMap(fn (string $root) => array_map(fn (string $id) => $this->read($root, $id), $this->ids($root)))
            ->filter()
            ->sortByDesc('time')
            ->values();
    }

    /**
     * Without reading the notes, for showing how much there is.
     */
    public function count(): int
    {
        return $this->roots()->sum(fn (string $root) => count($this->ids($root)));
    }

    /**
     * Move something from FileBrowser::item() to the trash.
     */
    public function add(string $path): void
    {
        $this->files->refuseShareFolder($path);

        // The innermost share, because fewer people may be allowed to use that one.
        $root = $this->files->sharesOf(dirname($path))
            ->map(fn (Share $share) => realpath($share->path))
            ->sortByDesc(fn (string $root) => strlen($root))
            ->first();

        $trash = "{$root}/".self::FOLDER;
        $slot = "{$trash}/".time().'-'.bin2hex(random_bytes(4));

        // Encoded, because file names needn't be valid UTF-8 and JSON has to be.
        $note = json_encode(['path' => rawurlencode($path), 'user' => Auth::user()?->name ?? '']);

        $ready = ! is_link($trash) && (is_dir($trash) || @mkdir($trash, 0700))
            && @mkdir($slot, 0700) && @file_put_contents("{$slot}/info.json", $note) === strlen($note);

        if (! $ready || ! @rename($path, "{$slot}/item")) {
            // Only what was made here: the thing itself is still in its place.
            @unlink("{$slot}/info.json");
            @rmdir($slot);

            throw new HttpException(500, $ready
                ? basename($path).' could not be moved to the trash.'
                : 'The trash can\'t be written to. The drive may be full: empty the trash to make space.');
        }
    }

    /**
     * Put something back where it was.
     *
     * @return string its path
     */
    public function restore(string $root, string $id): string
    {
        $entry = $this->find($root, $id);
        ['path' => $path, 'name' => $name] = $entry;
        $folder = dirname($path);

        $this->failIf(! str_starts_with($path, rtrim($root, '/').'/') || preg_match('#^\.|^$#', $name) === 1, 409, 'It isn\'t known where this was.');
        $this->failIf($this->files->resolve($folder) !== $folder || ! is_dir($folder), 409, "The folder {$folder} no longer exists. Make it again to restore {$name}.");
        $this->failIf(($problem = $this->files->writeProblem($folder)) !== null, 403, "{$folder}: {$problem}");
        $this->failIf(file_exists($path) || is_link($path), 409, "There is something else called {$name} in {$folder} now. Rename that first.");

        $slot = $this->slot($root, $id);
        $this->failIf(! @rename("{$slot}/item", $path), 500, "{$name} could not be restored.");
        File::deleteDirectory($slot);

        return $path;
    }

    /**
     * Delete something in the trash for good.
     *
     * @return string where it was
     */
    public function delete(string $root, string $id): string
    {
        $entry = $this->find($root, $id);
        $this->failIf(! $this->remove($root, $id), 500, "{$entry['name']} could not be deleted completely.");

        return $entry['path'];
    }

    /**
     * Delete everything in the trash for good, or only what is older than a number of days.
     *
     * @return array{int, int} how many were deleted, and how many couldn't be
     */
    public function empty(int $days = 0): array
    {
        $deleted = $failed = 0;

        foreach ($this->roots() as $root) {
            foreach ($this->ids($root) as $id) {
                if ($days === 0 || (int) $id < time() - $days * 86400) {
                    $this->remove($root, $id) ? $deleted++ : $failed++;
                }
            }
        }

        return [$deleted, $failed];
    }

    /**
     * @return Collection<int, string> the folders of the shares, a folder that is shared twice once
     */
    private function roots(): Collection
    {
        return $this->shares->all()
            ->map(fn (Share $share) => realpath($share->path))
            ->filter()
            ->unique()
            ->filter(fn (string $root) => $this->files->writeProblem($root) === null)
            ->values();
    }

    /**
     * @return array<int, string>
     */
    private function ids(string $root): array
    {
        $trash = "{$root}/".self::FOLDER;

        return is_link($trash) || ! is_dir($trash) ? [] : array_values(array_filter(
            @scandir($trash) ?: [],
            fn (string $name) => preg_match(self::ID, $name) && ! is_link("{$trash}/{$name}") && is_dir("{$trash}/{$name}"),
        ));
    }

    private function find(string $root, string $id): array
    {
        $known = $this->roots()->contains($root) && in_array($id, $this->ids($root), true);
        $entry = $known ? $this->read($root, $id) : null;
        $this->failIf($entry === null, 404, 'This is no longer in the trash.');

        return $entry;
    }

    private function read(string $root, string $id): ?array
    {
        $slot = $this->slot($root, $id);
        $stat = @lstat("{$slot}/item");

        if (! $stat) {
            return null;
        }

        $note = is_file("{$slot}/info.json") ? json_decode((string) @file_get_contents("{$slot}/info.json"), true) : null;
        $path = is_string($note['path'] ?? null) ? rawurldecode($note['path']) : '';

        return [
            'id' => $id,
            'root' => $root,
            'name' => str_contains($path, "\0") ? '' : basename($path),
            'path' => str_contains($path, "\0") ? '' : $path,
            'user' => is_string($note['user'] ?? null) ? $note['user'] : '',
            'time' => (int) $id,
            'directory' => is_dir("{$slot}/item") && ! is_link("{$slot}/item"),
            'size' => (float) $stat['size'],
        ];
    }

    private function remove(string $root, string $id): bool
    {
        $slot = $this->slot($root, $id);

        try {
            // Doesn't follow links, but says it worked even if some of it is still there.
            File::deleteDirectory($slot);
        } catch (UnexpectedValueException) {
            // A folder in it can't be read.
        }

        clearstatcache();

        return ! file_exists($slot);
    }

    private function slot(string $root, string $id): string
    {
        return "{$root}/".self::FOLDER."/{$id}";
    }

    private function failIf(bool $condition, int $status, string $message): void
    {
        if ($condition) {
            throw new HttpException($status, $message);
        }
    }
}
