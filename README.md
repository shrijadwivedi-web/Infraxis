# Infraxis

> Infrastructure Orchestration & Deployment Intelligence

Infraxis is a portfolio-focused infrastructure management platform built as a customized fork of [Coolify](https://github.com/coollabsio/coolify). It retains Coolify's self-hosted deployment capabilities while adding explainable, deterministic deployment intelligence.

## Problem and approach

Deployments often fail with fragmented logs and unknown infrastructure state. Infraxis keeps deployment execution unchanged, then presents evidence-backed failure diagnostics and advisory pre-deployment risk findings where operators already work.

## Original contributions

- **Deployment Failure Intelligence** classifies failed deployments from existing redacted evidence into build, dependency, registry, configuration, connectivity, health-check, timeout, or unknown categories. It returns confidence, evidence, and remediation guidance.
- **Pre-Deployment Risk Assessment** provides advisory findings before deployment for host port mappings, fixed names/static IPs, health-check configuration, and reliable cached telemetry. Missing telemetry remains unknown rather than healthy.

## Inherited platform capabilities

Coolify provides the underlying self-hosted control plane: server management over SSH, application/service/database deployment, projects and teams, Docker destinations, proxies, environment variables, backups, notifications, and API access. These are inherited capabilities, not claims of original Infraxis work.

## Architecture

```mermaid
flowchart LR
    UI[Livewire + Blade UI] --> APP[Laravel application]
    APP --> RISK[Pre-deployment risk assessment]
    APP --> DEPLOY[Existing deployment jobs]
    DEPLOY --> HOST[Managed Docker servers]
    DEPLOY --> FAIL[Redacted deployment records]
    FAIL --> INTEL[Failure Intelligence classifier]
    APP --> DB[(PostgreSQL)]
    APP --> QUEUE[(Redis / Horizon)]
```

## Technology

Laravel 12, PHP 8.5, Livewire 3, Blade, Alpine.js, Tailwind CSS v4, Vite, PostgreSQL, Redis, Docker Compose, Laravel Horizon, and Laravel Reverb.

## Local development

Requirements: Docker Compose and the repository's existing PHP/Node toolchain in the development container.

```bash
./scripts/dev start
./scripts/dev urls
./scripts/dev exec php artisan test --compact tests/Unit/DeploymentFailureClassifierTest.php tests/Feature/DeploymentFailureIntelligenceTest.php tests/Unit/DeploymentRiskAssessmentTest.php tests/Feature/DeploymentRiskAssessmentTest.php
```

`scripts/dev` creates a local, ignored SSH keypair for the testing host when needed. Do not commit `.env`, `.dev/testing-host-key*`, storage, database volumes, or build output.

## Verification

The four custom feature test files pass: **23 tests, 78 assertions**. The frontend production build and focused authentication tests have also passed in the Docker development environment.

## Screenshots

Add verified screenshots here before publishing:

- Login and dashboard branding
- Pre-deployment risk assessment
- Failure Intelligence on a failed deployment

## Security and releases

Infraxis retains Coolify's security model: a user who can deploy or manage a server may control workloads on that server. Keep the control plane private, use least-privilege team access, protect SSH credentials, and never publish development volumes or environment files.

Upstream Coolify automatic and manual update paths are disabled by default so an upstream image cannot silently replace Infraxis customizations. Infraxis releases should be built, reviewed, and pinned from this repository.

## Known limitations

- This is an internship portfolio project, not an independently operated production distribution.
- Risk findings use existing configuration and cached telemetry; they do not perform expensive live probes.
- Failure classification is deterministic and conservative; unknown remains a valid result.

## Attribution and license

Infraxis is derived from Coolify. Coolify's original licensing, copyright notices, and technical references are preserved. This repository is licensed under the [Apache License 2.0](LICENSE).
