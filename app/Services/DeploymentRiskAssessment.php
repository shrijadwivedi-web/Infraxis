<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Server;

final class DeploymentRiskAssessment
{
    /**
     * @param  array<string, mixed>|null  $telemetry
     * @return array{overall: string, findings: list<array{severity: string, title: string, evidence: string, recommendation: string}>}
     */
    public function assess(Application $application, Server $server, ?array $telemetry): array
    {
        $findings = [];

        if (! $this->serverIsFunctional($server)) {
            $findings[] = $this->finding('High', 'Deployment server is unavailable', 'The server is not currently marked reachable and usable.', 'Restore the server connection and Docker availability before deploying.');
        }

        if (! $server->isSwarm() && count($application->ports_mappings_array) > 0) {
            $findings[] = $this->finding('High', 'Host port mappings prevent a rolling update', 'This application publishes '.count($application->ports_mappings_array).' host port mapping(s).', 'Remove host port mappings and route through the proxy when zero-downtime replacement is required.');
        }

        if (! $server->isSwarm() && (bool) $application->settings->is_consistent_container_name_enabled) {
            $name = filled($application->settings->custom_internal_name) ? ' A custom internal name is configured.' : '';
            $findings[] = $this->finding('High', 'Fixed container naming prevents a rolling update', 'Consistent container naming is enabled.'.$name, 'Disable consistent container naming when a parallel replacement container is required.');
        }

        if (! $server->isSwarm() && (str($application->custom_docker_run_options)->contains('--ip') || str($application->custom_docker_run_options)->contains('--ip6'))) {
            $findings[] = $this->finding('High', 'Static container IP prevents a rolling update', 'Custom Docker run options include a static IPv4 or IPv6 address.', 'Remove the static IP setting when a parallel replacement container is required.');
        }

        if (! $server->isSwarm() && $application->isHealthcheckDisabled() && $application->custom_healthcheck_found === false) {
            $findings[] = $this->finding('Medium', 'No health check confirms the replacement', 'The application health check is disabled and the image has no detected Dockerfile health check.', 'Configure an HTTP or command health check so Infraxis can verify the replacement before retiring the running container.');
        }

        $findings = [...$findings, ...$this->telemetryFindings($server, $telemetry)];

        return [
            'overall' => $this->overall($findings),
            'findings' => $findings,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $telemetry
     * @return list<array{severity: string, title: string, evidence: string, recommendation: string}>
     */
    private function telemetryFindings(Server $server, ?array $telemetry): array
    {
        if (! $server->isMetricsEnabled()) {
            return [$this->finding('Unknown', 'Server telemetry is disabled', 'No current CPU, memory, or disk data is available for this server.', 'Enable server metrics to include current resource pressure in this advisory.')];
        }

        if ($server->sentinel_updated_at === null || $server->sentinelStatus() !== 'in_sync') {
            return [$this->finding('Unknown', 'Server telemetry is stale', 'Sentinel is not currently in sync with this server.', 'Wait for Sentinel to report again, then review the assessment before deploying.')];
        }

        if ($telemetry === null) {
            return [$this->finding('Unknown', 'Server telemetry is unavailable', 'No recent cached Sentinel summary is available.', 'Open the server metrics page or wait for the next metrics refresh, then review the assessment again.')];
        }

        return array_values(array_filter([
            $this->pressureFinding('CPU', $telemetry['cpu'] ?? null, 70.0, 90.0, 'Reduce current CPU load or deploy during a quieter period.'),
            $this->pressureFinding('Memory', $this->percentage($telemetry['memUsed'] ?? null, $telemetry['memTotal'] ?? null), 70.0, 90.0, 'Free memory, increase capacity, or deploy during a quieter period.'),
            $this->pressureFinding('Disk', $telemetry['diskPercent'] ?? null, 80.0, 90.0, 'Free disk space or increase capacity before building or pulling images.'),
        ]));
    }

    /** @return array{severity: string, title: string, evidence: string, recommendation: string}|null */
    private function pressureFinding(string $resource, mixed $value, float $warning, float $high, string $recommendation): ?array
    {
        if (! is_numeric($value)) {
            return $this->finding('Unknown', "$resource telemetry is incomplete", "The cached Sentinel summary did not include $resource utilization.", 'Refresh server metrics before relying on resource capacity for this deployment.');
        }

        $percent = round((float) $value, 1);
        if ($percent >= $high) {
            return $this->finding('High', "$resource utilization is high", "$resource utilization is {$percent}%.", $recommendation);
        }
        if ($percent >= $warning) {
            return $this->finding('Medium', "$resource utilization is elevated", "$resource utilization is {$percent}%.", $recommendation);
        }

        return null;
    }

    private function percentage(mixed $used, mixed $total): ?float
    {
        if (! is_numeric($used) || ! is_numeric($total) || (float) $total <= 0) {
            return null;
        }

        return ((float) $used / (float) $total) * 100;
    }

    private function serverIsFunctional(Server $server): bool
    {
        return (bool) $server->settings->is_reachable
            && (bool) $server->settings->is_usable
            && $server->settings->force_disabled === false
            && ! $server->hasPlaceholderIp();
    }

    /** @param list<array{severity: string}> $findings */
    private function overall(array $findings): string
    {
        $severities = array_column($findings, 'severity');

        return match (true) {
            in_array('High', $severities, true) => 'High',
            in_array('Medium', $severities, true) => 'Medium',
            in_array('Unknown', $severities, true) => 'Unknown',
            default => 'Low',
        };
    }

    /** @return array{severity: string, title: string, evidence: string, recommendation: string} */
    private function finding(string $severity, string $title, string $evidence, string $recommendation): array
    {
        return compact('severity', 'title', 'evidence', 'recommendation');
    }
}
