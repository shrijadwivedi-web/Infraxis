<div align="center">
  <img src="public/infraxis-logo.svg" width="92" alt="Infraxis logo">
  <h1>Infraxis</h1>
  <p><strong>Infrastructure Orchestration &amp; Deployment Intelligence</strong></p>
  <p>Self-hosted infrastructure control plane for deploying and operating Docker workloads.<br>Extends a mature orchestration foundation with deterministic failure diagnosis and advisory deployment-risk analysis.</p>
  <p>
    <img src="https://img.shields.io/badge/Laravel-12-12383A?style=flat-square&logo=laravel&logoColor=FF2D20" alt="Laravel 12">
    <img src="https://img.shields.io/badge/PHP-8.4-12383A?style=flat-square&logo=php&logoColor=777BB4" alt="PHP 8.4">
    <img src="https://img.shields.io/badge/Livewire-3-12383A?style=flat-square&logo=livewire&logoColor=FB70A9" alt="Livewire 3">
    <img src="https://img.shields.io/badge/Tailwind_CSS-4-12383A?style=flat-square&logo=tailwindcss&logoColor=06B6D4" alt="Tailwind CSS 4">
    <img src="https://img.shields.io/badge/PostgreSQL-12383A?style=flat-square&logo=postgresql&logoColor=4169E1" alt="PostgreSQL">
    <img src="https://img.shields.io/badge/Redis-12383A?style=flat-square&logo=redis&logoColor=DC382D" alt="Redis">
    <img src="https://img.shields.io/badge/Docker-12383A?style=flat-square&logo=docker&logoColor=2496ED" alt="Docker">
    <img src="https://img.shields.io/badge/Linux-12383A?style=flat-square&logo=linux&logoColor=FCC624" alt="Linux">
    <img src="https://img.shields.io/badge/JavaScript-12383A?style=flat-square&logo=javascript&logoColor=F7DF1E" alt="JavaScript">
    <img src="https://img.shields.io/badge/Apache--2.0-12383A?style=flat-square" alt="Apache 2.0">
  </p>
  <p><a href="#capabilities">Capabilities</a> · <a href="#architecture">Architecture</a> · <a href="#engineering-extensions">Engineering extensions</a> · <a href="#validation">Validation</a> · <a href="#local-development">Local development</a> · <a href="docs/architecture.md">Architecture notes</a></p>
</div>

## Overview

Infrastructure delivery crosses application configuration, remote hosts, Docker, routing, queues, and persistent state. When deployment evidence is fragmented or host telemetry is unavailable, operators can mistake configuration hazards for runtime faults. Infraxis centralizes orchestration while exposing evidence-driven diagnostics and explainable, pre-deployment risk findings in the deployment workflow.

The control plane manages team-scoped projects, environments, servers, applications, deployments, and logs. Two Infraxis extensions add deterministic analysis: failure evidence is classified only from eligible redacted output, and configuration plus cached telemetry is assessed without blocking a deployment. Unknown state remains explicit rather than being treated as healthy.

## Product gallery

<p align="center">
  <img src="docs/screenshots/dashboard-overview.png" alt="Infraxis dashboard showing projects, managed server status, and recent deployment outcomes" width="100%">
</p>
<p align="center"><em>Dashboard overview — projects, a validated Docker host, and recent deployment state in one operational view.</em></p>

| Deployment intelligence | Infrastructure context |
| --- | --- |
| <img src="docs/screenshots/pre-deployment-risk-assessment.png" alt="Application deployment page showing advisory risk assessment for disabled health checks and unavailable telemetry" width="100%"><br><sub>Advisory risk findings expose missing health coverage and unknown telemetry before deployment.</sub> | <img src="docs/screenshots/server-connection-overview.png" alt="Server overview showing validated localhost Docker host details and masked SSH address" width="100%"><br><sub>Server validation and host inventory; the SSH address remains masked in the interface.</sub> |
| <img src="docs/screenshots/deployment-history-and-logs.png" alt="Deployment history and redacted deployment log viewer" width="100%"><br><sub>Deployment history and log inspection provide the evidence surface for diagnosis.</sub> | <img src="docs/screenshots/production-resource-inventory.png" alt="Production environment resource inventory showing a running Nginx application" width="100%"><br><sub>Environment inventory shows the running application, domain routing, and target server.</sub> |

## Capabilities

