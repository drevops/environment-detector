<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Contexts;

/**
 * Context interface.
 *
 * A context is the framework or CMS that runs in the environment. Once
 * detected, it applies changes to the running environment, such as setting
 * environment variables or changing configuration files.
 *
 * @package DrevOps\EnvironmentDetector\Contexts
 */
interface ContextInterface {

  /**
   * Get the context ID.
   *
   * @return string
   *   The context ID.
   */
  public function id(): string;

  /**
   * Check if the context is active.
   *
   * An implementation reads the state it holds (for example values injected
   * at construction), environment variables, or configuration files.
   *
   * @return bool
   *   TRUE if the context is active, FALSE otherwise.
   */
  public function active(): bool;

  /**
   * Apply the context.
   *
   * An implementation applies changes to the state it holds, environment
   * variables, or configuration files. Framework settings injected by
   * reference at construction let the framework read the changed arrays back.
   */
  public function contextualize(): void;

}
