<?php

/**
 * Who a job of Linkmend's runs for.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Linkmend\Jobs;

use Teme\Contracts\Jobs\JobContext;
use Throwable;

/** The person a run acts for, if any, and whether they may edit everyone's articles. */
final readonly class ActingFor
{
    public ?string $personId;

    public bool $trusted;

    public function __construct(JobContext $context)
    {
        try {
            $personId = $context->personId();
        } catch (Throwable) {
            // A scheduled publication has no person, and Teme throws rather than answering null.
            $personId = null;
        }

        $this->personId = $personId;
        $this->trusted = $personId !== null && in_array('manage', $context->permissions(), true);
    }
}
