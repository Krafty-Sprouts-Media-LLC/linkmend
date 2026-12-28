<?php

/**
 * Reads Linkmend's own tables for its page, and writes nothing.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Linkmend;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** What the Broken links page shows. Store writes the same tables. */
final class Report
{
    /** Rows on a page of the list. */
    public const int EACH = 50;

    /** The most links the Fix panel shows for one post. */
    public const int MOST_SHOWN = 100;

    /** Minutes without a step after which a check has stopped. */
    private const int STILL = 10;

    /** @return array{broken: int, all: int, ignored: int} */
    public static function counts(): array
    {
        return ['broken' => self::in('broken')->count(), 'all' => self::in('all')->count(), 'ignored' => self::in('ignored')->count()];
    }

    /**
     * How many links lead somewhere, and how many don't, leaving out ignored posts.
     *
     * @return array{links: int, opens: int, broken: int}
     */
    public static function summary(): array
    {
        $links = fn (): Builder => DB::table('linkmend_links as l')->join('linkmend_addresses as a', 'a.id', '=', 'l.address_id')->whereNull('a.ignored_at');

        return ['links' => $links()->count(), 'opens' => $links()->where('a.state', 'opens')->count(), 'broken' => $links()->whereNotIn('a.state', Store::FINE)->count()];
    }

    /**
     * One page of posts that articles link to. A page past the last answers the last.
     *
     * @return array{page: int, pages: int, total: int, rows: list<array{id: int, title: ?string, state: string, words: string, articles: int, in: list<string>}>}
     */
    public static function rows(string $tab, string $search, string $order, int $page): array
    {
        $matching = self::in($tab);

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $matching->where(fn (Builder $any) => $any->where('p.title', 'ilike', $like)->orWhereExists(fn (Builder $links) => $links->from('linkmend_links as l')
                ->join('linkmend_items as s', 's.item_id', '=', 'l.item_id')->whereColumn('l.address_id', 'a.id')
                ->where(fn (Builder $either) => $either->where('l.words', 'ilike', $like)->orWhere('s.title', 'ilike', $like))));
        }

        $total = (clone $matching)->count();
        $pages = max(1, (int) ceil($total / self::EACH));
        $page = max(1, min($page, $pages));
        $rows = $matching->select(['a.id', 'a.state', 'p.title'])
            ->selectSub(DB::table('linkmend_links as l')->whereColumn('l.address_id', 'a.id')->selectRaw('count(distinct l.item_id)'), 'articles')
            ->orderBy('articles', $order === 'least' ? 'asc' : 'desc')->orderBy('a.id')->forPage($page, self::EACH)->get();
        [$titles, $words] = self::around($rows->pluck('id')->all());

        return ['page' => $page, 'pages' => $pages, 'total' => $total, 'rows' => $rows->map(fn (object $row): array => [
            'id' => $row->id,
            'title' => $row->title,
            'state' => $row->state,
            'words' => $words[$row->id] ?? '',
            'articles' => $row->articles,
            'in' => $titles[$row->id] ?? [],
        ])->all()];
    }

    /**
     * One post with the links to it, or null when nothing links to it.
     *
     * @return array{id: int, target: string, title: ?string, state: string, words: string, ignored: bool, articles: int, shown: list<array{item: string, title: string, before: string, words: string, after: string, place: string}>}|null
     */
    public static function one(int $id): ?array
    {
        $row = self::in('all')->where('a.id', $id)->first(['a.id', 'a.target', 'a.state', 'a.ignored_at', 'p.title']);

        if ($row === null) {
            return null;
        }

        $links = DB::table('linkmend_links as l')->join('linkmend_items as s', 's.item_id', '=', 'l.item_id')->where('l.address_id', $id);

        return [
            'id' => $row->id,
            'target' => $row->target,
            'title' => $row->title,
            'state' => $row->state,
            'words' => self::around([$id])[1][$id] ?? '',
            'ignored' => $row->ignored_at !== null,
            'articles' => (clone $links)->distinct()->count('l.item_id'),
            'shown' => $links->orderBy('s.title')->orderBy('l.item_id')->orderBy('l.position')->limit(self::MOST_SHOWN)
                ->get(['l.item_id as item', 's.title', 'l.before', 'l.words', 'l.after', 'l.place'])->map(fn (object $link): array => (array) $link)->all(),
        ];
    }

    /**
     * The last check of the whole site: never, running, stopped (it hasn't moved for ten minutes) or done.
     *
     * @return array{state: string, read: int, total: int, finishedAt: ?string}
     */
    public static function check(): array
    {
        $last = DB::table('linkmend_checks')->orderByDesc('started_at')->orderByDesc('id')->first();

        if ($last === null) {
            return ['state' => 'never', 'read' => 0, 'total' => 0, 'finishedAt' => null];
        }

        $still = now()->subMinutes(self::STILL)->greaterThan($last->moved_at);
        $finished = DB::table('linkmend_checks')->max('finished_at');

        return [
            'state' => $last->finished_at !== null ? 'done' : ($still ? 'stopped' : 'running'),
            'read' => $last->read,
            'total' => $last->total,
            'finishedAt' => $finished === null ? null : now()->parse($finished)->toIso8601String(),
        ];
    }

    /** The posts of one tab, `a`, with their last public title from `p`. */
    private static function in(string $tab): Builder
    {
        $posts = DB::table('linkmend_addresses as a')->leftJoin('linkmend_items as p', 'p.item_id', '=', 'a.target');

        return match ($tab) {
            'ignored' => $posts->whereNotNull('a.ignored_at'),
            'all' => $posts->whereExists(fn (Builder $links) => $links->from('linkmend_links as l')->whereColumn('l.address_id', 'a.id')),
            default => $posts->whereNull('a.ignored_at')->whereNotIn('a.state', Store::FINE),
        };
    }

    /**
     * For each post, the titles of the first two articles that link to it, and the first words it is linked on.
     *
     * @param  list<int>  $ids
     *
     * @return array{0: array<int, list<string>>, 1: array<int, string>}
     */
    private static function around(array $ids): array
    {
        $articles = DB::table('linkmend_links as l')->join('linkmend_items as s', 's.item_id', '=', 'l.item_id')->whereIn('l.address_id', $ids)
            ->groupBy('l.address_id', 'l.item_id', 's.title')
            ->selectRaw('l.address_id, s.title, row_number() over (partition by l.address_id order by s.title, l.item_id) as place');
        $titles = DB::query()->fromSub($articles, 'x')->where('place', '<=', 2)->orderBy('place')->get()
            ->groupBy('address_id')->map(fn ($some): array => $some->pluck('title')->all())->all();
        $words = DB::table('linkmend_links')->whereIn('address_id', $ids)->where('words', '<>', '')
            ->selectRaw('distinct on (address_id) address_id, words')->orderBy('address_id')->orderBy('id')->pluck('words', 'address_id')->all();

        return [$titles, $words];
    }
}
