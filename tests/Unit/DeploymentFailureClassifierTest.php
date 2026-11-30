<?php

use App\Services\DeploymentFailureClassifier;

it('classifies specific failures ahead of a generic build wrapper', function (string $line, string $category) {
    $result = (new DeploymentFailureClassifier)->classify([$line, 'ERROR: failed to solve: process exited with code 1']);

    expect($result['category'])->toBe($category)
        ->and($result['confidence'])->toBe($category === 'Build failure' ? 'Medium' : 'High')
        ->and($result['evidence'])->toContain($line)
        ->and($result['recommendation'])->not->toBeEmpty();
})->with([
    ['ERROR: failed to solve: process exited with code 1', 'Build failure'],
    ['npm ERR! code ERESOLVE', 'Dependency failure'],
    ['Error response from daemon: pull access denied', 'Registry or image-pull failure'],
    ['Deployment failed: Dockerfile not found', 'Configuration error'],
    ['ssh: connect to host example.test port 22: Connection refused', 'Connectivity failure'],
    ['New container is unhealthy.', 'Health-check failure'],
    ['Deployment failed: Timeout of 3600 seconds exceeded.', 'Timeout'],
]);

it('reports unknown when evidence is insufficient or contradictory', function (array $lines, int $evidenceCount) {
    $result = (new DeploymentFailureClassifier)->classify($lines);

    expect($result['category'])->toBe('Unknown failure')
        ->and($result['confidence'])->toBe('Low')
        ->and($result['evidence'])->toHaveCount($evidenceCount);
})->with([
    [[], 0],
    [['Deployment failed.', 'exit code 1', 'Retrying after a connection reset'], 0],
    [['New container is unhealthy.', 'pull access denied'], 2],
]);

it('uses the recorded image gate decision ahead of log signatures', function () {
    $result = (new DeploymentFailureClassifier)->classify(['pull access denied'], imageScanBlocked: true);

    expect($result['category'])->toBe('Image security gate')
        ->and($result['confidence'])->toBe('High')
        ->and($result['evidence'])->toBe(['The recorded image scan gate result blocked this deployment.']);
});
