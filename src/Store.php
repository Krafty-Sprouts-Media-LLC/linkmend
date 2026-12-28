<?php

/**
 * Reads and writes Linkmend's own tables, and nothing else.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Linkmend;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KraftySprouts\Linkmend\Links\FoundLink;
use Teme\Contracts\Content\ItemRef;

/** The only class that touches the linkmend_ tables. A post's ID is kept in lower case, as links hold it. */
final class Store
{
    /** The states a link's post can be in that readers can follow, or that aren't known yet. */
    public const array FINE = ['opens', 'unchecked'];

    /**
     * Records an article visitors can open, with the links it holds now.
     *
     * @param  list<FoundLink>  $links
     */
    public static function saveArticle(ItemRef $item, ?string $revisionId, array $links): void
    {
        $id = strtolower($item->id);

        DB::transaction(function () use ($item, $revisionId, $links, $id): void {
            DB::table('linkmend_items')->upsert([[
                'item_id' => $id,
                'title' => $item->title,
                'url' => $item->url,
                'language' => $item->language,
                'revision_id' => $revisionId,
                'public' => true,
                'unread' => $revisionId === null,
                'seen_at' => now(),
            ]], 'item_id');

            $had = DB::table('linkmend_links')->where('item_id', $id)->delete();
            $targets = array_values(array_unique(array_map(fn (FoundLink $link): string => $link->target, $links)));

            foreach (array_chunk($targets, 500) as $some) {
                DB::table('linkmend_addresses')->insertOrIgnore(array_map(fn (string $target): array => ['kind' => 'post', 'target' => $target], $some));
            }

            $addresses = DB::table('linkmend_addresses')->where('kind', 'post')->whereIn('target', $targets)->pluck('id', 'target');

            foreach (array_chunk($links, 500, true) as $some) {
                DB::table('linkmend_links')->insert(array_map(fn (FoundLink $link, int $position): array => [
                    'item_id' => $id,
                    'address_id' => $addresses[$link->target],
                    'position' => $position,
                    'place' => $link->place,
                    'words' => $link->words,
                    'before' => $link->before,
                    'after' => $link->after,
                ], $some, array_keys($some)));
            }

            if ($had > 0) {
                self::prune();
            }
        });

        self::setState($id, 'opens');
    }

    /** The revision an article was last read at; null when it wasn't read, or isn't public any more. */
    public static function revisionOf(string $itemId): ?string
    {
        $revision = DB::table('linkmend_items')->where('item_id', strtolower($itemId))->where('public', true)->value('revision_id');

        return $revision === null ? null : (string) $revision;
    }

    /** Notes that an article already read at this revision is still there. */
    public static function seen(ItemRef $item): void
    {
        DB::table('linkmend_items')->where('item_id', strtolower($item->id))->update(['title' => $item->title, 'url' => $item->url, 'seen_at' => now()]);
        self::setState($item->id, 'opens');
    }

    /** Forgets the links of an article visitors can't open. Its title stays while something links to it. */
    public static function withdraw(string $itemId): void
    {
        DB::transaction(function () use ($itemId): void {
            DB::table('linkmend_links')->where('item_id', strtolower($itemId))->delete();
            DB::table('linkmend_items')->where('item_id', strtolower($itemId))->update(['public' => false, 'revision_id' => null]);
            self::prune();
        });
    }

    /** Whether Linkmend has read this post as one any visitor can open. */
    public static function isPublic(string $itemId): bool
    {
        return DB::table('linkmend_items')->where('item_id', strtolower($itemId))->where('public', true)->exists();
    }

    /** Records what became of a post, when something links to it. */
    public static function setState(string $itemId, string $state): void
    {
        DB::table('linkmend_addresses')->where('kind', 'post')->where('target', strtolower($itemId))->update([
            'state' => $state,
            'checked_at' => now(),
            'first_broken_at' => in_array($state, self::FINE, true) ? null : DB::raw('coalesce(first_broken_at, now())'),
        ]);
    }

