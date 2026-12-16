<?php

namespace Database\Factories;

use App\Models\Connection;
use App\Models\ConnectionFile;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Connection>
 */
class ConnectionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->unique()->words(2, true).' Source',
            'type' => 'rest_api',
            'config' => $this->configFor('rest_api'),
            'status' => 'active',
            'last_tested_at' => now()->subMinutes(fake()->numberBetween(1, 240)),
        ];
    }

    /**
     * A rest_api connection with an endpoint and optional bearer token.
     */
    public function restApi(): static
    {
        return $this->state(fn (): array => [
            'type' => 'rest_api',
            'config' => $this->configFor('rest_api'),
        ]);
    }

    /**
     * A postgresql connection with host and database credentials.
     */
    public function postgresql(): static
    {
        return $this->state(fn (): array => [
            'type' => 'postgresql',
            'config' => $this->configFor('postgresql'),
        ]);
    }

    /**
     * A mysql connection with host and database credentials.
     */
    public function mysql(): static
    {
        return $this->state(fn (): array => [
            'type' => 'mysql',
            'config' => $this->configFor('mysql'),
        ]);
    }

    /**
     * An sftp connection with a remote host and path.
     */
    public function sftp(): static
    {
        return $this->state(fn (): array => [
            'type' => 'sftp',
            'config' => $this->configFor('sftp'),
        ]);
    }

    /**
     * A webhook connection with a signing secret.
     */
    public function webhook(): static
    {
        return $this->state(fn (): array => [
            'type' => 'webhook',
            'config' => $this->configFor('webhook'),
        ]);
    }

    /**
     * A csv_upload connection backed by a real CSV file on the local disk.
     */
    public function csvUpload(): static
    {
        return $this->state(function (array $attributes): array {
            $organizationId = is_numeric($attributes['organization_id'] ?? null)
                ? (int) $attributes['organization_id']
                : Organization::factory()->create()->id;

            return [
                'organization_id' => $organizationId,
                'type' => 'csv_upload',
                'config' => $this->csvUploadConfig($organizationId),
            ];
        });
    }

    private function configFor(string $type): array
    {
        return match ($type) {
            'rest_api' => [
                'endpoint' => fake()->url(),
                'token' => fake()->boolean(50) ? fake()->sha256() : null,
            ],
            'postgresql', 'mysql' => [
                'host' => fake()->domainName(),
                'port' => $type === 'mysql' ? 3306 : 5432,
                'database' => fake()->word(),
                'username' => 'syntexis_ro',
                'password' => fake()->password(16),
            ],
            'sftp' => [
                'host' => 'sftp.'.fake()->domainName(),
                'port' => 22,
                'path' => '/incoming/'.fake()->word().'/',
                'username' => 'syntexis',
            ],
            'webhook' => [
                'endpoint' => fake()->url(),
                'secret' => fake()->sha256(),
            ],
            default => [],
        };
    }

    private function csvUploadConfig(int $organizationId): array
    {
        $fileName = fake()->sha1().'.csv';

        $rows = [
            ['id', 'name', 'amount', 'created_at'],
        ];

        foreach (range(1, 10) as $i) {
            $rows[] = [$i, fake()->company(), fake()->randomFloat(2, 1, 5000), fake()->iso8601()];
        }

        $csv = implode(PHP_EOL, array_map(
            fn (array $row): string => implode(',', $row),
            $rows,
        ));

        $path = "organizations/{$organizationId}/uploads/{$fileName}";

        // Uploads persist in the database so they survive ephemeral disks.
        ConnectionFile::create([
            'organization_id' => $organizationId,
            'path' => $path,
            'original_name' => fake()->word().'_export.csv',
            'size' => strlen($csv),
            'contents' => $csv,
        ]);

        return [
            'path' => $path,
            'original_name' => fake()->word().'_export.csv',
        ];
    }
}
