<?php

namespace App\Http\Controllers;

use App\Models\DemoRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Landing');
    }

    public function storeDemoRequest(Request $request): RedirectResponse
    {
        $request->merge([
            'email' => Str::lower((string) $request->input('email')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:120'],
            'team_size' => ['nullable', 'in:1-10,11-50,51-200,200+'],
            'message' => ['nullable', 'string', 'max:1000'],
            'website' => ['prohibited'],
        ]);

        DemoRequest::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'company' => $validated['company'] ?? null,
            'team_size' => $validated['team_size'] ?? null,
            'message' => $validated['message'] ?? null,
        ]);

        return back()->with(
            'success',
            'Terima kasih! Permintaan akses awal Anda sudah kami terima.'
        );
    }
}
