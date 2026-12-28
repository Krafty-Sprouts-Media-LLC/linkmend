<?php

/**
 * Reads one published article into Linkmend's tables.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Linkmend\Reading;

use KraftySprouts\Linkmend\Links\LinkFinder;
use KraftySprouts\Linkmend\Store;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ItemCardReader;
use Teme\Contracts\Content\ReadRefused;

/** Keeps what one article links to, as visitors read it now. It needs no person and never reads a draft. */
final readonly class ArticleReader
{
    public function __construct(private ItemBodyReader $bodies, private ItemCardReader $cards) {}

    /** Reads the article, and answers whether visitors can open it. */
    public function read(string $itemId): bool
    {
        try {
            $body = $this->bodies->body($itemId);
        } catch (ReadRefused) {
            return $this->unread($itemId);
        }

        if (Store::revisionOf($itemId) === $body->revisionId) {
            Store::seen($body->item);
        } else {
            Store::saveArticle($body->item, $body->revisionId, LinkFinder::in($body->document));
        }

        return $this->still($itemId);
    }

    /** Whether visitors can still open it: it may have gone while it was being read, before this saved it as public. */
    private function still(string $itemId): bool
    {
        try {
            $this->cards->card($itemId);
        } catch (ReadRefused) {
            Store::withdraw($itemId);

            return false;
        }

        return true;
    }

    /** Teme refuses the body of an article that isn't public and of one too large alike; only the second still has a card. */
    private function unread(string $itemId): bool
    {
        try {
            Store::saveArticle($this->cards->card($itemId)->item, null, []);
        } catch (ReadRefused) {
            Store::withdraw($itemId);

            return false;
        }

        return true;
    }
}
