<?php

namespace App\Http\Controllers;

use App\Services\ConnectorCatalog;
use App\Support\PlanCatalog;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationsController extends Controller
{
    /**
     * Connector details that are marketing copy. The setup `fields` belong to
     * the app's connection form, so they never reach this page.
     *
     * @var array<int, string>
     */
    private const PUBLIC_KEYS = ['type', 'label', 'category', 'icon', 'description'];

    /**
     * The public integrations page on the marketing domain.
     */
    public function index(): Response
    {
        return Inertia::render('Landing/Integrations', [
            'connectors' => array_map(
                fn (array $connector): array => array_intersect_key($connector, array_flip(self::PUBLIC_KEYS)),
                ConnectorCatalog::all(),
            ),
            'fromPrice' => PlanCatalog::fromPrice(),
        ]);
    }
}
