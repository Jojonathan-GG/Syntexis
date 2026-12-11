<?php

namespace Tests\Feature\Directives;

use App\Models\Directive;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GenerateDirectivesCommandTest extends TestCase
{
    use InteractsWithDirectiveData, RefreshDatabase;

    public function test_it_generates_directives_for_every_dataset(): void
    {
        $this->allowSmallSamples();
        [$first] = $this->datasetWith($this->problemRows());
        [$second] = $this->datasetWith($this->problemRows());

        $this->artisan('directives:generate')->assertExitCode(0);

        $this->assertGreaterThan(0, Directive::withoutGlobalScopes()->where('dataset_id', $first->id)->count());
        $this->assertGreaterThan(0, Directive::withoutGlobalScopes()->where('dataset_id', $second->id)->count());
    }

    public function test_it_limits_the_run_to_one_dataset(): void
    {
        $this->allowSmallSamples();
        [$first] = $this->datasetWith($this->problemRows());
        [$second] = $this->datasetWith($this->problemRows());

        $this->artisan('directives:generate', ['--dataset' => $first->id])->assertExitCode(0);

        $this->assertGreaterThan(0, Directive::withoutGlobalScopes()->where('dataset_id', $first->id)->count());
        $this->assertSame(0, Directive::withoutGlobalScopes()->where('dataset_id', $second->id)->count());
    }

    public function test_it_limits_the_run_to_one_organization(): void
    {
        $this->allowSmallSamples();
        [$first] = $this->datasetWith($this->problemRows());
        [$second] = $this->datasetWith($this->problemRows());

        $this->artisan('directives:generate', ['--organization' => $first->organization_id])->assertExitCode(0);

        $this->assertGreaterThan(0, Directive::withoutGlobalScopes()->where('dataset_id', $first->id)->count());
        $this->assertSame(0, Directive::withoutGlobalScopes()->where('dataset_id', $second->id)->count());
    }
}
