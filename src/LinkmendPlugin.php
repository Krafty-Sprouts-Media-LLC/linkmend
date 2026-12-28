<?php

/**
 * Linkmend's plugin class: what it hears, does in the background and draws.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Linkmend;

use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/** Joins Linkmend's parts to Teme. It holds no rules of its own. */
final readonly class LinkmendPlugin implements Plugin
{
    public function register(Hooks $hooks): void {}
}
