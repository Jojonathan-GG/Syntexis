<?php

namespace App\Http\Controllers;

use App\Support\PlanCatalog;
use Inertia\Inertia;
use Inertia\Response;

class FeaturesController extends Controller
{
    /**
     * The public features page on the marketing domain.
     */
    public function index(): Response
    {
        return Inertia::render('Landing/Features', [
            'fromPrice' => PlanCatalog::fromPrice(),
        ]);
    }
}
