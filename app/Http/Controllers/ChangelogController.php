<?php

namespace App\Http\Controllers;

use App\Support\PlanCatalog;
use Inertia\Inertia;
use Inertia\Response;

class ChangelogController extends Controller
{
    /**
     * The public changelog on the marketing domain, newest entry first.
     */
    public function index(): Response
    {
        return Inertia::render('Landing/Changelog', [
            'entries' => $this->entries(),
            'fromPrice' => PlanCatalog::fromPrice(),
        ]);
    }

    /**
     * Entries come from config, sorted by date descending. PHP's sort is stable,
     * so entries that shipped the same day keep the order config lists them in.
     *
     * @return array<int, array{date: string, title: string, tag: string, summary: string, items?: array<int, string>}>
     */
    private function entries(): array
    {
        $entries = array_values(config('changelog.entries', []));

        usort($entries, fn (array $a, array $b): int => strcmp($b['date'], $a['date']));

        return $entries;
    }
}
