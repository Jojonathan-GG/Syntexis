<?php

namespace App\Http\Controllers;

use App\Services\A2ui\Agent\ActionRegistry;
use App\Services\A2ui\Catalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class A2uiActionController extends Controller
{
    public function __invoke(Request $request, string $function): JsonResponse
    {
        abort_unless(Catalog::hasFunction($function), 404);

        $action = ActionRegistry::resolve($function);

        abort_if($action === null, 404);

        $validated = $request->validate([
            'target' => ['required', 'string', 'max:255'],
        ]);

        return response()->json($action->handle($validated, $request->user()));
    }
}
