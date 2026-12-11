<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Tests\Platforms;

use DrevOps\EnvironmentDetector\Contexts\Drupal;
use DrevOps\EnvironmentDetector\Contexts\DrupalContextualizerInterface;
use DrevOps\EnvironmentDetector\DispatchesContextualizationTrait;
use DrevOps\EnvironmentDetector\Environment;
use DrevOps\EnvironmentDetector\Platforms\AbstractPlatform;
use DrevOps\EnvironmentDetector\Tests\EnvironmentDetectorTestCase;
use DrevOps\EnvironmentDetector\Tests\Fixtures\NotDrupalContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(AbstractPlatform::class)]
#[CoversTrait(DispatchesContextualizationTrait::class)]
final class AbstractPlatformTest extends EnvironmentDetectorTestCase {

  public function testIdDefaultsToConst(): void {
    $platform = new class() extends AbstractPlatform {

      public function active(): bool {
        return FALSE;
      }

      public function type(): ?string {
        return NULL;
      }

    };

    $this->assertSame('undefined', $platform->id());
  }

  public function testContextualizeViaCapabilityInterface(): void {
    $platform = new class() extends AbstractPlatform implements DrupalContextualizerInterface {

      public function active(): bool {
        return TRUE;
      }

      public function type(): ?string {
        return NULL;
      }

      public function contextualizeDrupal(Drupal $context): void {
        $context->settings['applied'] = 'drupal';
      }

    };

    $settings = [];
    $config = [];
    $context = new Drupal($settings, $config);

    $platform->contextualize($context);

    // The typed capability interface is resolved and called directly.
    $this->assertSame(['applied' => 'drupal'], $settings);
  }

  public function testContextualizeViaRuntimeReflection(): void {
    $platform = new class() extends AbstractPlatform {

      /**
       * Records whether the runtime per-context method ran.
       */
      public bool $contextualized = FALSE;

      public function active(): bool {
        return TRUE;
      }

      public function type(): ?string {
        return NULL;
      }

      public function contextualizeNotDrupalContext(NotDrupalContext $context): void {
        $this->contextualized = TRUE;
      }

    };

    // A context with no capability interface is dispatched by name at runtime.
    $platform->contextualize(new NotDrupalContext());

    $this->assertTrue($platform->contextualized);
  }

  public function testContextualizeWithoutMatchingMethodIsNoop(): void {
    $platform = new class() extends AbstractPlatform {

      public function active(): bool {
        return TRUE;
      }

      public function type(): ?string {
        return NULL;
      }

    };

    $settings = [];
    $config = [];
    $context = new Drupal($settings, $config);

    $platform->contextualize($context);

    // No capability interface and no runtime method, so nothing is applied.
    $this->assertSame([], $settings);
    $this->assertSame([], $config);
  }

  #[DataProvider('dataProviderTypeFromBranch')]
  public function testTypeFromBranch(string $branch, string $expected): void {
    $platform = new class() extends AbstractPlatform {

      public function active(): bool {
        return TRUE;
      }

      public function type(): ?string {
        return NULL;
      }

      public function resolve(string $branch): string {
        return $this->typeFromBranch($branch);
      }

    };

    $this->assertSame($expected, $platform->resolve($branch));
  }

  public static function dataProviderTypeFromBranch(): \Iterator {
    yield 'main' => ['main', Environment::STAGE];
    yield 'master' => ['master', Environment::STAGE];
    yield 'release' => ['release/1.0', Environment::STAGE];
    yield 'hotfix' => ['hotfix/1.0', Environment::STAGE];
    yield 'develop' => ['develop', Environment::DEVELOPMENT];
    yield 'release without slash' => ['release', Environment::PREVIEW];
    yield 'feature' => ['feature/foo', Environment::PREVIEW];
    yield 'empty' => ['', Environment::PREVIEW];
  }

  public function testTypeFromBranchOverriddenDevelopmentBranch(): void {
    $platform = new class() extends AbstractPlatform {

      protected const DEVELOPMENT_BRANCH = 'main';

      public function active(): bool {
        return TRUE;
      }

      public function type(): ?string {
        return NULL;
      }

      public function resolve(string $branch): string {
        return $this->typeFromBranch($branch);
      }

    };

    $this->assertSame(Environment::DEVELOPMENT, $platform->resolve('main'));
    $this->assertSame(Environment::STAGE, $platform->resolve('master'));
  }

}
