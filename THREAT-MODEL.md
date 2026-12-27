# Threat model: Environment Detector
<!-- threat-model-format: 1 -->

## System

Environment Detector is a PHP library that Composer installs into a web app.
It reads the process environment and a few fixed files, resolves 1 environment type and writes Drupal settings for the site.
It runs inside the app's own PHP process, on every request, before Drupal checks the request's host. It has no server, routes, storage or credentials of its own.
The site's developers and hosting provider operate it. The sites that use it are reachable from the internet (assumed).
The package ships `src/` and `environment.drupal.php`. The `tests/`, `benchmarks/` and `.github/` directories don't ship.

## Principals

- P1 Remote visitor: anyone who sends an HTTP request to a site that uses the library. Controls: request headers, including `Host` and `X-Forwarded-For`. Trusted for: nothing.
- P2 Outside contributor: anyone who opens an issue or a pull request from a fork. Controls: issue titles and text, pull request titles and the code that CI runs for the pull request. Trusted for: nothing.
- P3 Upstream publisher: the author of a GitHub Action, container image or Composer package that CI runs. Controls: the content of new releases. Trusted for: running in CI at the version the project accepted.
- P4 Hosting provider: Acquia, Lagoon, Pantheon, Skpr, Tugboat or Upsun. Controls: the provider's environment variables, `/etc/skpr/data` and the Acquia settings file. Trusted for: the environment type, route hosts, proxy ranges and code in the Acquia settings file.
- P5 Site owner: the developer who installs the library. Controls: `settings.php`, every argument of `Environment::init()`, custom platforms, stacks and contexts, and the process environment. Trusted for: everything in their own site.
- P6 Maintainer: a person with write access to this repository. Controls: merges, tags, releases and manual workflow runs. Trusted for: the content of a release.

## Assets

- A1 Correct environment type: a production site typed as `local` or `development` can expose debug output and developer settings.
- A2 Trusted host list: a pattern that matches an attacker's host allows host header attacks, such as poisoned password reset links and cache entries.
- A3 Client address and protocol: a forged value defeats the site's address-based access rules, rate limits and logs.
- A4 Code execution in the site's PHP process: the attacker gains the site's data and secrets.
- A5 Released package: a malicious commit or tag reaches every site that updates.
- A6 CI tokens and the `CODECOV_TOKEN` secret: the attacker can write to the repository, its issues or its pull requests, or upload false coverage.

## Wanted

- W1 A trusted host pattern that matches a host the site doesn't serve, through a missing anchor, an unescaped character or a wildcard that is too wide. Where: S2. Why: it turns off Drupal's host check for that host. (assumed)
- W2 A value from an HTTP request that changes the environment type, a file path or a trusted host pattern. Where: S1, S2, S3. Why: a remote visitor is trusted for nothing. (assumed)
- W3 A production environment that resolves to `local`, `ci` or `development` from the values its provider really sets. Where: S1. Why: sites switch on developer settings by type. (assumed)
- W4 A reverse proxy setting that makes Drupal trust a forwarded header from an address outside the provider's ranges. Where: S2. Why: a visitor could forge their address. (assumed)
- W5 A new way to load or run code from a path, class name or method name that P1 or P2 can influence. Where: S1, S3. Why: it gives code execution in the site. (assumed)
- W6 A workflow that runs code or text from P2 with a write token or a secret. Where: S4. Why: it leads to the repository and to releases. (assumed)
- W7 A change that lets a new upstream release reach `main` with fewer checks. Where: S4. Why: it leads to CI tokens and to releases. (assumed)

## Not wanted

The owners haven't listed any class yet.

## Validation

- V1 A finding names the principal, the input that principal controls and each step from that input to the operation that does harm. (assumed)
- V2 A finding that claims an attacker controls an environment variable shows how P1 or P2 sets that variable. `README.md`, section "Security", states that the library trusts the process environment.
- V3 A trusted host finding gives the variable's value, the resulting pattern and a host that the pattern matches and the site doesn't serve. (assumed)
- V4 An environment type finding gives the full set of variables that the provider sets for that environment, with a link to the provider's documentation. (assumed)
- V5 To check a finding in S1, S2 or S3, add a case to the class's data provider in `tests/Platforms/`, `tests/Stacks/` or `tests/EnvironmentTest.php`, then run `composer test`.
- V6 A finding in S4 names the workflow, the event that starts it, the job's permissions and the step that uses the input. (assumed)

## Surfaces

### S1 Environment type detection

- paths: `src/Environment.php`, `src/Platforms/**`, `src/Stacks/**`
- reached by: P4, P5
- input: environment variables, `/.dockerenv`, `/.dockerinit`, `/proc/1/cgroup` and the arguments of `Environment::init()`
- invariants:
  - I1 2 active platforms stop detection with an exception. Enforced: `src/Environment.php` `getActivePlatform()`.
  - I2 An active platform that returns no type resolves to the fallback, which is `development` unless the site owner changes it. Enforced: `src/Environment.php` `discoverType()`.
  - I3 Only a platform, a pre-set `ENVIRONMENT_TYPE` or the `CI` variable decides the type. A stack never does. Enforced: `src/Environment.php` `discoverType()`.
  - I4 Every registered platform, stack and context implements its interface, and a duplicate ID throws. The 1 exception is a context passed to `init()`, which replaces the built-in with the same ID. Enforced: `src/Environment.php` `collectPlatforms()`, `collectStacks()`, `collectContexts()`.
  - I5 No built-in detector reads an HTTP request value to decide whether it is active or which type it returns. Enforced: `active()` and `type()` in each class of `src/Platforms/`, and `active()` in each class of `src/Stacks/`.
