<?php

/**
 * Says what became of a post that articles link to.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Linkmend\Reading;

use KraftySprouts\Linkmend\Store;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ReadRefused;

/** Works out a linked post's state, and keeps nothing else it reads: no draft's words or title. */
final readonly class PostCheck
{
    public function __construct(private ContentReader $reader) {}

    /** Works out the post's state and records it; one that can't be told waits for the next check. */
    public function record(string $itemId, ?string $personId, bool $trusted): void
    {
        $state = $this->state($itemId, $personId, $trusted);
        $state === null ? Store::forgetState($itemId) : Store::setState($itemId, $state);
    }

    /**
     * What a link to this post does for readers: opens, unpublished, private, no-page or deleted.
     * Null when it can't be told, because Teme refuses a post that is gone and one this person may not edit alike.
     *
     * @param  string|null  $personId  who the work acts for; null when nobody does, as after a scheduled publication
     * @param  bool  $trusted  whether the person may edit everyone's articles, so a refusal means the post is gone
     */
    public function state(string $itemId, ?string $personId, bool $trusted): ?string
    {
        if (Store::isPublic($itemId)) {
            return 'opens';
        }

        if ($personId === null) {
            return null;
        }

        try {
            $post = $this->reader->draft($itemId, $personId);
        } catch (ReadRefused) {
            return $trusted ? 'deleted' : null;
        }

        return match (true) {
            $post->item->status !== 'published' => 'unpublished',
            $post->visibility === 'private' => 'private',
            // Readers can open it with its password.
            $post->visibility === 'protected' => 'opens',
            $post->item->url === null => 'no-page',
            default => 'opens',
        };
    }
}
