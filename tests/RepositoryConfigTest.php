<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests the repository automation configuration.
 */
#[CoversNothing]
final class RepositoryConfigTest extends TestCase {

  #[DataProvider('dataProviderReleaseNotesEscapeTitleCharacter')]
  public function testReleaseNotesEscapeTitleCharacter(string $character): void {
    $matched = preg_match("/^change-title-escapes: '(.+)'$/m", self::readFile('.github/release-drafter.yml'), $matches);

    $this->assertSame(1, $matched);
    $this->assertStringContainsString($character, $matches[1]);
  }

  public static function dataProviderReleaseNotesEscapeTitleCharacter(): \Iterator {
    yield 'backslash' => ['\\'];
    yield 'HTML tag' => ['<'];
    yield 'link or image' => ['['];
    yield 'mention' => ['@'];
    yield 'code span' => ['`'];
    yield 'URL scheme' => [':'];
    yield 'URL host' => ['.'];
  }

  #[DataProvider('dataProviderReleaseNotesOmitAuthorNames')]
  public function testReleaseNotesOmitAuthorNames(string $variable): void {
    $this->assertStringNotContainsString($variable, self::readFile('.github/release-drafter.yml'));
  }

  public static function dataProviderReleaseNotesOmitAuthorNames(): \Iterator {
    yield 'change authors' => ['$CHANGE_AUTHORS'];
    yield 'contributors' => ['$CONTRIBUTORS'];
    yield 'new contributors' => ['$NEW_CONTRIBUTORS'];
  }

  public function testReleaseNotesCommitTemplateOmitsAuthor(): void {
    $matched = preg_match("/^commit-template: '(.+)'$/m", self::readFile('.github/release-drafter.yml'), $matches);

    $this->assertSame(1, $matched);
    $this->assertStringNotContainsString('AUTHOR', $matches[1]);
  }

  public function testRenovateTracksFullActionVersions(): void {
    $config = json_decode(self::readFile('renovate.json'), TRUE, 512, JSON_THROW_ON_ERROR);

    $this->assertIsArray($config);
    $this->assertIsArray($config['extends']);
    $this->assertContains('helpers:pinGitHubActionDigestsToSemver', $config['extends']);
    $this->assertSame('3 days', $config['minimumReleaseAge']);
  }

  public function testBaselineCommitJobRunsNoDependencyCode(): void {
    $jobs = preg_split('/^  (?=[a-z-]+:$)/m', self::readFile('.github/workflows/benchmark-php.yml'));
    $this->assertIsArray($jobs);

    $write_jobs = array_values(array_filter($jobs, static fn(string $job): bool => str_contains($job, 'contents: write')));

    $this->assertCount(1, $write_jobs);
    $this->assertStringStartsWith('commit-baseline:', $write_jobs[0]);
    $this->assertStringNotContainsString('composer', $write_jobs[0]);
  }

  protected static function readFile(string $path): string {
    return (string) file_get_contents(__DIR__ . '/../' . $path);
  }

}
