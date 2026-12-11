<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Benchmarks;

use DrevOps\EnvironmentDetector\Contexts\Drupal;
use DrevOps\EnvironmentDetector\Environment;
use PhpBench\Attributes as Bench;

/**
 * Benchmarks the real cold detection and contextualization paths.
 *
 * Each subject neutralizes the ambient environment and sets up its scenario
 * once per iteration, then resets the detector on every revolution. Each
 * revolution measures the full once-per-request cost of discovery, type
 * resolution and settings application, not the early return of a warm init().
 *
 * @package DrevOps\EnvironmentDetector\Benchmarks
 */
class DetectionBenchmark extends AbstractBenchmark {

  /**
   * Neutral environment: no platform, no container.
   */
  public function setUpLocal(): void {
    $this->neutralizeEnvironment();
    $this->requireStack('native');
  }

  /**
   * Containerised environment.
   */
  public function setUpContainer(): void {
    $this->neutralizeEnvironment();
    putenv('DOCKER=TRUE');
    $this->requireStack('container');
  }

  /**
   * Active Lagoon platform resolving a production tier.
   */
  public function setUpLagoon(): void {
    $this->neutralizeEnvironment();
    $this->putLagoonEnv();
    $this->requireStack('native');
  }

  /**
   * Active Lagoon platform inside a container.
   */
  public function setUpLagoonContainer(): void {
    $this->neutralizeEnvironment();
    $this->putLagoonEnv();
    putenv('DOCKER=TRUE');
    $this->requireStack('container');
  }

  /**
   * Set the env vars of a Lagoon production environment.
   */
  protected function putLagoonEnv(): void {
    putenv('LAGOON_KUBERNETES=remote');
    putenv('LAGOON_ENVIRONMENT_TYPE=production');
    putenv('LAGOON_PROJECT=example');
    putenv('LAGOON_GIT_SAFE_BRANCH=main');
    putenv('LAGOON_ROUTES=https://example.com,https://www.example.com');
  }

  /**
   * Benchmark a cold local detection with no platform and no context.
   */
  #[Bench\Revs(50)]
  #[Bench\Iterations(20)]
  #[Bench\Warmup(2)]
  #[Bench\RetryThreshold(5)]
  #[Bench\BeforeMethods(['setUpLocal'])]
  public function benchDetectLocal(): void {
    $this->resetDetector();

    Environment::init();
  }

  /**
   * Benchmark a cold detection that contextualizes Drupal on the native host.
   */
  #[Bench\Revs(50)]
  #[Bench\Iterations(20)]
  #[Bench\Warmup(2)]
  #[Bench\RetryThreshold(5)]
  #[Bench\BeforeMethods(['setUpLocal'])]
  public function benchDetectDrupalNative(): void {
    $this->resetDetector();

    $settings = ['hash_salt' => 'benchmark'];
    $config = [];

    Environment::init(contexts: [new Drupal($settings, $config)]);
  }

  /**
   * Benchmark a cold detection that contextualizes Drupal inside a container.
   */
  #[Bench\Revs(50)]
  #[Bench\Iterations(20)]
  #[Bench\Warmup(2)]
  #[Bench\RetryThreshold(5)]
  #[Bench\BeforeMethods(['setUpContainer'])]
  public function benchDetectDrupalContainer(): void {
    $this->resetDetector();

    $settings = ['hash_salt' => 'benchmark'];
    $config = [];

    Environment::init(contexts: [new Drupal($settings, $config)]);
  }

  /**
   * Benchmark a cold detection of an active platform resolving its type.
   */
  #[Bench\Revs(50)]
  #[Bench\Iterations(20)]
  #[Bench\Warmup(2)]
  #[Bench\RetryThreshold(5)]
  #[Bench\BeforeMethods(['setUpLagoon'])]
  public function benchDetectPlatform(): void {
    $this->resetDetector();

    Environment::init();
  }

  /**
   * Benchmark the maximal path: active platform, container stack and context.
   */
  #[Bench\Revs(50)]
  #[Bench\Iterations(20)]
  #[Bench\Warmup(2)]
  #[Bench\RetryThreshold(5)]
  #[Bench\BeforeMethods(['setUpLagoonContainer'])]
  public function benchDetectFullStack(): void {
    $this->resetDetector();

    $settings = ['hash_salt' => 'benchmark'];
    $config = [];

    Environment::init(contexts: [new Drupal($settings, $config)]);
  }

}
