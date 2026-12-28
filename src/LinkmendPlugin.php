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

use KraftySprouts\Linkmend\Admin\LinksPage;
use KraftySprouts\Linkmend\Jobs\CheckPosts;
use KraftySprouts\Linkmend\Jobs\CheckSite;
use KraftySprouts\Linkmend\Jobs\ReadItem;
use KraftySprouts\Linkmend\Reading\ArticleReader;
use KraftySprouts\Linkmend\Reading\PostCheck;
use Teme\Contracts\Admin\HasPluginPages;
use Teme\Contracts\Admin\PageRequest;
use Teme\Contracts\Content\ContentDeleted;
use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentRestored;
use Teme\Contracts\Content\ContentTrashed;
use Teme\Contracts\Content\ContentUnpublished;
use Teme\Contracts\Content\ContentVisibilityChanged;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ItemCardReader;
use Teme\Contracts\Content\PublishedCounter;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\PluginHasJobs;
use Teme\Contracts\Jobs\QueueOptions;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Site\SiteInfo;

/** Joins Linkmend's parts to Teme. It holds no rules of its own. */
final readonly class LinkmendPlugin implements HasPluginPages, Plugin, PluginHasJobs
{
    public function __construct(
        private ContentReader $content,
        private ItemBodyReader $bodies,
        private ItemCardReader $cards,
        private PublishedCounter $counter,
        private Jobs $jobs,
        private SiteInfo $site,
    ) {}

    public function register(Hooks $hooks): void
    {
        $hooks->on(ContentPublished::class, fn (ContentPublished $e) => $this->read($e->item->id, 60));
        $hooks->on(ContentUnpublished::class, fn (ContentUnpublished $e) => $this->gone($e->item->id, 'unpublished'));
        $hooks->on(ContentTrashed::class, fn (ContentTrashed $e) => $this->gone($e->item->id, 'deleted'));
        // Teme's trash keeps the status, so a published post is on the site again as soon as it is restored.
        $hooks->on(ContentRestored::class, fn (ContentRestored $e) => $e->item->status === 'published'
            ? $this->read($e->item->id)
            : $this->gone($e->item->id, 'unpublished'));
        $hooks->on(ContentDeleted::class, fn (ContentDeleted $e) => $this->gone($e->id, 'deleted'));
        $hooks->on(ContentVisibilityChanged::class, function (ContentVisibilityChanged $e): void {
            match (true) {
                $e->item->status !== 'published' => null,
                $e->to === 'public' => $this->read($e->item->id),
                // Readers can open one behind a password, though Linkmend can't read it.
                default => $this->gone($e->item->id, $e->to === 'private' ? 'private' : 'opens'),
            };
        });
    }

    public function jobs(): array
    {
        $articles = new ArticleReader($this->bodies, $this->cards);
        $posts = new PostCheck($this->content);

        return [
            CheckSite::KEY => new CheckSite($this->content, $this->counter, $articles, $this->jobs),
            CheckPosts::KEY => new CheckPosts($posts, $this->jobs),
            ReadItem::KEY => new ReadItem($articles, $posts),
        ];
    }

    public function pageProps(string $page, PageRequest $request): array
    {
        return $this->page()->props($request);
    }

    public function pageAct(string $page, string $action, array $input, PageRequest $request): ActionAnswer
    {
        return $this->page()->act($action, $input);
    }

    private function page(): LinksPage
    {
        return new LinksPage($this->site, $this->counter, $this->jobs);
    }

    /** Reads an article soon; a burst of publishing reads it once. */
    private function read(string $itemId, int $delay = 0): void
    {
        $this->jobs->queue(ReadItem::KEY, ['item' => $itemId], null, new QueueOptions($delay, 'read:'.strtolower($itemId)));
    }

    /** Visitors can't open this any more, or not without a password: its own links go, and links to it say why. */
    private function gone(string $itemId, string $state): void
    {
        Store::withdraw($itemId);
        Store::setState($itemId, $state);
    }
}
