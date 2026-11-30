# Infraxis architecture notes

This document expands the README diagrams. It describes repository behavior, not a hosted service topology.

## Deployment failure intelligence pipeline

```mermaid
flowchart TD
  F[Failed deployment record] --> L[Visible deployment log lines]
  L --> E[Eligible stderr only]
  E --> R[Redact secrets]
  R --> G{Recorded image scan gate?}
  G -->|blocked| IG[Image security gate - High]
  G -->|not blocked| M[Deterministic signature matching]
  M --> S{One specific category?}
  S -->|yes| C[Category + High confidence]
  S -->|generic build only| B[Build failure + Medium confidence]
  S -->|conflicting or insufficient| U[Unknown failure + Low confidence]
  IG --> O[Evidence excerpt + recommendation]
  C --> O
  B --> O
  U --> O
  O --> D[Authorized deployment-details interface]
```

Specific signatures cover timeout, dependency, registry/image pull, configuration, connectivity, health-check, and build failure. The classifier deliberately does not infer beyond evidence: warnings and retry lines are ignored, and competing signals remain unknown.

## Pre-deployment risk assessment pipeline

```mermaid
flowchart TD
  A[Application configuration] --> X[Assess configuration]
  H[Server availability] --> X
  X --> R1[High: unavailable host]
  X --> R2[High: ports, fixed name, static IP constrain rolling update]
  X --> R3[Medium: no application or image health check]
  S[Cached Sentinel summary] --> F{Metrics enabled, in sync, and cached?}
  F -->|yes| P[Evaluate CPU, memory, disk pressure]
  F -->|no| U[Unknown telemetry finding]
  P --> R4[Medium / High pressure finding]
  R1 --> A1[Aggregate highest severity]
  R2 --> A1
  R3 --> A1
  R4 --> A1
  U --> A1
  A1 --> UI[Advisory callout before deploy]
  UI -. does not block .-> D[Deployment action]
```

Cached summaries are retrieved with `SentinelMetricsClient::cachedSummary`; assessment does not open SSH. Disabled, stale, absent, and incomplete telemetry is explicitly Unknown.

## Infrastructure topology

```mermaid
flowchart TB
  subgraph DEV[Verified local Docker development topology]
    DEVUI[Browser :8000] --> APP[Coolify/Infraxis container]
    APP --> PG[(PostgreSQL container)]
    APP --> REDIS[(Redis container)]
    APP --> VITE[Vite container]
    APP --> TH[testing-host container]
    TH --> SOCK[/Docker socket/]
  end
  subgraph PROD[Conceptual self-hosted control-plane topology]
    CP[Infraxis control plane] --> DB[(PostgreSQL)]
    CP <--> CACHE[(Redis / queues)]
    CACHE --> WORKER[Horizon workers]
    WORKER -->|SSH| HOST[Managed Linux Docker host]
    HOST --> PROXY[Reverse proxy]
    PROXY --> APPS[Applications & databases]
  end
```

The development `testing-host` is intentionally local and uses an injected generated public key plus the local Docker socket. It is not a production deployment recommendation. Production topology is conceptual because no cloud-hosted Infraxis environment is claimed.
