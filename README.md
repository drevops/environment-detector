<p align="center">
  <a href="" rel="noopener">
  <img width=100px height=100px src="logo.png" alt="Environment Detector"></a>
</p>

<h1 align="center">Zero-config environment type detection</h1>

<div align="center">

[![GitHub Issues](https://img.shields.io/github/issues/drevops/environment-detector.svg)](https://github.com/drevops/environment-detector/issues)
[![GitHub Pull Requests](https://img.shields.io/github/issues-pr/drevops/environment-detector.svg)](https://github.com/drevops/environment-detector/pulls)
[![Test PHP](https://github.com/drevops/environment-detector/actions/workflows/test-php.yml/badge.svg)](https://github.com/drevops/environment-detector/actions/workflows/test-php.yml)
[![codecov](https://codecov.io/gh/drevops/environment-detector/graph/badge.svg?token=Q2S80GFSF6)](https://codecov.io/gh/drevops/environment-detector)
![GitHub release (latest by date)](https://img.shields.io/github/v/release/drevops/environment-detector)
![LICENSE](https://img.shields.io/github/license/drevops/environment-detector)
![Renovate](https://img.shields.io/badge/renovate-enabled-green?logo=renovatebot)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/drevops/environment-detector/badge)](https://scorecard.dev/viewer/?uri=github.com/drevops/environment-detector)
[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/18012/badge)](https://www.bestpractices.dev/projects/18012)

[![Vortex Ecosystem](https://img.shields.io/badge/%F0%9F%8C%80-Vortex%20Ecosystem-2C5A68?style=for-the-badge&labelColor=65ACBC)](https://github.com/drevops/vortex)
</div>

---

Environment Detector answers 1 question with no configuration: **what kind of environment is this code running in?** It reads the hosting platform or CI platform the code runs on and resolves 1 environment type: `local`, `ci`, `development`, `preview`, `stage` or `production`. It also recognizes the stack beneath the code, such as the native host or a container.

## ✨ Features

- No configuration: the first call detects and caches the type.
- Recognizes hosting platforms (Acquia, Lagoon, Pantheon, Skpr, Tugboat, Upsun) and CI platforms (GitHub Actions, GitLab CI, CircleCI).
- Recognizes the stack it runs on (native host, Container, DDEV, Lando).
- Turnkey Drupal integration: 1 line in `settings.php` detects the environment and applies its Drupal settings.
- Extensible with custom platforms, stacks and contexts, plus a safe fallback type.

## 📦 Installation

Environment Detector needs PHP 8.3 or later. Install it with Composer:

```bash
composer require drevops/environment-detector
```

## 🚀 Usage

The detector works in any PHP application and ships a turnkey integration for Drupal.

> [!WARNING]
> The detector resolves a host it doesn't recognize to `local`, or to `ci` when `CI` is set. If your host isn't one of the [built-in platforms](#-platforms), set the `ENVIRONMENT_TYPE` environment variable on each of its environments, such as `production` on the live site. A live site detected as `local` runs with your local settings, such as verbose errors.

### Drupal

Add this line to `settings.php`, after the line that sets `$settings['hash_salt']`, to detect the environment and apply its Drupal settings:

```php
require DRUPAL_ROOT . '/../vendor/drevops/environment-detector/environment.drupal.php';
```

The detector recognizes Drupal by a non-empty `$settings['hash_salt']` or `$config['system.site']['uuid']`. When the line runs before either is set, it applies nothing.

With that line in place, the detector:

- resolves the environment type and writes it to `$settings['environment']`;
- adds the universal loopback trusted hosts (`^localhost$`, `^127\.0\.0\.1$`);
- applies the active platform's Drupal settings, such as the Lagoon reverse proxy and routes, the Upsun route hosts as trusted hosts or the Acquia config and temp paths;
- applies the active stack's Drupal settings, such as the container service-host allowlist and `LOCALDEV_URL`.

The file loads with `require`, so it runs in the caller's scope. It passes the site's own `$settings` and `$config` to the detector by reference, so the detector writes to the variables Drupal core reads. A library that wrote to the global `$settings` would update a different variable, and Drupal would never see the settings. To extend or override the settings, see [Contexts](#-contexts).

On Skpr, also run `composer require skpr/config`. Without that package, the detector resolves the type but applies no Skpr settings.

#### Example `settings.php`

The following `settings.php` applies the detected settings, then adds its own settings per environment type:

```php
<?php

use DrevOps\EnvironmentDetector\Environment;

$settings['config_sync_directory'] = '../config/default';
$settings['hash_salt'] = getenv('DRUPAL_HASH_SALT');

require DRUPAL_ROOT . '/../vendor/drevops/environment-detector/environment.drupal.php';

if (Environment::isProd()) {
  $config['system.performance']['css']['preprocess'] = TRUE;
  $config['system.performance']['js']['preprocess'] = TRUE;
}

if (Environment::isLocal()) {
  $config['system.logging']['error_level'] = 'verbose';
}

if (file_exists($app_root . '/' . $site_path . '/settings.local.php')) {
  include $app_root . '/' . $site_path . '/settings.local.php';
}
```

The `is*()` calls read the type the `require` line detected. Settings after the `require` line override the detected settings.

#### Change the fallback or add detectors

To change the [fallback](#-configuration) or register your own platforms, stacks or contexts, replace the `require` line with the `Environment::init()` call it makes, plus your arguments:

```php
use DrevOps\EnvironmentDetector\Contexts\Drupal;
use DrevOps\EnvironmentDetector\Environment;
use MySite\Environment\CustomHosting;

$settings['hash_salt'] = getenv('DRUPAL_HASH_SALT');

Environment::init(
  fallback: Environment::STAGE,
  platforms: [new CustomHosting()],
  contexts: [new Drupal($settings, $config)],
);
```

`CustomHosting` is the example platform from [Platforms](#-platforms). Keep `new Drupal($settings, $config)` in `contexts`, because it binds the site's own arrays. Call `Environment::init()` only once. Only the first `init()` call takes effect, so an `init()` call before the `require` line turns the Drupal integration off.

#### Where custom classes live

The detector uses the custom classes you pass to `init()`, so their files can live in any directory `settings.php` can load from. `settings.php` runs before Drupal registers module namespaces, so a class in a custom module's `src/` directory isn't found there. Autoload the classes from your project's root `composer.json`:

```json
{
  "autoload": {
    "psr-4": {
      "MySite\\Environment\\": "src/Environment/"
    }
  }
}
```

Run `composer dump-autoload` after you add the entry. To skip Composer, load each class file with `require_once` before the `Environment::init()` call.

### Any PHP application

Detect the environment type directly through the static facade:

```php
use DrevOps\EnvironmentDetector\Environment;

if (Environment::isProd()) {
  // Apply production settings.
}
```

The first call auto-detects and caches the result. The full set is `isLocal()`, `isCi()`, `isDev()`, `isPreview()`, `isStage()`, `isProd()`, plus `Environment::is('custom-type')` for custom types.

The detected type is also written to the `ENVIRONMENT_TYPE` environment variable:

```php
Environment::init();
if (getenv('ENVIRONMENT_TYPE') === Environment::PRODUCTION) {
  // ...
}
```

If `ENVIRONMENT_TYPE` is already set, the detector uses that value. Set it to force a type while debugging.

## 🌍 Environment types

The built-in platforms resolve to 1 of the following types:

| Type | What it is | Lifespan |
|------|-----------|----------|
| `local` | Your own machine or local stack (native host, DDEV, Lando, Docker); no hosting platform is active. | Persistent (developer-owned) |
| `ci` | An automated CI runner (GitHub Actions, GitLab CI, CircleCI). | Ephemeral, per job |
| `development` | A shared, long-lived hosting environment for ongoing integration work. Also the safe [fallback](#-configuration). | Persistent |
| `preview` | A short-lived, throwaway per-branch or per-PR environment with its own fully-built site on its own standalone URL. | Ephemeral |
| `stage` | A persistent pre-production environment that mirrors production; used for UAT, QA and release sign-off. | Persistent |
| `production` | The live environment serving real users. | Persistent |

`preview` is the only ephemeral, per-change tier with its own URL. A custom platform can return its own type, which you check with `Environment::is('custom-type')`.

## 🔍 How it works

A run is a set of nested rings, from the outermost ring inward to the application:

```text
┌─ PLATFORM ── hosting (tiered) · CI (flat) · none ⇒ local ───────────────┐
│   ┌─ STACK ── native · container · ddev · lando ────────────────────┐   │
│   │   ┌─ RUNTIME ── PHP 8.x ────────────────────────────────────┐   │   │
│   │   │   ┌─ APP / CONTEXT ── Drupal ───────────────────────┐   │   │   │
│   │   │   └─────────────────────────────────────────────────┘   │   │   │
│   │   └─────────────────────────────────────────────────────────┘   │   │
│   └─────────────────────────────────────────────────────────────────┘   │
└─────────────────────────────────────────────────────────────────────────┘
```

- **Platform** - the outermost ring, and the *only* one that decides the type. A hosting platform maps to `production`/`stage`/`development`/`preview`; a CI platform maps to `ci`; with no platform at all the type is `local` (or `ci` when a generic `CI` signal is present).
- **Stack** - the substrate the run sits in (`native`, `container`, `ddev`, `lando`). A stack nests inside a platform and never decides the type. It can only update the context.
- **Context** - the app or framework that receives the detected settings, such as Drupal.
- **Runtime** (PHP) completes the picture. The detector doesn't detect it.

2 rules follow from the model:

1. **At most 1 platform is active.** 2 active platforms, such as Acquia *and* Lagoon, are a misconfiguration, so detection throws an exception.
2. **Exactly 1 stack is always active.** The most specific match wins, so DDEV beats the generic `container`, and the native host matches when nothing else does. A container inside Acquia or inside CI is an inner ring, so it never collides with the platform.

When a context is active, it applies its own generic changes first, then the active platform applies its own on top, followed by the active stack. This also happens when `ENVIRONMENT_TYPE` is pre-set.

## 🔧 Configuration

`init()` is optional, because the `is*()` methods initialize the detector on first use. Call `init()` before any `is*()` call to register custom detectors or change the fallback. After the first `init()` or `is*()` call, further `init()` calls do nothing:

```php
Environment::init(
  contextualize: TRUE,                 // Apply context settings automatically (default).
  fallback: Environment::DEVELOPMENT,  // Type used when a platform cannot resolve its tier.
  platforms: [new MyHostingPlatform()],
  stacks: [new MyStack()],
  contexts: [new MyContext()],
);
```

`platforms`, `stacks` and `contexts` take instances or class names, such as `MyStack::class`. A platform or stack whose ID is already registered throws an exception.

On a Drupal site, make this call in place of the `require` line, as [Change the fallback or add detectors](#change-the-fallback-or-add-detectors) shows.

To apply the context settings at a point you choose, pass `contextualize: FALSE` and call `Environment::contextualize()` later.

To detect again in the same process, such as between tests, call `Environment::reset()` and unset `ENVIRONMENT_TYPE` with `putenv('ENVIRONMENT_TYPE')`. The reset also drops your custom platforms, stacks and contexts, so pass them to `init()` again. `Environment::reset(TRUE)` restores the default fallback too.

The fallback applies only when a platform is active but returns no type. It defaults to `development`, which keeps local settings out of production and production settings out of local.

## 🏢 Platforms

The following platforms are built in:

- [Acquia](src/Platforms/Acquia.php)
- [CircleCI](src/Platforms/CircleCi.php)
- [GitHub Actions](src/Platforms/GitHubActions.php)
- [GitLab CI](src/Platforms/GitLabCi.php)
- [Lagoon](src/Platforms/Lagoon.php)
- [Pantheon](src/Platforms/Pantheon.php)
- [Skpr](src/Platforms/Skpr.php)
- [Tugboat](src/Platforms/Tugboat.php)
- [Upsun](src/Platforms/Upsun.php), which covers Upsun Flex and Upsun Fixed (Platform.sh)

### How platforms map to types

Each hosting platform maps its own signal to a type. `preview` is the catch-all: a platform types any environment it can't place in a persistent tier as `preview`.

The name-based platforms, Acquia, Pantheon and Skpr, read an environment **name**. A recognized name maps to a persistent tier, and any other name is a `preview`. The branch-based platforms, Lagoon and Upsun, read the environment's type first. For a `development` environment, they resolve the tier from the deployed Git branch, which Lagoon reads from `LAGOON_GIT_BRANCH` and Upsun from `PLATFORM_BRANCH`.

The following table lists the signal each hosting platform reads and the values that map to each type:

| Platform | Signal | `production` | `stage` | `development` | `preview` |
|----------|--------|--------------|---------|---------------|-----------|
| Acquia | `AH_SITE_ENVIRONMENT` | `prod` | `stage`, `test` | `dev` | any other name, such as an `ode*` on-demand environment |
| Pantheon | `PANTHEON_ENVIRONMENT` | `live` | `test` | `dev` | any other name (multidev) |
| Skpr | `SKPR_ENV` | `prod` | `stg` | `dev` | any other name |
| Lagoon | `LAGOON_ENVIRONMENT_TYPE` | env-type `production`, or the `ENVIRONMENT_PRODUCTION_BRANCH` branch | `main`/`master`, `release/*`, `hotfix/*` | `develop` branch | env-type `development` on any other branch, or any other or missing env-type |
| Upsun | `PLATFORM_ENVIRONMENT_TYPE` | type `production` | type `staging`, or type `development` on `main`/`master`, `release/*`, `hotfix/*` | type `development` on the `develop` branch | type `development` on any other branch, or any other type |
| Tugboat | `TUGBOAT_PREVIEW_ID` | never | never | never | always |

Every hosting platform except Lagoon is active when its signal is set. Lagoon is active when `LAGOON_KUBERNETES` is set, and reads its type from `LAGOON_ENVIRONMENT_TYPE`. Pantheon ignores a `PANTHEON_ENVIRONMENT` of `ddev` or `lando`, which some local development tools set.

Lagoon and Upsun resolve a `development` environment's branch with the same rules, so a branch resolves to the same type on both. On Lagoon, `main`/`master` resolve to `stage` unless one of them is named by `ENVIRONMENT_PRODUCTION_BRANCH`, in which case it is `production`. The branch names (`main`, `master`, `release/*`, `hotfix/*`, `develop`) are built-in conventions.

The `development` [fallback](#-configuration) applies only to custom platforms that return no type, because every built-in platform returns one. The CI platforms always resolve to `ci`. CircleCI is active when `CIRCLECI` is set, GitHub Actions when `GITHUB_WORKFLOW` is set and GitLab CI when `GITLAB_CI` is set.

Read the active platform:

```php
Environment::init();

if (Environment::getActivePlatform()?->id() === 'acquia') {
  // Acquia-specific logic.
}
```

To add a platform of your own, extend `AbstractPlatform`. The following platform applies Drupal settings through `DrupalContextualizerInterface`, and [Contexts](#-contexts) covers the other ways to apply settings:

```php
use DrevOps\EnvironmentDetector\Contexts\Drupal;
use DrevOps\EnvironmentDetector\Contexts\DrupalContextualizerInterface;
use DrevOps\EnvironmentDetector\Environment;
use DrevOps\EnvironmentDetector\Platforms\AbstractPlatform;

class CustomHosting extends AbstractPlatform implements DrupalContextualizerInterface {
  public const ID = 'customhosting';

  public function active(): bool {
    return isset($_SERVER['CUSTOM_ENV']);
  }

  public function type(): ?string {
    return match ($_SERVER['CUSTOM_ENV_TYPE'] ?? null) {
      'dev' => Environment::DEVELOPMENT,
      'qa' => 'qa',
      'live' => Environment::PRODUCTION,
      default => null,
    };
  }

  // Resolved automatically for the Drupal context. To handle a context defined
  // at runtime, override contextualize(ContextInterface $context) instead.
  public function contextualizeDrupal(Drupal $context): void {
    $context->settings['some_setting'] = 'value';
  }
}

Environment::init(platforms: [new CustomHosting()]);
```

## 🧱 Stacks

A stack is the substrate the run sits in, and it never decides the type. The detector checks the stacks in this order and uses the first that matches, with custom stacks checked between Lando and Container:

- [DDEV](src/Stacks/Ddev.php) matches when `IS_DDEV_PROJECT` is set.
- [Lando](src/Stacks/Lando.php) matches when `LANDO_INFO` is set.
- [Container](src/Stacks/Container.php) is the generic container fallback. It matches when `DOCKER` or `container` is set, when `/.dockerenv` or `/.dockerinit` exists or when `/proc/1/cgroup` mentions `docker` or `kubepods`.
- [Native](src/Stacks/Native.php) is the native host. It always matches, so it's the last-resort fallback.

Read the active stack:

```php
Environment::init();

if (Environment::getActiveStack()?->id() === 'ddev') {
  // DDEV-specific logic.
}
```

To add a stack of your own, extend `AbstractStack`. The following stack applies Drupal settings through `DrupalContextualizerInterface`:

```php
use DrevOps\EnvironmentDetector\Contexts\Drupal;
use DrevOps\EnvironmentDetector\Contexts\DrupalContextualizerInterface;
use DrevOps\EnvironmentDetector\Stacks\AbstractStack;

class CustomStack extends AbstractStack implements DrupalContextualizerInterface {
  public const ID = 'customstack';

  public function active(): bool {
    return getenv('CUSTOM_STACK') !== false;
  }

  // Resolved automatically for the Drupal context. To handle a context defined
  // at runtime, override contextualize(ContextInterface $context) instead.
  public function contextualizeDrupal(Drupal $context): void {
    $context->settings['some_setting'] = 'value';
  }
}

Environment::init(stacks: [new CustomStack()]);
```

## 🧩 Contexts

A context is the framework or app that receives the detected settings. An active context applies its own generic changes first. The active platform and the active stack then add theirs to the same target, as Lagoon does with its reverse-proxy and trusted-host settings.

A platform or stack applies settings to a context in 1 of 3 ways:

- For a context the library ships, implement that context's capability interface, such as [`DrupalContextualizerInterface`](src/Contexts/DrupalContextualizerInterface.php) for Drupal. The detector calls its typed method, `contextualizeDrupal()`.
- For a custom context, add a public method named `contextualize` followed by the context's short class name, such as `contextualizeCustomContext()`. The detector calls it when that context is active.
- To handle any context yourself, override `contextualize(ContextInterface $context)`.

The built-in platforms and stacks use the capability interface.

The built-in [Drupal](src/Contexts/Drupal.php) context holds the site's `$settings` and `$config` by reference. The 1-line [Drupal integration](#drupal) sets it up.

> [!NOTE]
> Drupal is the only built-in context, and the ring model works with any framework. We welcome contexts for other frameworks, such as WordPress, Laravel and Symfony. Open an issue or a pull request to add one.

### Custom contexts

To add a context of your own, implement `ContextInterface`. Bind the framework's state by reference in the constructor, then write to it in `contextualize()`, as the built-in Drupal context does:

```php
use DrevOps\EnvironmentDetector\Contexts\ContextInterface;

class CustomContext implements ContextInterface {
  // Hold the framework's own config by reference so the changes land in the
  // array the framework reads back, not a separate copy.
  public array $config;

  public function __construct(array &$config = []) {
    $this->config = &$config;
  }

  public function id(): string {
    return 'myframework';
  }

  public function active(): bool {
    return class_exists('MyFramework');
  }

  public function contextualize(): void {
    $this->config['custom_value'] = $_SERVER['custom_value'] ?? 'default';
  }
}

// $config is the framework's own configuration array, in scope here.
Environment::init(contexts: [new CustomContext($config)]);
```

A context you register with a built-in context's ID, such as `drupal`, replaces that built-in. At most 1 context can be active, and 2 active contexts throw an exception. `Environment::getActiveContext()` returns the active context, or `NULL` when none is active.

## 🔑 Environment variables

The following table lists the variables you set yourself, to override detection or to shape the settings a context applies. All are optional. [Platforms](#-platforms) and [Stacks](#-stacks) list the detection signals that providers and tools set.

| Variable | Effect | Applies to | When unset |
|----------|--------|------------|------------|
| `ENVIRONMENT_TYPE` | If set before detection, the value is used verbatim and overrides all detection (handy for forcing a type while debugging); the resolved type is written back here either way. | Core | Detection runs and populates it. |
| `CI` | When no platform is active, a truthy value resolves the type to `ci` instead of `local`. Most CI providers set it automatically. | Core | Treated as not-CI, so `local`. |
| `ENVIRONMENT_PRODUCTION_BRANCH` | Names the Git branch deployed as production, so that branch resolves to `production`. With `LAGOON_PROJECT` set and `LAGOON_GIT_SAFE_BRANCH` unset, the branch name also forms the Drupal `cache_prefix`. | Lagoon | Branches are typed by built-in conventions only. |
| `DRUPAL_CONFIG_PATH` | Sets the Drupal `config_sync_directory`. | Acquia | Falls back to the Acquia-provided `config_vcs_directory`. |
| `DRUPAL_TMP_PATH` | Sets the Drupal `file_temp_path` explicitly; takes precedence over `DRUPAL_TMP_PATH_IS_SHARED`. | Acquia | `/tmp`, or the shared path when `DRUPAL_TMP_PATH_IS_SHARED` is set. |
| `DRUPAL_TMP_PATH_IS_SHARED` | When truthy and `AH_SITE_GROUP` is set, points `file_temp_path` at the shared GFS mount (`/mnt/gfs/<group>.<env>/tmp`). | Acquia | `file_temp_path` stays `/tmp`. |
| `DRUPAL_ACQUIA_SETTINGS_FILE` | Overrides the path to the Acquia-provided `*-settings.inc` file that is included. | Acquia | `/var/www/site-php/<group>/<group>-settings.inc`. |
| `LOCALDEV_URL` | The site's local development URL, whose host is added as a Drupal `trusted_host_patterns` entry (the scheme, port, path and credentials are dropped). | Container, DDEV and Lando stacks | No entry is added for the local URL. |
| `SERVICE_HOSTS` | Comma-separated internal service hostnames merged with the built-in container allowlist into a single Drupal `trusted_host_patterns` alternation regex (entries are trimmed, blanks dropped and regex metacharacters escaped). | Container, DDEV and Lando stacks | Only the built-in service-host allowlist (`web`, `app`, `webserver`, `nginx`, `apache`, `apache2`) is added. |

The `DRUPAL_*` variables, `LOCALDEV_URL` and `SERVICE_HOSTS` take effect only when the [Drupal](#-contexts) context is active.

## 🤝 Contribute

[`CONTRIBUTING.md`](CONTRIBUTING.md) lists the commands that install the dependencies and run the linters, tests and benchmarks. [`RELEASING.md`](RELEASING.md) lists the steps to release a version.

## 🔒 Security

The detector trusts the PHP process environment. It reads environment variables and a few fixed files, such as `/.dockerenv` and `/proc/1/cgroup`, to detect the platform and the stack. Anyone who can set environment variables for the process controls the detected type and the settings the detector writes. A pre-set `ENVIRONMENT_TYPE` replaces the detected type.

The detector writes the type to the `ENVIRONMENT_TYPE` environment variable. When the Drupal context is active, it also writes Drupal settings, such as `trusted_host_patterns`, file paths and reverse proxy settings. Variables such as `LAGOON_ROUTES`, `PLATFORM_ROUTES`, `SERVICE_HOSTS` and `LOCALDEV_URL` become `trusted_host_patterns` entries. On Skpr, a request with an `X-Forwarded-For` header turns on Drupal's reverse proxy settings, limited to Skpr's IP ranges.

Treat `AH_SITE_GROUP` and `DRUPAL_ACQUIA_SETTINGS_FILE` as code: on Acquia, the detector runs `require` on the settings file they name.

To report a vulnerability privately, follow [`SECURITY.md`](SECURITY.md). It also lists the versions that get security fixes.

---

_This repository was created using the [Scaffold](https://getscaffold.dev/) project template_
