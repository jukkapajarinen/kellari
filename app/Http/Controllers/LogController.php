<?php

namespace App\Http\Controllers;

use App\Services\ActionLog;
use Illuminate\Http\Request;

class LogController
{
    private const PAGE_SIZE = 50;

    /**
     * Display what people did in Kellari, newest first.
     */
    public function list(Request $request)
    {
        $page = max(1, $request->integer('page', 1));
        [$entries, $total] = ActionLog::page($page, self::PAGE_SIZE);
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));

        return view('logs', [
            'entries' => $entries,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            // The first, the last and those around this one.
            'links' => array_values(array_filter(range(1, $pages), fn (int $number) => in_array($number, [1, $pages], true) || abs($number - $page) <= 1)),
        ]);
    }
}