| Area | Verified capability | Origin |
| --- | --- | --- |
| Infrastructure | SSH-managed Docker hosts, server validation, environments, projects, and team isolation | Platform foundation |
| Application orchestration | Repository/Dockerfile and image deployments, lifecycle controls, deployment history/logs, variables, and proxy routing | Platform foundation |
| Execution | Redis-backed jobs processed by Horizon; remote Docker/Compose build and startup execution | Platform foundation |
| Failure intelligence | Deterministic category, confidence, redacted evidence excerpt, and remediation in failed deployment details | **Infraxis extension** |
| Risk assessment | Advisory findings for rollout constraints, health checks, and cached Sentinel resource pressure | **Infraxis extension** |
| Reliability | Authorization checks, secret-aware log handling, conservative unknown outcomes, and update protection | Combined |

## Architecture

```mermaid
flowchart LR
  subgraph P[Presentation]
    B[Browser] --> UI[Blade + Livewire]
    UI <--> R[Reverb realtime]
  end
  subgraph A[Application]
    UI --> L[Laravel application / API]
    L --> AUTH[Fortify, policies & team authorization]
    L --> RISK[Risk assessment]
    L --> Q[Deployment jobs]
    L --> INTEL[Failure classifier]
  end
  subgraph S[State & execution]
    L --> PG[(PostgreSQL)]
    L <--> REDIS[(Redis)]
    REDIS --> H[Horizon workers]
    H --> Q
  end
  subgraph I[Managed infrastructure]
    Q -->|SSH| HOST[Docker host]
    HOST --> D[Docker Engine]
    D --> PROXY[Reverse proxy]
    PROXY --> WORK[Deployed workloads]
    D --> SENT[Sentinel]
    SENT -. cached telemetry .-> RISK
  end
```

```mermaid
flowchart LR
  A[Authorized deployment request] --> V[Configuration validation]
  V --> J[Persist queue record & dispatch job]
  J --> H[Horizon worker]
  H --> S[SSH remote execution]
  S --> B[Prepare source / build context]
  B --> D[Docker build or pull]
  D --> C[Start replacement container]
  C --> HC{Health / route readiness}
  HC -->|success| P[Proxy routing]
  P --> OK[Persist success & status]
  HC -->|failure| F[Persist failed logs & status]
  D -->|failure| F
  F --> I[Failure intelligence from redacted evidence]
  I --> UI[Deployment details]
```

Risk assessment is presented before a deploy action but is advisory-only; it does not enter the blocking execution path. Detailed pipeline and topology diagrams are in [docs/architecture.md](docs/architecture.md).

## Engineering extensions

### Deployment Failure Intelligence

| Decision | Implementation and trade-off |
| --- | --- |
| Evidence boundary | Uses visible stderr deployment lines, excludes hidden/command output, and redacts text before analysis. This favors safe, explainable evidence over exhaustive raw-log parsing. |
| Classification | Ordered deterministic signatures distinguish timeout, dependency, registry/image pull, configuration, connectivity, health-check, build, and image-security-gate failures. |
| Confidence | A single specific signature is High; a generic build wrapper is Medium. Missing, conflicting, or multiple signals return `Unknown failure` / Low confidence. |
| Operator output | Returns a short evidence excerpt and category-specific remediation in existing failed deployment details. Successful deployments receive no diagnosis. |
| Coverage | Unit tests cover precedence, ambiguity, and image-gate handling; feature tests cover redaction, authorization, and display behavior. |

### Pre-deployment Risk Assessment

| Signal | Advisory interpretation |
| --- | --- |
| Server availability | Unreachable, unusable, disabled, or placeholder hosts are High risk. |
| Rolling replacement constraints | Host port mappings, fixed container names, and static `--ip` / `--ip6` settings are High risk on non-Swarm hosts because a parallel replacement is constrained. |
| Health coverage | A disabled application health check with no detected image health check is Medium risk. |
| Cached telemetry | CPU, memory, and disk thresholds produce Medium/High findings. The assessment reads the cached Sentinel summary only; it never starts an SSH probe. |
| Unknown data | Disabled, stale, unavailable, or incomplete telemetry remains `Unknown`, never healthy. |

Findings are aggregated as High, Medium, Unknown, or Low and shown in the application heading. The design keeps deployment availability under operator control while making constraints and uncertainty visible.

## Validation

| Scope | Verified result |
| --- | --- |
| Custom extensions | 23 tests passed · 78 assertions passed |
| Broader targeted verification | 71 tests passed · 172 assertions passed |
| Frontend | Production build passed |
| Remote validation | SSH connection validation succeeded after credential correction |
| Runtime demonstration | A real Nginx application deployed; a controlled Docker build failure was classified; correction recovered the application through the local proxy |
| Risk behavior | Disabled health checks and missing telemetry were reported as advisory findings |

