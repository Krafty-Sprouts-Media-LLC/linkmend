<?php

/**
 * Checks every post that articles link to, two hundred at a time.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Linkmend\Jobs;

use KraftySprouts\Linkmend\Reading\PostCheck;
use KraftySprouts\Linkmend\Store;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;

/** The second half of a check of the whole site: what became of each linked post. */
final readonly class CheckPosts implements JobHandler
{
    public const string KEY = 'check-posts';

    /** Posts checked in one run. */
    private const int EACH = 200;

    public function __construct(private PostCheck $posts, private Jobs $jobs) {}

    public function handle(JobContext $context): void
    {
        $check = $context->payload()['check'] ?? null;
        $after = $context->payload()['after'] ?? 0;

        if (! is_string($check)) {
            throw JobFailed::permanently('This only runs as part of a check of the whole site.');
        }

        $trusted = in_array('manage', $context->permissions(), true);
        $posts = Store::postsAfter((int) $after, self::EACH);

        foreach ($posts as $post) {
            $this->posts->record($post, $context->personId(), $trusted);
        }

        if (count($posts) === self::EACH) {
            Store::moveCheck($check, 0);
            $this->jobs->queue(self::KEY, ['check' => $check, 'after' => array_key_last($posts)], null, new QueueOptions(uniqueKey: 'check-posts:'.$check));

            return;
        }

        Store::finishCheck($check);
        $context->summary('Checked every post your articles link to.');
    }
}
