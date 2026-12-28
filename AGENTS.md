# AGENTS.md

This file provides guidance to AI agents when working with code in this repository.

## Development Commands

**Always use the following Composer scripts - never invoke the underlying binaries directly** (`vendor/bin/phpstan`, `vendor/bin/phpcs`, `vendor/bin/phpunit`, `vendor/bin/rector`, `vendor/bin/phpbench`). The scripts set the correct config, paths and environment, so a raw invocation can silently diverge from CI.

### Code quality
- `composer lint` - Run all code quality checks (PHPCS, PHPStan, Rector dry-run)
- `composer lint-fix` - Fix code quality issues (Rector + PHPCBF)

### Tests
- `composer test` - Run PHPUnit tests without coverage
- `composer test-coverage` - Run PHPUnit tests with coverage reports

### Performance Benchmarking
- `composer benchmark` - Run PHPBench performance tests and compare against baseline
- `composer benchmark-baseline` - Update the performance baseline (after performance improvements or significant changes)
- `composer benchmark -- --filter=DiscoveryBenchmark` - Run specific performance benchmark

### Single test
- `composer test -- --filter=testMethodName` - Run specific test method

### Other Commands
- `composer reset` - Clean vendor directory and composer.lock

## Architecture Overview

This is a PHP library for zero-config environment type detection across multiple hosting providers and development environments.

Detection is modeled as nested rings. A run wraps from an outer ring down to the application: a **Platform** contains a **Stack**, which contains the runtime, which contains the application **Context**. Only the outermost ring (Platform) decides the environment type; an empty outer ring means the run is local.

### Core Components

**Environment Class (`src/Environment.php`)**
- Main entry point and static facade
- Manages platform/stack/context registration and discovery
- Provides convenience methods: `isLocal()`, `isCi()`, `isDev()`, `isPreview()`, `isStage()`, `isProd()`, `is()`
- Handles the fallback type
- Populates `ENVIRONMENT_TYPE` environment variable

**Platform System (`src/Platforms/`)**
- The outermost ring - hosting providers (Acquia, Lagoon, Pantheon, Skpr, Tugboat, Upsun) and CI services (CircleCI, GitHub Actions, GitLab CI)
- Platforms implement `PlatformInterface` and extend `AbstractPlatform`
- The ONLY ring that carries the environment type
- At most 1 platform can be active at a time (2 active platforms is a misconfiguration and throws)
- Platforms map internal states to standard types: `ci`, `development`, `preview`, `stage`, `production`

**Stack System (`src/Stacks/`)**
- Inner ring - the substrate the environment runs in (the native host, a container or a more specific container like DDEV or Lando)
- A specific container extends `Container`; `Container` is the generic container fallback, and `Native` (the bare-metal host) is registered last so a stack is always active
- Stacks never carry the environment type (no `type()`) and never collide with a platform
- Exactly 1 stack is always active - the most specific container that matches, or the native host on bare metal; the active stack may contribute settings

**Context System (`src/Contexts/`)**
- The app/framework where settings land - apply changes after environment detection
- Drupal is the only built-in context
- Contexts implement `ContextInterface` and extend `AbstractContext`
- At most 1 context can be active at a time

### Key Patterns

- **Static Facade**: All functionality accessed through `Environment::` static methods
- **Nested Rings**: Platform (decides type) wraps Stack (substrate, no type) wraps Context (settings target)
- **Constant-based Loading**: Platforms, stacks and contexts loaded from protected constants (no filesystem scanning)
- **Associative Storage**: Platforms/stacks/contexts stored by ID as keys for O(1) duplicate detection
- **Environment Variable Priority**: If `ENVIRONMENT_TYPE` is pre-set, it overrides detection
- **Fallback Safety**: Defaults to `development` type to prevent production settings in dev when a platform is active but its tier is unknown
- **Copy, Don't Share**: Each platform, stack and context holds its own detection and settings logic in full, even when another class has identical rules. Copy the code into each class; never extract it into a shared helper method in `AbstractPlatform`/`AbstractStack`/`AbstractContext`, a trait or a utility class. Each class must read on its own, so a change to 1 provider is visible in that provider's file and never changes another provider by side effect

### Usage Flow

1. `Environment::init()` - Initialize detection and populate env var
2. Platform discovery finds the single active platform based on environment variables/files
3. The active platform returns the environment type (no platform: `ci` when a `CI` signal is present, otherwise `local`)
4. Optional context applies generic changes; the active platform and the active stack then apply their own context-specific changes
5. Result stored in `ENVIRONMENT_TYPE` env var

## Code Standards

- PHP 8.3+ required with strict types
- Follows Drupal coding standards through PHPCS
- PHPStan level 9 static analysis
- Rector for code modernization
- All code must have `declare(strict_types=1)`