- sinks: `putenv('ENVIRONMENT_TYPE=...')`, which the site reads to choose its settings

### S2 Drupal host and proxy settings

- paths: `src/Contexts/Drupal.php`, `src/Platforms/Lagoon.php`, `src/Platforms/Skpr.php`, `src/Platforms/Upsun.php`, `src/Stacks/Container.php`
- reached by: P1, P4, P5
- input: `LAGOON_ROUTES`, `PLATFORM_ROUTES`, `SERVICE_HOSTS`, `LOCALDEV_URL`, the Skpr data files and the presence of the `X-Forwarded-For` header
- invariants:
  - I6 Every trusted host pattern starts with `^` and ends with `$`, and an alternation sits in a group between them. Enforced: `contextualize()` in `src/Contexts/Drupal.php` and `contextualizeDrupal()` in the other 4 files.
  - I7 Hosts from `SERVICE_HOSTS`, `LOCALDEV_URL`, `PLATFORM_ROUTES` and the Skpr host list pass through `preg_quote()`. Enforced: `contextualizeDrupal()` in `src/Stacks/Container.php`, `src/Platforms/Upsun.php` and `src/Platforms/Skpr.php`.
  - I8 An Upsun wildcard route matches exactly 1 subdomain label. Enforced: `src/Platforms/Upsun.php` `contextualizeDrupal()`.
  - I9 A `PLATFORM_ROUTES` value that isn't base64-encoded JSON adds no host. Enforced: `src/Platforms/Upsun.php` `routeHosts()`.
  - I10 Lagoon trusts the hosts in `LAGOON_ROUTES` and the internal host `nginx-php`, with no wildcard for the provider's domain. Enforced: `src/Platforms/Lagoon.php` `contextualizeDrupal()`.
  - I11 On Skpr, the `X-Forwarded-For` header only switches the proxy settings on. The trusted addresses come from the provider's `ip-ranges.json`. Enforced: `src/Platforms/Skpr.php` `contextualizeDrupal()`.
- sinks: `$settings['trusted_host_patterns']`, `$settings['reverse_proxy']`, `$settings['reverse_proxy_addresses']` and the other `reverse_proxy_*` settings

### S3 Drupal file paths and code loading

- paths: `environment.drupal.php`, `src/Contexts/**`, `src/DispatchesContextualizationTrait.php`, `src/Platforms/Acquia.php`, `src/Platforms/Skpr.php`
- reached by: P4, P5
- input: `AH_SITE_GROUP`, `AH_SITE_ENVIRONMENT`, `DRUPAL_ACQUIA_SETTINGS_FILE`, `DRUPAL_CONFIG_PATH`, `DRUPAL_TMP_PATH`, `DRUPAL_TMP_PATH_IS_SHARED`, the Skpr `config.json` and the class name of a custom context
- invariants:
  - I12 The Acquia settings file is the only file the library loads with `require` at a path from the environment. The path comes only from `DRUPAL_ACQUIA_SETTINGS_FILE` and `AH_SITE_GROUP`. Enforced: `src/Platforms/Acquia.php` `contextualizeDrupal()`.
  - I13 The dynamic method call uses the short class name of a context object that already implements `ContextInterface`. Enforced: `src/DispatchesContextualizationTrait.php` `contextualize()`.
  - I14 The Drupal context writes only to the `$settings` and `$config` arrays that the site passes by reference. Enforced: `src/Contexts/Drupal.php` `__construct()`.
- sinks: `require` in `src/Platforms/Acquia.php`, the dynamic method call, `file_temp_path`, `file_private_path`, `config_sync_directory` and the Twig `php_storage` directory

### S4 CI, dependency updates and releases

- paths: `.github/**`, `renovate.json`, `composer.json`
- reached by: P2, P3, P6
- input: pull request code and titles, issue titles, new upstream releases and manual workflow runs
- invariants:
  - I15 Every workflow sets `permissions: {}`, and each job asks only for the scopes it uses. Enforced: `.github/workflows/*.yml`.
  - I16 No workflow uses the `pull_request_target` trigger, so code from a fork runs with a read-only token and no secrets. Enforced: `on:` in `.github/workflows/*.yml`.
  - I17 Every action is pinned to a commit, and the Semgrep image is pinned to a digest. Enforced: `uses:` in `.github/workflows/*.yml` and the Semgrep step of `.github/workflows/audit.yml`.
  - I18 Every checkout sets `persist-credentials: false`, except the one in the manual `commit-baseline` job. That job pushes a commit and runs no project or dependency code. Enforced: `.github/workflows/*.yml`.
  - I19 The benchmark trend is posted only to an issue opened by an owner, member or collaborator. Enforced: `.github/workflows/benchmark-php.yml` "Find performance benchmarks issue".
  - I20 Titles in the draft release notes can't create links, images or mentions. The notes print no Git author name. Enforced: `.github/release-drafter.yml` `change-title-escapes`, `change-template`, `commit-template` and `template`.
  - I21 Renovate tracks each action by its full version and waits for a minimum release age. It leaves major updates and security updates open for a maintainer. Enforced: `renovate.json` `extends`, `minimumReleaseAge`, `vulnerabilityAlerts`, `packageRules`.
- sinks: `git push` in `commit-baseline`, the draft release, comments on issues and pull requests, and Renovate automerge

## Global invariants

- G1 The library reads 1 value from the HTTP request: whether `X-Forwarded-For` is present, on Skpr only. Enforced: `src/Platforms/Skpr.php` `contextualizeDrupal()`.
- G2 The library starts no process, opens no network connection and unserializes no data. Enforced: no such call exists in `src/` or `environment.drupal.php`.
- G3 The package has no runtime dependency other than PHP. Enforced: `composer.json` `require`.
