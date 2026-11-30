<?php

use App\Enums\ApplicationDeploymentStatus;
use App\Livewire\Project\Application\Deployment\Show;
use App\Models\Application;
use App\Models\ApplicationDeploymentQueue;
use App\Models\Environment;
use App\Models\EnvironmentVariable;
use App\Models\InstanceSettings;
use App\Models\Project;
use App\Models\Server;
use App\Models\StandaloneDocker;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    InstanceSettings::forceCreate(['id' => 0]);

    $this->user = User::factory()->create();
    $this->team = Team::factory()->create();
    $this->team->members()->attach($this->user->id, ['role' => 'owner']);
    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);

    $server = Server::factory()->create(['team_id' => $this->team->id]);
    $destination = StandaloneDocker::query()->where('server_id', $server->id)->firstOrFail();
    $this->project = Project::factory()->create(['team_id' => $this->team->id]);
    $this->environment = Environment::factory()->create(['project_id' => $this->project->id]);
    $this->application = Application::factory()->create([
        'environment_id' => $this->environment->id,
        'destination_id' => $destination->id,
        'destination_type' => $destination->getMorphClass(),
    ]);
    $this->deployment = ApplicationDeploymentQueue::create([
        'application_id' => $this->application->id,
        'deployment_uuid' => 'failure-intelligence-test',
        'server_id' => $server->id,
        'status' => ApplicationDeploymentStatus::FAILED->value,
    ]);

    $this->params = [
        'project_uuid' => $this->project->uuid,
        'environment_uuid' => $this->environment->uuid,
        'application_uuid' => $this->application->uuid,
        'deployment_uuid' => $this->deployment->deployment_uuid,
    ];
});

it('shows redacted and escaped evidence from legacy visible logs', function () {
    EnvironmentVariable::create([
        'resourceable_type' => $this->application->getMorphClass(),
        'resourceable_id' => $this->application->id,
        'key' => 'PRIVATE_VALUE',
        'value' => 'deployment-secret-123',
        'is_shown_once' => true,
    ]);

    $this->deployment->update(['logs' => json_encode([[
        'output' => 'pull access denied deployment-secret-123 <img src=x>',
        'type' => 'stderr',
        'hidden' => false,
        'timestamp' => now()->toISOString(),
    ]], JSON_THROW_ON_ERROR)]);

    Livewire::test(Show::class, $this->params)
        ->assertSee('Failure Intelligence')
        ->assertSee('Registry or image-pull failure')
        ->assertSeeHtml('pull access denied '.e(REDACTED).' &lt;img src=x&gt;</li>')
        ->assertDontSeeHtml('pull access denied deployment-secret-123 <img src=x>');
});

it('omits diagnostics for successful deployments', function () {
    $this->deployment->update(['status' => ApplicationDeploymentStatus::FINISHED->value]);

    Livewire::test(Show::class, $this->params)->assertDontSee('Failure Intelligence');
});

it('ignores debug and command evidence for a member whose session changes to a team they own', function () {
    $this->team->members()->updateExistingPivot($this->user->id, ['role' => 'member']);
    $this->application->settings->update(['is_debug_enabled' => true]);
    $this->deployment->addLogEntry('pull access denied', 'stderr', hidden: true);
    $this->deployment->addLogEntry('Deployment failed.', 'stderr', command: 'echo "New container is unhealthy."');

    $component = Livewire::test(Show::class, $this->params)->assertSee('Unknown failure');
    $otherTeam = Team::factory()->create();
    $otherTeam->members()->attach($this->user->id, ['role' => 'owner']);
    session(['currentTeam' => $otherTeam]);

    $component->call('refreshQueue')
        ->assertSee('Unknown failure')
        ->assertDontSee('Registry or image-pull failure')
        ->assertDontSee('Health-check failure');
});

it('denies access to diagnostics when resource access is revoked after mount', function () {
    $component = Livewire::test(Show::class, $this->params)->assertSee('Failure Intelligence');
    $this->team->members()->detach($this->user->id);
    $this->actingAs($this->user->fresh());

    $component->call('refreshQueue')->assertForbidden();
});
