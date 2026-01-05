---
name: universal-logging-implementation
description: Implement or enhance structured, environment-aware logging in existing projects across frontend, backend, and API layers. Use when asked to add logging, standardize log formats/levels, audit logging coverage, or introduce correlation IDs without breaking behavior.
---

# Universal Logging Implementation

## Overview

Implement or improve logging in any project while preserving behavior, extending existing logs, and enforcing a consistent message format.

## Workflow

1. Analyze the project and environment.
2. Identify existing logging and gaps.
3. Define logging standards and mapping to current libraries.
4. Implement logging by layer (frontend, backend, API).
5. Verify safety and output the required report.

## 1) Project Analysis (required)

- Detect languages, frameworks, and runtime targets (frontend, backend, API, full-stack).
- Detect API style (REST, GraphQL, RPC) and request lifecycle.
- Detect environments via config or env vars (development, staging, production).
- Identify logging libraries, formats, and levels already in use.
- Note missing or weak areas and plan additions without removing existing logs.

## 2) Logging Standards

### Levels

Use all supported levels: DEBUG, INFO, WARN, ERROR, FATAL (if supported).

### Message Format

Enforce a consistent message format. Prefer this structure:

[TIMESTAMP] [LEVEL] [LAYER] [MODULE] [ACTION] - MESSAGE | CONTEXT

Example:
2025-01-02T10:15:22Z INFO BACKEND AuthService LoginAttempt - User login started | userId=123

If the existing logger is JSON-based, map the same fields to JSON keys and keep the logger style consistent.

## 3) Frontend Logging Rules

Implement logs for:
- App initialization and boot sequence.
- Route or page transitions.
- User interactions (click, submit, navigation).
- API request start, success, failure.
- Runtime and network errors.

Rules:
- Never log secrets or PII.
- Use verbose logging in development, minimal structured logging in production.

## 4) Backend Logging Rules

Implement logs for:
- Startup and shutdown.
- Configuration loading and feature flags.
- Request lifecycle (received -> handled -> response sent).
- Business logic entry and exit.
- Warning conditions and errors (include stack traces).

Rules:
- Generate a correlation ID per request and propagate it.
- Never log secrets or credentials.
- Ensure logging is thread-safe or async-safe.

## 5) API Logging Rules

Implement logs for:
- Incoming requests (method, path).
- Response status and execution time.
- Validation failures.
- External service calls.
- Retry, timeout, and circuit-breaker events.

Rules:
- Mask tokens and PII.
- Explicitly log slow or failed requests.

## 6) If Logging Does Not Exist

- Select an industry-standard logging library for the detected stack.
- Add minimal configuration only.
- Implement logging without altering business logic.
- Apply environment-based behavior: development = verbose, production = concise and structured.

## 7) Verification and Safety Checks (required)

### Static
- No syntax or lint errors.
- No unused imports.
- Build passes.

### Runtime
- App starts without errors.
- APIs respond correctly.
- Frontend renders and functions normally.

### Logging Validation
- Logs appear at correct levels.
- Messages follow the standard format.
- No sensitive data is logged.

## 8) Required Output

Always provide:
1. Summary of logging changes.
2. List of modified files with purpose.
3. Log coverage checklist:
   - Frontend: YES / NO
   - Backend: YES / NO
   - API: YES / NO
4. Sample logs for each layer.
