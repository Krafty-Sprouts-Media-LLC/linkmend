<?php

/**
 * Reads every published article, two thousand in a run.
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
use KraftySprouts\Linkmend\Report;
use KraftySprouts\Linkmend\Store;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ItemQuery;
use Teme\Contracts\Content\PublishedCounter;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;

/** The first half of a check of the whole site: what every article links to. CheckPosts is the second. */
final readonly class CheckSite implements JobHandler
{
    public const string KEY = 'check-site';

    /** What a second check is told while one runs. */
    public const string BUSY = 'A check is already running.';

    /** Articles asked for at once. */
    private const int EACH = 100;

    public function __construct(
        private ContentReader $content,
        private PublishedCounter $counter,
        private ArticleReader $articles,
        private Jobs $jobs,
        // Few runs, because each is a line in Tools › Jobs; two thousand is a few minutes of the thirty a long job has.
        private int $most = 2000,
    ) {}

    public function handle(JobContext $context): void
    {
        $check = $context->payload()['check'] ?? null;
        $after = $context->payload()['after'] ?? null;
        $total = $this->counter->countPublished(new ItemQuery);

        if (! is_string($check)) {
            if (Report::check()['state'] === 'running') {
                $context->summary(self::BUSY);

                return;
            }

            // Only starts it: a run cut off while reading is tried again with its payload, and so knows its own check.
            $check = Store::startCheck($total);
            $this->jobs->queue(self::KEY, ['check' => $check], null, new QueueOptions(uniqueKey: 'check-site:'.$check));
            $context->summary('Started a check of the whole site.');

            return;
        }

        // Carried from run to run, never added up in the table, so a run tried again counts once.
        $before = $read = (int) ($context->payload()['read'] ?? 0);

        do {
            $page = $this->content->published(new ItemQuery(after: is_string($after) ? $after : null, limit: self::EACH));

            foreach ($page->items as $done => $item) {
                if ($done % 25 === 0) {
                    $context->progress(min($read + $done, $total), $total, 'Reading articles');
                }

                $this->articles->read($item->id);
            }

            $read += count($page->items);
            $after = $page->next;
            Store::moveCheck($check, $read);
        } while ($after !== null && $read - $before < $this->most);

        if ($after !== null) {
            $this->jobs->queue(self::KEY, ['check' => $check, 'after' => $after, 'read' => $read], null, new QueueOptions(uniqueKey: 'check-site:'.$check));
            $context->summary('Read '.number_format($read).' of '.number_format($total).' articles so far.');

            return;
        }

        Store::withdrawUnseen($check);
        $this->jobs->queue(CheckPosts::KEY, ['check' => $check], null, new QueueOptions(uniqueKey: 'check-posts:'.$check));
        $context->summary(self::closing($read, Store::unread()));
    }

    /**
     * What a finished check says.
     *
     * @param  list<string>  $tooLarge  the titles of articles too large to read
     */
    public static function closing(int $read, array $tooLarge): string
    {
        $line = 'Read '.number_format($read).($read === 1 ? ' article.' : ' articles.');
        $large = count($tooLarge);

        if ($large === 0) {
            return $line;
        }

        $named = array_map(fn (string $title): string => '“'.mb_substr($title, 0, 80).'”', array_slice($tooLarge, 0, 3));

        return $line.' '.$large.($large === 1 ? ' is' : ' are').' too large to read: '.implode(', ', $named).($large > 3 ? ' and '.($large - 3).' more.' : '.');
    }
}
