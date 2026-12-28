<?php

/**
 * The Broken links page: its data, and what a person may do on it.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Linkmend\Admin;

use KraftySprouts\Linkmend\Jobs\CheckSite;
use KraftySprouts\Linkmend\Report;
use KraftySprouts\Linkmend\Store;
use Teme\Contracts\Admin\PageRequest;
use Teme\Contracts\Content\ItemQuery;
use Teme\Contracts\Content\PublishedCounter;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;
use Teme\Contracts\Site\SiteInfo;

/** Teme has checked the page's permission before anything here runs. */
final readonly class LinksPage
{
    public const string ID = 'links';

    public function __construct(private SiteInfo $site, private PublishedCounter $counter, private Jobs $jobs) {}

    /** @return array<string, mixed> */
    public function props(PageRequest $request): array
    {
        $text = fn (string $key): string => is_string($request->query[$key] ?? null) ? $request->query[$key] : '';
        $one = fn (string $key, array $allowed): string => in_array($text($key), $allowed, true) ? $text($key) : $allowed[0];
        $tab = $one('tab', ['broken', 'all', 'ignored']);
        $order = $one('order', ['most', 'least']);
        $search = mb_substr(trim(mb_scrub($text('q'))), 0, 100);

        return [
            'tab' => $tab,
            'q' => $search,
            'order' => $order,
            ...Report::rows($tab, $search, $order, self::number($text('page'))),
            'counts' => Report::counts(),
            'summary' => Report::summary(),
            'check' => Report::check(),
            'fix' => $this->fix(self::number($text('fix'))),
        ];
    }

    /** @param  array<string, mixed>  $input */
    public function act(string $action, array $input): ActionAnswer
    {
        return match ($action) {
            'check' => $this->check(),
            'ignore', 'restore' => $this->ignore($input['ids'] ?? null, $action === 'ignore'),
            // Waits for temecms/teme#1912: sending readers on from a dead address.
            // Waits for temecms/teme#1418: changing or taking out a link in every article at once.
            default => ActionAnswer::refused('Linkmend doesn’t know that action.'),
        };
    }

    private function check(): ActionAnswer
    {
        if (Report::check()['state'] === 'running') {
            return ActionAnswer::refused(CheckSite::BUSY);
        }

        $check = Store::startCheck($this->counter->countPublished(new ItemQuery));
        $this->jobs->queue(CheckSite::KEY, ['check' => $check], null, new QueueOptions(uniqueKey: 'check-site:'.$check));

        return ActionAnswer::accepted();
    }

    private function ignore(mixed $ids, bool $ignored): ActionAnswer
    {
        if (! is_array($ids) || $ids === [] || count($ids) > 100 || array_filter($ids, is_int(...)) !== $ids) {
            return ActionAnswer::refused('Choose what to ignore first.');
        }

        Store::ignore($ids, $ignored);

        return ActionAnswer::accepted();
    }

    /** @return array<string, mixed>|null */
    private function fix(int $id): ?array
    {
        $post = $id === 0 ? null : Report::one($id);

        if ($post === null) {
            return null;
        }

        $target = $post['target'];
        unset($post['target']);

        return [
            ...$post,
            // Publishing it, or making it public, mends every link to it.
            'editAddress' => in_array($post['state'], ['unpublished', 'private'], true) ? $this->site->editAddress($target) : null,
            'shown' => array_map(fn (array $link): array => ['editAddress' => $this->site->editAddress($link['item']), ...array_diff_key($link, ['item' => 1])], $post['shown']),
        ];
    }

    private static function number(string $text): int
    {
        return preg_match('/^\d{1,9}$/D', $text) === 1 ? (int) $text : 0;
    }
}
