<?php

/**
 * Reads one article after it is published.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Linkmend\Jobs;

use KraftySprouts\Linkmend\Reading\ArticleReader;
use KraftySprouts\Linkmend\Reading\PostCheck;
use KraftySprouts\Linkmend\Store;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;

/** Reads one article's links, then checks the posts they lead to. */
final readonly class ReadItem implements JobHandler
{
    public const string KEY = 'read-item';

    public function __construct(private ArticleReader $articles, private PostCheck $posts) {}

    public function handle(JobContext $context): void
    {
        $item = $context->payload()['item'] ?? null;

        if (! is_string($item)) {
            throw JobFailed::permanently('No article was named to read.');
        }

        $trusted = in_array('manage', $context->permissions(), true);
        // One that visitors can't open may still be what other articles link to.
        $check = $this->articles->read($item) ? Store::linkedFrom($item) : [$item];

        foreach ($check as $post) {
            $this->posts->record($post, $context->personId(), $trusted);
        }
    }
}
