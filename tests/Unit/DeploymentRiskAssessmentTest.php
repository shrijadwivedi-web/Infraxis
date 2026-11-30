<?php

use App\Models\Application;
use App\Models\ApplicationSetting;
use App\Models\Server;
use App\Models\ServerSetting;
use App\Services\DeploymentRiskAssessment;

function deploymentRiskApplication(array $attributes = []): Application
{
    $application = new Application;
    $application->forceFill(array_merge([
        'ports_mappings' => '',
        'custom_docker_run_options' => '',
        'health_check_enabled' => true,
        'custom_healthcheck_found' => false,
    ], $attributes));
    $settings = new ApplicationSetting;
    $settings->forceFill([
        'is_consistent_container_name_enabled' => false,
    ]);
    $application->setRelation('settings', $settings);

    return $application;
}

function deploymentRiskServer(array $settings = []): Server
{
    $server = new Server;
    $server->forceFill(['ip' => '192.0.2.10', 'sentinel_updated_at' => now()]);
    $serverSettings = new ServerSetting;
    $serverSettings->forceFill(array_merge([
        'is_reachable' => true,
        'is_usable' => true,
        'force_disabled' => false,
        'is_metrics_enabled' => true,
        'sentinel_push_interval_seconds' => 60,
    ], $settings));
    $server->setRelation('settings', $serverSettings);

    return $server;
}

it('reports high risk for configuration that disables rolling updates', function () {
    $application = deploymentRiskApplication([
        'ports_mappings' => '8080:80',
        'custom_docker_run_options' => '--ip 172.18.0.20',
    ]);
    $application->settings->is_consistent_container_name_enabled = true;

    $result = (new DeploymentRiskAssessment)->assess($application, deploymentRiskServer(), [
        'cpu' => 20, 'memUsed' => 20, 'memTotal' => 100, 'diskPercent' => 20,
    ]);

    expect($result['overall'])->toBe('High')
        ->and(array_column($result['findings'], 'title'))->toContain(
            'Host port mappings prevent a rolling update',
            'Fixed container naming prevents a rolling update',
            'Static container IP prevents a rolling update',
        );
});

it('treats missing or stale telemetry as unknown instead of healthy', function () {
    $result = (new DeploymentRiskAssessment)->assess(deploymentRiskApplication(), deploymentRiskServer(['is_metrics_enabled' => false]), null);

    expect($result['overall'])->toBe('Unknown')
        ->and($result['findings'][0]['title'])->toBe('Server telemetry is disabled');
});

it('treats a Sentinel report outside its expected interval as stale', function () {
    $server = deploymentRiskServer();
    $server->sentinel_updated_at = now()->subMinutes(10);

    $result = (new DeploymentRiskAssessment)->assess(deploymentRiskApplication(), $server, [
        'cpu' => 10, 'memUsed' => 10, 'memTotal' => 100, 'diskPercent' => 10,
    ]);

    expect($result['overall'])->toBe('Unknown')
        ->and($result['findings'][0]['title'])->toBe('Server telemetry is stale');
});

it('reports high cached resource pressure and health-check coverage risk', function () {
    $application = deploymentRiskApplication(['health_check_enabled' => false, 'custom_healthcheck_found' => false]);
    $result = (new DeploymentRiskAssessment)->assess($application, deploymentRiskServer(), [
        'cpu' => 91, 'memUsed' => 95, 'memTotal' => 100, 'diskPercent' => 95,
    ]);

    expect($result['overall'])->toBe('High')
        ->and(array_column($result['findings'], 'title'))->toContain(
            'No health check confirms the replacement',
            'CPU utilization is high',
            'Memory utilization is high',
            'Disk utilization is high',
        )
        ->and(array_column($result['findings'], 'recommendation', 'title')['No health check confirms the replacement'])
        ->toContain('so Infraxis can verify');
});

it('reports low risk when supported configuration and telemetry are healthy', function () {
    $result = (new DeploymentRiskAssessment)->assess(deploymentRiskApplication(), deploymentRiskServer(), [
        'cpu' => 20, 'memUsed' => 20, 'memTotal' => 100, 'diskPercent' => 20,
    ]);

    expect($result)->toBe(['overall' => 'Low', 'findings' => []]);
});
