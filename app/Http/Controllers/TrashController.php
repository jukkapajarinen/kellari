<?php

namespace App\Http\Controllers;

use App\Services\ActionLog;
use App\Services\Trash;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TrashController
{
    public function __construct(private Trash $trash)
    {
        // A folder with many files takes a while, and half of it is of no use to anybody.
        set_time_limit(0);
        ignore_user_abort(true);
    }

    /**
     * Display what was deleted in the shares, newest first.
     */
    public function list()
    {
        return view('trash', ['entries' => $this->trash->all()]);
    }

    public function restore(Request $request)
    {
        return $this->change($request, function (string $root, string $id) {
            $path = $this->trash->restore($root, $id);
            ActionLog::record("Restored {$path} from the trash");

            return "Restored to {$path}.";
        });
    }

    /**
     * Delete one thing for good.
     */
    public function destroy(Request $request)
    {
        return $this->change($request, function (string $root, string $id) {
            $path = $this->trash->delete($root, $id);
            ActionLog::record("Deleted {$path} from the trash for good");

            return 'Deleted for good.';
        });
    }

    public function empty()
    {
        [$deleted, $failed] = $this->trash->empty();
        ActionLog::record("Emptied the trash, {$deleted} deleted".($failed ? ", {$failed} could not be" : ''), failed: $failed > 0);

        $redirect = redirect()->route('trash.list');

        return $failed
            ? $redirect->withErrors("{$failed} of ".($deleted + $failed).' could not be deleted completely.')
            : $redirect->with('success', 'Trash emptied.');
    }

    /**
     * @param  callable(string, string): string  $action  returns what to say when it worked
     */
    private function change(Request $request, callable $action): RedirectResponse
    {
        [$root, $id] = [$request->query('folder'), $request->query('id')];
        abort_unless(is_string($root) && is_string($id), 404);

        try {
            return redirect()->route('trash.list')->with('success', mb_scrub($action($root, $id)));
        } catch (HttpException $e) {
            return redirect()->route('trash.list')->withErrors(mb_scrub($e->getMessage()));
        }
    }
}
