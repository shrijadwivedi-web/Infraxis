<?php

namespace App\Services;

final class DeploymentFailureClassifier
{
    private const RULES = [
        'Timeout' => [
            '~^Deployment failed: Timeout of \d+ seconds exceeded\b~i',
            'Check which deployment step stalled. If it was still making progress, review the deployment timeout in Server → Advanced → Builds.',
        ],
        'Dependency failure' => [
            '~\b(?:npm (?:ERR!|error) code (?:ERESOLVE|ETARGET)|could not resolve dependencies|no matching distribution found for|unable to resolve dependency tree)\b~i',
            'Reproduce the dependency install with the build runtime. Check version constraints and update the lockfile if needed.',
        ],
        'Registry or image-pull failure' => [
            '~\b(?:pull access denied|manifest unknown|no matching manifest for|failed to pull (?:the )?image|unauthorized: authentication required)\b~i',
            'Verify the image reference, tag, and target architecture, then check registry credentials on the server that pulls the image.',
        ],
        'Configuration error' => [
            '~\b(?:Dockerfile not found|failed to read dockerfile|invalid compose (?:file|configuration)|(?:required|missing required) environment variable|environment variable not found|invalid (?:build-time )?environment variable (?:key|name)|no secret manager source is configured)\b~i',
            'Check the selected build pack, repository paths, Compose file, and required environment variables against the failing deployment.',
        ],
        'Connectivity failure' => [
            '~(?:^|\b)ssh: (?:connect to host .+ (?:connection refused|connection timed out|no route to host)|could not resolve hostname)|\b(?:temporary failure in name resolution|network is unreachable|host key verification failed|the Git host sent an SSH host key that is not the saved or published key)\b~i',
            'Check DNS, network reachability, and SSH settings from the deployment server. Verify changed host keys with the host administrator.',
        ],
        'Health-check failure' => [
            '~\b(?:health check failed|new container is unhealthy)\b~i',
            'Check the new container’s startup logs, listening port, and health-check endpoint, expected response, and start period.',
        ],
        'Build failure' => [
            '~\b(?:failed to solve|build failed|failed to build (?:the )?image)\b~i',
            'Find the first failing build step in the logs and reproduce it with the same commit, build pack, and runtime version.',
        ],
    ];

    /**
     * @param  iterable<string>  $redactedErrors  Visible deployment error output, with secrets already redacted.
     * @return array{category: string, confidence: string, evidence: list<string>, recommendation: string}
     */
    public function classify(iterable $redactedErrors, bool $imageScanBlocked = false): array
    {
        if ($imageScanBlocked) {
            return [
                'category' => 'Image security gate',
                'confidence' => 'High',
                'evidence' => ['The recorded image scan gate result blocked this deployment.'],
                'recommendation' => 'Review the blocking findings in the deployment toolbar and select or build an image that meets the policy.',
            ];
        }

        $matches = [];
        foreach ($redactedErrors as $error) {
            foreach (preg_split('/\R/', $error) as $line) {
                $line = trim($line);
                if (preg_match('/^(?:warning\b|retrying\b)|\bretrying (?:in|after)\b/i', $line)) {
                    continue;
                }

                foreach (self::RULES as $category => [$pattern]) {
                    if (! isset($matches[$category]) && preg_match($pattern, $line, $match, PREG_OFFSET_CAPTURE)) {
                        $matches[$category] = $this->excerpt($line, $match[0][1]);
                    }
                }
            }
        }

        $specific = array_diff_key($matches, ['Build failure' => true]);
        $evidence = $specific ?: $matches;

        if (count($evidence) === 1) {
            $category = array_key_first($evidence);

            return [
                'category' => $category,
                'confidence' => $category === 'Build failure' ? 'Medium' : 'High',
                'evidence' => array_values($evidence),
                'recommendation' => self::RULES[$category][1],
            ];
        }

        return [
            'category' => 'Unknown failure',
            'confidence' => 'Low',
            'evidence' => array_slice(array_values(array_unique($evidence)), 0, 3),
            'recommendation' => $evidence === []
                ? 'Review the deployment logs around the first error. Check the server or container logs if deployment output is missing.'
                : 'The logs contain multiple failure signals. Check their order in the deployment logs to identify the first failing step.',
        ];
    }

    private function excerpt(string $line, int $matchOffset): string
    {
        $start = max(0, $matchOffset - 40);
        $excerpt = mb_strcut($line, $start, 240, 'UTF-8');

        return ($start > 0 ? '…' : '').$excerpt.($start + strlen($excerpt) < strlen($line) ? '…' : '');
    }
}
