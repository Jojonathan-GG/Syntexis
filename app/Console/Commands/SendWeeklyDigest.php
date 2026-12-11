<?php

namespace App\Console\Commands;

use App\Models\Alert;
use App\Models\DataRecord;
use App\Models\Organization;
use App\Models\PipelineRun;
use App\Models\User;
use App\Notifications\WeeklyDigest;
use App\Services\Directives\DirectiveRepository;
use Illuminate\Console\Command;

class SendWeeklyDigest extends Command
{
    protected $signature = 'notifications:digest';

    protected $description = 'Email the weekly digest to members who opted in.';

    public function handle(): int
    {
        $since = now()->subWeek();
        $sent = 0;

        Organization::query()->each(function (Organization $organization) use ($since, &$sent): void {
            $summary = [
                'runs' => PipelineRun::withoutGlobalScopes()
                    ->where('organization_id', $organization->id)
                    ->where('started_at', '>=', $since)
                    ->count(),
                'records' => DataRecord::withoutGlobalScopes()
                    ->where('organization_id', $organization->id)
                    ->where('created_at', '>=', $since)
                    ->count(),
                'alerts' => Alert::withoutGlobalScopes()
                    ->where('organization_id', $organization->id)
                    ->where('status', 'open')
                    ->count(),
            ];

            if ($summary['runs'] === 0 && $summary['records'] === 0) {
                return;
            }

            $directives = array_map(
                fn (array $directive): array => [
                    'action' => $directive['action'],
                    'title' => $directive['title'],
                    'summary' => $directive['summary'],
                ],
                (new DirectiveRepository)->forOrganization($organization->id, null, 3),
            );

            User::where('organization_id', $organization->id)->get()
                ->filter(fn (User $user): bool => $user->wantsNotification('weekly_digest'))
                ->each(function (User $user) use ($organization, $summary, $directives, &$sent): void {
                    $user->notify(new WeeklyDigest($organization->name, $summary, $directives));
                    $sent++;
                });
        });

        $this->info("Sent {$sent} digest email(s).");

        return self::SUCCESS;
    }
}
