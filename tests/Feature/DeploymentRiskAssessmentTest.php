<?php

use App\Livewire\Project\Application\Heading;
use App\Models\Application;
use App\Models\ApplicationDeploymentQueue;
use App\Models\InstanceSettings;
use App\Models\Project;
use App\Models\Server;
use App\Models\StandaloneDocker;
use App\Models\Team;
use App\Models\User;
use App\Services\SentinelMetricsClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    InstanceSettings::forceCreate(['id' => 0]);
    $this->team = Team::factory()->create();
    $this->user = User::factory()->create();
    $this->team->members()->attach($this->user->id, ['role' => 'owner']);
    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);

    $server = Server::factory()->create(['team_id' => $this->team->id]);
    $server->settings->forceFill(['is_reachable' => true, 'is_usable' => true, 'is_metrics_enabled' => false])->saveQuietly();
    $destination = StandaloneDocker::query()->where('server_id', $server->id)->firstOrFail();
    $project = Project::factory()->create(['team_id' => $this->team->id]);
    $this->application = Application::factory()->create([
        'environment_id' => $project->environments()->firstOrFail()->id,
        'destination_id' => $destination->id,
        'destination_type' => $destination->getMorphClass(),
        'ports_mappings' => '8080:80',
    ]);
});

it('shows advisory risks without queueing a deployment', function () {
    Livewire::test(Heading::class, ['application' => $this->application])
        ->assertSee('Pre-deployment risk assessment')
        ->assertSee('High risk')
        ->assertSee('Host port mappings prevent a rolling update');

    expect(ApplicationDeploymentQueue::query()->count())->toBe(0);
});

it('denies the assessment when application access is revoked after mount', function () {
    $component = Livewire::test(Heading::class, ['application' => $this->application])
        ->assertSee('Pre-deployment risk assessment');
    $this->team->members()->detach($this->user->id);
    $this->actingAs($this->user->fresh());

    $component->call('$refresh')->assertForbidden();
});

it('uses a cached Sentinel summary without a remote metrics request', function () {
    $server = $this->application->destination->server;
    $server->forceFill(['sentinel_updated_at' => now(), 'sentinel_waiting_since' => null])->saveQuietly();
    $server->settings->forceFill(['is_metrics_enabled' => true])->saveQuietly();
    Cache::put('metrics:'.$server->uuid.':'.md5('http://localhost:8888/api/summary'), json_encode([
        'cpu' => ['percent' => 92],
        'memory' => ['used' => 95, 'total' => 100],
        'disk' => [['mount' => '/', 'usedPercent' => 91]],
    ], JSON_THROW_ON_ERROR), 60);

    expect(SentinelMetricsClient::cachedSummary($server->fresh()))->toMatchArray(['cpu' => 92.0, 'diskPercent' => 91.0]);

    Livewire::test(Heading::class, ['application' => $this->application->fresh()])
        ->assertSee('CPU utilization is high')
        ->assertSee('Memory utilization is high')
        ->assertSee('Disk utilization is high');
});
