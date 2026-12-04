<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ConnectorCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_csv_connector_is_presented_as_a_file_dropzone(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user);
        session(['current_organization_id' => $organization->id]);

        $this->get('/connections/create')->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('Connections/Create')
                ->has('catalog', 8)
                ->where('catalog', function ($catalog) {
                    $csv = collect($catalog)->firstWhere('type', 'csv_upload');

                    return $csv !== null
                        && $csv['label'] === 'CSV Upload'
                        && $csv['fields'][0]['key'] === 'path'
                        && $csv['fields'][0]['type'] === 'file';
                })
                ->etc()
        );
    }
}