## Test approach

- PHPUnit 12 with strict configuration
- Test base classes: `EnvironmentDetectorTestCase`, `PlatformTestCase`, `StackTestCase`
- Coverage reports generated in `.logs/.coverage-html/`
- Fixtures stored in `tests/fixtures/` for platform-specific data

### Performance Testing

- PHPBench measures the real detection and contextualization hot paths. Cold-path subjects reset the detector each revolution, so they measure a full once-per-request detection. Without the reset, they'd measure a warm early return. The warm subject keeps a per-iteration reset to measure repeated checks.
- Benchmarks in `benchmarks/` directory measure:
  - `DetectionBenchmark` - cold detection of the following:
    - The local environment
    - An active Drupal context on the native and container stacks
    - An active platform resolving its type
    - The full platform + stack + context path
  - `InitBenchmark` - repeated `isProd()` type checks on a warm environment
  - `DiscoveryBenchmark` - how registering extra platforms/stacks/contexts (0,1,2,5,10) scales the cold detection cost
- Reports generated as JSON, HTML and CSV in `.logs/performance-report.*`
- CI runs performance tests without xdebug/pcov for accurate measurements
- See `benchmarks/README.md` for the performance verdict and the design choices that keep detection fast

#### Baseline Management

- Baselines stored in `.phpbench/storage/` directory (tracked in git)
- The benchmark is report-only: it runs on every pull request and posts its comparison against the committed baseline, but never fails CI. Each CI run lands on a different shared runner whose speed varies ~15-25% between jobs, so a hard gate against a committed baseline can't be made reliable. A reliable gate would require measuring baseline and candidate in the same job on the same runner
- The committed baseline is the comparison reference, generated on a CI runner. To refresh it, run the "Benchmark PHP" workflow manually (`workflow_dispatch`) on the target branch. The workflow regenerates the baseline on the runner, removes the previous one and commits the single replacement back
- Results are also posted as a running trend on the "Performance benchmarks" issue on each push to main

## File Structure

```
environment.drupal.php       # Drupal entry point, required from settings.php
src/
├── Environment.php          # Main facade class
├── DispatchesContextualizationTrait.php # Calls the settings method for the active context
├── Platforms/               # Outermost ring - hosting and CI; decides the type
│   ├── PlatformInterface.php
│   ├── AbstractPlatform.php
│   └── [SpecificPlatform].php
├── Stacks/                  # Inner ring - substrate (native/container/ddev/lando); no type
│   ├── StackInterface.php
│   ├── AbstractStack.php
│   └── [SpecificStack].php
└── Contexts/                # App/framework where settings land
    ├── ContextInterface.php
    ├── AbstractContext.php
    ├── DrupalContextualizerInterface.php # Implemented by platforms and stacks with Drupal settings
    └── [SpecificContext].php
```

## Releasing

`RELEASING.md` describes how to release the project: where a release starts,
what a release publishes and the setup it needs. When asked to release a
version, follow it. Update it in the same change as any release workflow.

## Security audit

`.github/workflows/audit.yml` runs OpenSSF Scorecard, CodeQL and Semgrep. The
results appear under **Security > Code scanning** in the GitHub repository.

## Updating from the template

This project was generated from a template and can pull the template's latest
infrastructure (CI workflows, linting and test configuration) at any time. When
you are asked to "update scaffold", fetch the updater skill from the template
repository into the local `.claude/skills/` directory, then invoke it:

1. Create the target directory if it does not exist:

   ```bash
   mkdir -p .claude/skills/update-consumer-scaffold
   ```

2. Find the tag of the latest template release:

   ```bash
   gh release view --repo AlexSkrypnyk/scaffold --json tagName --jq .tagName
   ```

3. Download the skill of that release, with `TAG` replaced by the tag from
   step 2. A published release can't change, so the skill is the one that
   release shipped:

   ```bash
   curl -fsSL https://raw.githubusercontent.com/AlexSkrypnyk/scaffold/refs/tags/TAG/.scaffold/skills/update-consumer-scaffold/SKILL.md -o .claude/skills/update-consumer-scaffold/SKILL.md
   ```

4. Invoke the `update-consumer-scaffold` skill and follow its steps.

The skill directory is fetched on demand and is git-ignored - it is not
committed to the project.

## Configure the GitHub repository

When you are asked to configure the project's GitHub repository (settings,
labels or branch protection), run the following command in the project root:

```bash
curl -fsSL https://getscaffold.dev/install.sh | bash -s -- github
```

It needs GitHub CLI (`gh`) and a token in `SCAFFOLD_GITHUB_TOKEN`; it never
uses the logged-in `gh` account. It leaves the project files untouched. Add
`--dry-run` to print the changes without making them, and run with `--help`
for the section options.
