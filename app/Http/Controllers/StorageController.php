<?php

namespace App\Http\Controllers;

use App\Nas\Disk;
use App\Services\ActionLog;
use App\Services\SelfTests;
use App\Services\StorageInspector;
use App\Services\SystemInfo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class StorageController
{
    public function __construct(private StorageInspector $storage)
    {
    }

    /**
     * Display the drives and filesystems as they are now.
     */
    public function list(SystemInfo $system)
    {
        return view('storage', [
            'disks' => $this->storage->disks(),
            'volumes' => $this->storage->volumes(),
            // Only those that need attention, the System page has them all.
            'arrays' => collect($system->arrays())->where('tone', '!=', 'ok'),
        ]);
    }

    /**
     * Have a drive test itself.
     */
    public function test(Request $request, SelfTests $tests)
    {
        $input = $request->validate(['disk' => 'required|string', 'kind' => ['required', Rule::in(array_keys(SelfTests::KINDS))]]);

        // Only drives that are really there, and never what the browser sent.
        $disk = $this->storage->disks()->firstWhere('path', $input['disk']);
        abort_if($disk === null || ! $disk->can_test, 404);
        $what = mb_strtolower(SelfTests::KINDS[$input['kind']]).' test of '.basename($disk->path);

        try {
            $tests->start($disk, $input['kind']);
        } catch (RuntimeException $e) {
            ActionLog::record("Could not start the {$what}", failed: true);

            return redirect()->route('storage.list')->withErrors("The {$what} did not start: {$e->getMessage()}");
        }

        ActionLog::record("Started the {$what}");

        return redirect()->route('storage.list')->with('success', "Started the {$what}. The drive can be used as usual meanwhile.");
    }

    /**
     * Read the SMART data again and have every drive do a short self-test.
     */
    public function refresh(SelfTests $tests)
    {
        $this->storage->refresh();
        $started = $failed = [];

        // A drive that is testing already is left to finish that.
        foreach ($this->storage->disks()->filter(fn (Disk $disk) => $disk->can_test && $disk->testing === null) as $disk) {
            try {
                $tests->start($disk, 'short');
                $started[] = basename($disk->path);
            } catch (RuntimeException $e) {
                $failed[] = basename($disk->path).": {$e->getMessage()}";
            }
        }

        $names = implode(', ', $started);
        ActionLog::record('Checked the drives again'.($started ? ", started a short test of {$names}" : ''));

        return redirect()->route('storage.list')
            ->with('success', 'Storage checked.'.($started ? " Short self-test started on {$names}, it takes a few minutes." : ''))
            ->withErrors(array_map(fn (string $problem) => "Self-test did not start on {$problem}", $failed));
    }
}
