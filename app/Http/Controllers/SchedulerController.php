<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Artisan;

class SchedulerController extends Controller
{
    /**
     * Run due scheduled tasks.
     *
     * Render's free tier has no cron service, so an external cron such as
     * cron-job.org pings this endpoint every minute and Laravel's own
     * scheduler decides what is due. The secret in the path is the only
     * gate; an unset CRON_SECRET disables the endpoint entirely.
     */
    public function __invoke(string $secret)
    {
        abort_unless(
            config('app.cron_secret') && hash_equals((string) config('app.cron_secret'), $secret),
            403,
        );

        Artisan::call('schedule:run');

        return response('ok');
    }
}