    /**
     * Leaves posts out of the broken list, or lists them again.
     *
     * @param  list<int>  $ids  the IDs of their rows
     */
    public static function ignore(array $ids, bool $ignored): void
    {
        DB::transaction(function () use ($ids, $ignored): void {
            DB::table('linkmend_addresses')->whereIn('id', $ids)->update(['ignored_at' => $ignored ? now() : null]);
            self::prune();
        });
    }

    /** Marks a post whose state can't be told any more as one to check again. */
    public static function forgetState(string $itemId): void
    {
        DB::table('linkmend_addresses')->where('kind', 'post')->where('target', strtolower($itemId))->where('state', 'opens')->update(['state' => 'unchecked']);
    }

    /**
     * The next posts articles link to, by the ID of their row.
     *
     * @return array<int, string>
     */
    public static function postsAfter(int $id, int $limit): array
    {
        return DB::table('linkmend_addresses')->where('kind', 'post')->where('id', '>', $id)->orderBy('id')->limit($limit)->pluck('target', 'id')->all();
    }

    /**
     * The posts one article links to.
     *
     * @return list<string>
     */
    public static function linkedFrom(string $itemId): array
    {
        return DB::table('linkmend_addresses')
            ->whereIn('id', DB::table('linkmend_links')->where('item_id', strtolower($itemId))->select('address_id'))
            ->orderBy('id')->pluck('target')->all();
    }

    /** Starts a check of the whole site, and answers its ID. The last ten are kept. */
    public static function startCheck(int $total): string
    {
        $id = strtolower((string) Str::ulid());
        DB::table('linkmend_checks')->insert(['id' => $id, 'total' => $total, 'started_at' => now(), 'moved_at' => now()]);
        DB::table('linkmend_checks')->whereNotIn('id', DB::table('linkmend_checks')->orderByDesc('started_at')->limit(10)->select('id'))->delete();

        return $id;
    }

    /** Notes that a check is still going, and has read this many more articles. */
    public static function moveCheck(string $check, int $read): void
    {
        DB::table('linkmend_checks')->where('id', $check)->update(['read' => DB::raw('"read" + '.$read), 'moved_at' => now()]);
    }

    public static function readIn(string $check): int
    {
        return (int) DB::table('linkmend_checks')->where('id', $check)->value('read');
    }

    public static function finishCheck(string $check): void
    {
        DB::table('linkmend_checks')->where('id', $check)->update(['moved_at' => now(), 'finished_at' => now()]);
    }

    /** Forgets the links of every article not seen since this check started. */
    public static function withdrawUnseen(string $check): void
    {
        DB::transaction(function () use ($check): void {
            $gone = DB::table('linkmend_items')->where('public', true)
                ->where('seen_at', '<', DB::table('linkmend_checks')->where('id', $check)->select('started_at'))->pluck('item_id');

            foreach ($gone->chunk(500) as $some) {
                DB::table('linkmend_links')->whereIn('item_id', $some)->delete();
                DB::table('linkmend_items')->whereIn('item_id', $some)->update(['public' => false, 'revision_id' => null]);
            }

            self::prune();
        });
    }

    /**
     * The titles of public articles too large to read.
     *
     * @return list<string>
     */
    public static function unread(): array
    {
        return DB::table('linkmend_items')->where('public', true)->where('unread', true)->orderBy('title')->pluck('title')->all();
    }

    /** Drops what no link needs: posts nothing links to, unless someone ignored them, and articles gone that nothing links to. */
    private static function prune(): void
    {
        DB::table('linkmend_addresses')->whereNull('ignored_at')
            ->whereNotExists(fn ($links) => $links->from('linkmend_links')->whereColumn('address_id', 'linkmend_addresses.id'))
            ->delete();

        DB::table('linkmend_items')->where('public', false)
            ->whereNotExists(fn ($addresses) => $addresses->from('linkmend_addresses')->whereColumn('target', 'linkmend_items.item_id'))
            ->delete();
    }
}