**Demonstration sequence:** Successful Deployment → Controlled Build Failure → Evidence-Driven Diagnosis → Configuration Correction → Successful Recovery.

| Local observation | Duration |
| --- | ---: |
| Initial deployment | 125 s |
| Controlled failure | 13 s |
| Recovery deployment | 26 s |

These are single local observations, not benchmarks. Broader runtime and automated verification preceded the final credential-fixture cleanup and SSH provisioning corrections; no additional runtime testing is claimed for the final published snapshot.

## Technology stack

| Category | Verified technology |
| --- | --- |
| Frontend | Blade, Livewire 3.8, Alpine.js, Tailwind CSS 4.3, Vite 8.3, JavaScript |
| Backend | PHP 8.4, Laravel 12.72, Laravel Actions |
| Database | PostgreSQL |
| Caching & queues | Redis, Laravel Horizon 5.51 |
| Realtime | Laravel Reverb 1.13, Pusher protocol |
| Infrastructure | Docker Engine, Docker Compose, SSH-managed Linux hosts |
| Networking | Managed Traefik or Caddy proxy routing; optional Sentinel metrics service |
| Testing & quality | Pest 4, Playwright browser plugin, Laravel Pint, PHPStan, Rector |
| Development | Docker Compose development services, Vite, Mailpit, MinIO, isolated testing host |

## Local development

Prerequisites: Docker Engine with Compose, Git, and a host able to run the repository’s development scripts. The application’s PHP and Node toolchains run in the provided containers; do not install dependencies separately for this workflow.

```bash
git clone https://github.com/shrijadwivedi-web/Infraxis.git
cd Infraxis
./scripts/dev start
./scripts/dev urls
```

`scripts/dev start` creates an instance per branch, provisions an ignored local SSH keypair for the `testing-host` when needed, and chooses KVM/Lima or the Docker testing host according to the local environment. Configure local values in the untracked `.env` only; never commit keys, `.dev/`, volumes, or environment files. The main checkout serves the app on `http://localhost:8000`; `./scripts/dev urls` is authoritative for worktree ports.

```bash
# Execute tests inside the application container
./scripts/dev exec php artisan test --compact tests/Unit/DeploymentFailureClassifierTest.php tests/Feature/DeploymentFailureIntelligenceTest.php tests/Unit/DeploymentRiskAssessmentTest.php tests/Feature/DeploymentRiskAssessmentTest.php

# Frontend build inside the development instance
./scripts/dev exec npm run build

# Safely stop containers and retain data for the next start
./scripts/dev stop
```

Do not use the upstream production installer for this repository: it installs upstream artifacts rather than this customized source.

## Security and release engineering

- Development SSH keys are generated locally, Git-excluded, and mounted into the testing host as `authorized_keys`.
- Team policies and resource-scoped authorization protect reads and mutations; deployment diagnostics repeat authorization before revealing data.
- Failure analysis operates on redacted, eligible visible log output. Risk assessment uses cached telemetry and avoids an on-demand remote probe.
- Automatic and manual upstream update paths are disabled by default so upstream images cannot silently replace Infraxis customizations.
- Development services use isolated containers, networks, and volumes. Keep the control plane private and do not publish local infrastructure credentials.

Full cloud hosting is not currently available; this README intentionally provides no live deployment URL.

## Repository map

```text
app/
  Services/DeploymentFailureClassifier.php   deterministic failure analysis
  Services/DeploymentRiskAssessment.php      advisory configuration/telemetry analysis
  Services/SentinelMetricsClient.php          cached Sentinel metric access
  Livewire/Project/Application/               application/deployment UI integration
resources/views/livewire/                     Blade + Livewire interface
config/                                       queue, Horizon, Reverb, and application settings
docker/  docker-compose*.yml  scripts/dev     local infrastructure and instance management
tests/Unit/ tests/Feature/                     Pest verification
docs/architecture.md                          architecture, pipelines, and topology
public/infraxis-logo.svg                      project identity
```

## Attribution and license

Infraxis is built on [Coolify](https://github.com/coollabsio/coolify), retaining its Apache-2.0 licensed orchestration foundation and required notices. Infraxis-specific work is limited to the deterministic deployment failure intelligence and advisory pre-deployment risk assessment described above. See [LICENSE](LICENSE) for the Apache License 2.0; preserve applicable upstream and third-party notices when redistributing.
