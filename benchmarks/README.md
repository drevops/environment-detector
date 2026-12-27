# Performance benchmarks

This PHPBench suite measures the environment detector's real hot paths. Run `composer benchmark` to compare against the committed baseline locally. A manually dispatched CI run regenerates the committed baseline, as [Comparison and baseline](#-comparison-and-baseline) explains.

## 📏 What is measured

- **`DetectionBenchmark`** - the once-per-request cold path. Each subject resets the detector every revolution, so the measurement covers a full discovery, type resolution and settings application. A warm `init()` returns early and would skip all 3. Subjects: local (no platform, no context), an active Drupal context on the native and container stacks, an active platform resolving its type, and the full platform + stack + context path.
- **`InitBenchmark`** - repeated `isProd()` checks on a warm environment. The detector resets once per iteration, so the measured cost is the repeated checks after detection settles.
- **`DiscoveryBenchmark`** - how registering extra platforms/stacks/contexts (0, 1, 2, 5, 10) scales the cold detection cost. Each subject calls `active()` on every entry of the ring it extends.

Each `DetectionBenchmark` subject checks which stack the host resolves before it measures. `benchDetectLocal`, `benchDetectDrupalNative` and `benchDetectPlatform` need the native stack. `benchDetectDrupalContainer` and `benchDetectFullStack` need the container stack, which they activate by setting `DOCKER`. The container probe also reads `/.dockerenv` and `/proc/1/cgroup`, so clearing env vars can't hide a container host. Run the suite outside a container, because on a container host the native subjects report an error.

## ✅ Verdict

Performance is acceptable. Detection runs in microseconds with no algorithmic hotspot. Loading is constant-based (no filesystem scanning), and the detector resolves the active platform, stack and context once each and caches them. Most full cold detections take single-digit to low-double-digit microseconds, and a warm type check takes a fraction of a microsecond. The native-host Drupal path is the one notable outlier, as [Optimization notes](#-optimization-notes) explains.

The following table lists mean times from the committed baseline, measured on the CI runner (Linux, PHP 8.3). Absolute times depend on the machine, so use them to spot large shifts:

| Path | Time |
| --- | --- |
| `benchDetectLocal` (local, no context) | ~9 μs |
| `benchDetectPlatform` (active platform + type) | ~9 μs |
| `benchDetectFullStack` (platform + container + Drupal) | ~14 μs |
| `benchDetectDrupalContainer` (Drupal context, container) | ~15 μs |
| `benchDetectDrupalNative` (Drupal context, native host) | ~31 μs |
| `benchIsAfterInit` warm `isProd()` | sub-microsecond per call |

Peak memory is ~2 MB across all subjects.

## 💡 Cost in context

Detection takes microseconds (μs) and runs once per request during settings load. A microsecond is a thousandth of a millisecond, so the scale is easy to misread. A Drupal page aiming for a ~200 ms response has a budget of 200,000 μs. A full cold detection of a few tens of microseconds is on the order of 0.01% of it, so further optimization makes no noticeable difference to a real request.

For scale, within a single request:

| Work | Order of magnitude |
| --- | --- |
| Full page response (target) | ~200 ms (200,000 μs) |
| Framework class autoloading, cold | ~10-16 ms |
| 1 database query | ~0.2-2 ms (200-2,000 μs) |
| **Full cold environment detection** | **~0.01-0.03 ms (tens of μs)** |
| 1 `getenv()` | ~0.001 ms (~1 μs) |

Opcode caching keeps these numbers low in production. PHP compiles each source file to bytecode on first use. OPcache stores that bytecode in shared memory and serves it on every later request. The autoloader's work of finding, parsing and compiling the detector's classes happens on the first request after PHP starts, and every later request reuses it. Preloading goes further and loads classes into shared memory before the first request runs.

So the object-oriented structure costs close to nothing in a warm process: the platform, stack and context classes, their interfaces and the trait. What remains at runtime is the small, irreducible work of inspecting the environment to identify the active platform, stack and context.

This is why the detector stays a set of small classes. Collapsing it into 1 procedural file would remove only the structural overhead OPcache already amortizes, a few microseconds in production. The flat version would still run every probe, and it would lose the testability and extensibility of the ring model. The benchmark exists to catch a regression that makes detection orders of magnitude slower.

## 🔬 Optimization notes

3 design choices keep detection fast:

1. **The container probe runs once.** DDEV and Lando match on their own environment variables, so only the generic container stack probes the host. `Container::isContainer()` caches the result for the run, and `Environment::reset()` clears it. On a native host the probe checks every signal, including the filesystem, before it finds no container. This makes `benchDetectDrupalNative` the slowest path.
2. **Drupal settings skip reflection.** `DispatchesContextualizationTrait` calls the Drupal method of a platform or stack through its typed interface. It uses reflection only for custom contexts.
3. **`is()` reads the environment variable, by design.** `Environment::is()` calls `getenv('ENVIRONMENT_TYPE')` each time. The variable is the single source of truth for the type: both the override input and the published output. A static copy could silently diverge from it.

## 📊 Comparison and baseline

The benchmark runs on every pull request and every push to `main`. It compares each run against the committed baseline. On a pull request from a branch in this repository, it posts the comparison as a comment. On a push to `main`, it posts the results to the "Performance benchmarks" issue. It's a **tracking signal** and never fails CI.

Each CI run lands on a different shared GitHub runner, and runner speed varies ~15-25% between jobs. A fresh run compared against a committed baseline shifts that much from run to run, whatever the code does, so a hard gate would fail at random. Generating the baseline on CI doesn't fix this, because the candidate run still lands on a different runner. A reliable hard gate needs the baseline and the candidate measured in the same job on the same runner, so the runner offset cancels out.

The committed baseline in `.phpbench/storage/` is the comparison reference, generated on a CI runner. To refresh it, run the "Benchmark PHP" workflow manually (Run workflow / `workflow_dispatch`) on the target branch. The workflow regenerates the baseline on the runner, removes the previous one and commits the single replacement back. To refresh a feature branch's baseline, run the workflow on that branch. The fastest sub-microsecond subjects carry the most variance, so treat their deltas as noise.
