<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLeadRequest;
use App\Mail\LeadSubmitted;
use App\Models\Lead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ContactController extends Controller
{
    /**
     * The public "talk to us" page on the marketing domain.
     */
    public function show(): Response
    {
        return Inertia::render('Landing/Contact', [
            'needs' => collect(Lead::needs())
                ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
        ]);
    }

    /**
     * Store an enquiry and forward it to the team.
     *
     * The row is the record of truth: mail is a notification on top of it, so a
     * mail failure must never lose the lead or fail the visitor's submission.
     */
    public function store(StoreLeadRequest $request): RedirectResponse
    {
        $lead = Lead::create([
            ...$request->validated(),
            'ip_address' => $request->ip(),
        ]);

        try {
            Mail::to(config('mail.team_address'))->queue(new LeadSubmitted($lead));
        } catch (Throwable $exception) {
            Log::warning('Lead notification could not be queued.', [
                'lead_id' => $lead->id,
                'exception' => $exception->getMessage(),
            ]);
        }

        return redirect()
            ->route('contact.show')
            ->with('success', 'Thanks — we have your message and will reply by email.');
    }
}
