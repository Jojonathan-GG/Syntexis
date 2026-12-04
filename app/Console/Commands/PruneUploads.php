<?php

namespace App\Console\Commands;

use App\Models\Connection;
use App\Models\Pipeline;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneUploads extends Command
{
    protected $signature = 'uploads:prune {--hours=24}';

    protected $description = 'Delete workspace uploads that no connection or pipeline references.';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $cutoff = now()->subHours((int) $this->option('hours'))->getTimestamp();
        $referenced = $this->referencedPaths();

        $deleted = 0;

        foreach ($disk->directories('organizations') as $organizationDirectory) {
            $uploads = "{$organizationDirectory}/uploads";

            if (! str_ends_with($organizationDirectory, '/uploads') && ! $disk->exists($uploads)) {
                continue;
            }

            $directory = str_ends_with($organizationDirectory, '/uploads') ? $organizationDirectory : $uploads;

            foreach ($disk->files($directory) as $file) {
                if (isset($referenced[$file])) {
                    continue;
                }

                if ($disk->lastModified($file) > $cutoff) {
                    continue;
                }

                $disk->delete($file);
                $deleted++;
            }
        }

        $this->info("Pruned {$deleted} orphaned upload(s).");

        return self::SUCCESS;
    }

    /**
     * @return array<string, true>
     */
    private function referencedPaths(): array
    {
        $paths = [];

        Connection::withoutGlobalScopes()->pluck('config')->each(function ($config) use (&$paths): void {
            $path = data_get(is_array($config) ? $config : [], 'path');

            if (is_string($path) && $path !== '') {
                $paths[$path] = true;
            }
        });

        Pipeline::withoutGlobalScopes()->pluck('config')->each(function ($config) use (&$paths): void {
            $path = data_get(is_array($config) ? $config : [], 'source.path');

            if (is_string($path) && $path !== '') {
                $paths[$path] = true;
            }
        });

        return $paths;
    }
}
