<?php

/**
 * One link to a post, as an article holds it.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Linkmend\Links;

/** A link to a post: which post, the words it is on and those around it, and what kind of place holds it. */
final readonly class FoundLink
{
    /**
     * @param  string  $target  the post's ID, in lower case
     * @param  string  $words  the linked words; empty for a picture
     * @param  string  $before  the words before it in the same block
     * @param  string  $after  the words after it
     * @param  string  $place  text, caption, picture, button or imported
     */
    public function __construct(
        public string $target,
        public string $words,
        public string $before,
        public string $after,
        public string $place,
    ) {}
}
