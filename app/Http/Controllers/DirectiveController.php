<?php

namespace App\Http\Controllers;

use App\Models\Directive;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DirectiveController extends Controller
{
    public function update(Request $request, Directive $directive): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:new,dismissed,done'],
        ]);

        $directive->forceFill(['status' => $validated['status']])->save();

        AuditService::record('updated', $directive, 'Changed a directive status.');

        return back()->with('success', 'Directive updated.');
    }
}
