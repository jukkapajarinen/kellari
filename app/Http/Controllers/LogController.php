<?php

namespace App\Http\Controllers;

use App\Services\ActionLog;
use Illuminate\Http\Request;

class LogController
{
    private const PAGE_SIZE = 100;

    /**
     * Display what people did in Kellari, newest first.
     */
    public function list(Request $request)
    {
        $page = max(1, $request->integer('page', 1));
        [$entries, $total] = ActionLog::page($page, self::PAGE_SIZE);

        return view('logs', [
            'entries' => $entries,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PAGE_SIZE)),
        ]);
    }
}
