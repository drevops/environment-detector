# Contributing

Thank you for considering a contribution to this project. Follow this guide to install the dependencies and run the same linters, tests and benchmarks that CI runs on your pull request. Run every command from the repository root. To release a version, follow [`RELEASING.md`](RELEASING.md).

## 🧪 Run the checks

Install the dependencies, then run the linters and the tests:

```bash
composer install
composer lint
composer test
```

To fix the PHP_CodeSniffer and Rector issues that the linters report, run `composer lint-fix`. To write a coverage report to `.logs/`, enable the PCOV or Xdebug extension and run `composer test-coverage`. Xdebug also needs `XDEBUG_MODE=coverage`.

To compare the detection performance against the committed baseline, run `composer benchmark`. [`benchmarks/README.md`](benchmarks/README.md) explains the benchmarks and how to refresh the baseline.

## 📬 Submit a change

Follow these rules for every pull request:

- Work on a branch, or on a fork if you can't push to this repository.
- Add tests with every feature and every bug fix. A test for a bug fix fails without the fix.
- Fix every issue that `composer lint` reports.
- Open the pull request against `main`, and keep its branch up to date with `main`.
- Make every required check pass. The `main` branch ruleset blocks the merge until they do.

The `main` branch ruleset requires these checks:

| Check | Workflow | What it runs |
|---|---|---|
| `PHP 8.3, Deps normal, ubuntu-latest` and the 7 other `PHP` jobs | `Test PHP` | The tests on PHP 8.3 to 8.6, with normal and lowest dependencies. The PHP 8.4 normal job also runs `composer lint` and the coverage threshold |
| `benchmark-php` | `Benchmark PHP` | A performance comparison that never fails the build |
| `Audit` | `Audit` | OpenSSF Scorecard. It's skipped on pull requests |
| `Security` | `Audit` | CodeQL on the workflows and Semgrep on the PHP code |
| `CodeQL` | `Audit` | The code scanning result for the CodeQL analysis that the `Security` job uploads |
| `Semgrep OSS` | `Audit` | The code scanning result for the Semgrep scan that the `Security` job uploads |
| `codecov/patch`, `codecov/project` | `Test PHP` | The Codecov coverage of the changed lines and of the whole project, from the PHP 8.4 normal job |

The ruleset also blocks the merge when CodeQL reports an error or a security alert of high severity or above.

To report a security issue, follow [`SECURITY.md`](SECURITY.md) instead of opening a pull request.

## 🧰 Maintain the project

Only the project's maintainers need the steps in this section.

### Update from the template

To pull the latest infrastructure from the Scaffold template into this project, ask Claude Code to "update scaffold". Claude Code follows the instructions in [`AGENTS.md`](https://github.com/drevops/environment-detector/blob/main/AGENTS.md).

### Configure the GitHub repository

To apply the Scaffold repository settings, labels, security settings and rulesets to this project's GitHub repository, run the following command in the project's root directory:

```bash
curl -fsSL https://getscaffold.dev/install.sh | bash -s -- github
```

The command needs [GitHub CLI](https://cli.github.com) and a GitHub token in `SCAFFOLD_GITHUB_TOKEN`. The [GitHub repository setup](https://getscaffold.dev/github) page lists the permissions the token needs.

After the repository is configured, follow [Harden your project](https://getscaffold.dev/harden) for the security steps that only the project's owner can take, such as earning the OpenSSF Best Practices badge.
