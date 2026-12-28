<?php

/**
 * The Broken links page: what it shows, what it does, and who may open it.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use KraftySprouts\Linkmend\Links\FoundLink;
use KraftySprouts\Linkmend\Store;
use Teme\Contracts\Content\ItemRef;
use Teme\Testing\Person;
use Teme\Testing\TemeTestCase;

uses(TemeTestCase::class);

const PAGE = '/admin/plugin/linkmend/page/links';

beforeEach(function (): void {
    $this->linkmend = $this->plugin(dirname(__DIR__, 2))->enable();
    $this->editor = $this->person('editor');
    $this->as = fn (Person $who) => $this->flushSession()->actingAs(User::query()->findOrFail($who->id));
    $this->page = fn (string $query = ''): array => ($this->as)($this->editor)->getJson(PAGE.'/data'.$query)->assertOk()->json('data');
    $this->act = fn (string $action, array $input = []): array => ($this->as)($this->editor)->postJson(PAGE."/actions/{$action}", ['input' => $input])->assertOk()->json();
});

/** An article in Linkmend's tables alone, linking to these posts. */
function kept(string $title, string ...$posts): void
{
    $id = strtolower(str_pad(substr(md5($title), 0, 26), 26, '0'));
    Store::saveArticle(new ItemRef($id, 'post', $title, 'published', 'https://example.test/'.$id.'/', 'en'), $id, array_map(fn (string $post): FoundLink => new FoundLink($post, 'the guide', 'See ', ' first.', 'text'), array_values($posts)));
}

function id(string $letter): string
{
    return str_repeat($letter, 26);
}

function rowOf(string $post): int
{
    return (int) DB::table('linkmend_addresses')->where('target', $post)->value('id');
}

it('lists missing posts, the most linked first', function (): void {
    [$gone, $draft, $fine] = [$this->publish('Gone'), $this->publish('Draft again'), $this->publish('Fine')];
    [$one, $two] = [$this->draft('First article'), $this->draft('Second article')];
    publishWith($one, linksTo($gone, $draft, $fine));
    publishWith($two, linksTo($gone));
    $this->trash($gone);
    $this->unpublish($draft);

    $page = ($this->page)();

    expect(array_map(fn (array $row): array => [$row['title'], $row['state'], $row['articles'], $row['in'], $row['words']], $page['rows']))->toBe([
        ['Gone', 'deleted', 2, ['First article', 'Second article'], 'Gone'],
        ['Draft again', 'unpublished', 1, ['First article'], 'Draft again'],
    ])
        ->and($page['counts'])->toBe(['broken' => 2, 'all' => 3, 'ignored' => 0])
        ->and($page['summary'])->toBe(['links' => 4, 'opens' => 1, 'broken' => 3])
        ->and(array_column(($this->page)('?order=least')['rows'], 'title'))->toBe(['Draft again', 'Gone'])
        ->and(($this->page)('?tab=all')['rows'])->toHaveCount(3);
});

it('counts an article once when it links to a post twice', function (): void {
    kept('Article', id('a'), id('a'));
    Store::setState(id('a'), 'deleted');

    $page = ($this->page)();

    expect($page['rows'][0]['articles'])->toBe(1)->and($page['rows'][0]['in'])->toBe(['Article'])->and($page['summary']['broken'])->toBe(2);
});

it('searches posts, linked words and article titles, and takes % and _ as they are', function (): void {
    kept('Fifty_percent off', id('a'));
    kept('Fifty percent off', id('b'));
    kept('Prices up 5% now', id('c'));
    array_map(fn (string $l) => Store::setState(id($l), 'deleted'), ['a', 'b', 'c']);
    $found = fn (string $q): int => ($this->page)('?q='.urlencode($q))['total'];

    expect($found('fifty'))->toBe(2)->and($found('y_p'))->toBe(1)->and($found('5%'))->toBe(1)->and($found('THE GUIDE'))->toBe(3)->and($found('nothing like it'))->toBe(0);
});

it('shows fifty a page, and the last page for one past it', function (): void {
    foreach (range(1, 51) as $number) {
        $post = str_pad((string) $number, 26, 'x');
        kept("Article {$number}", $post);
        Store::setState($post, 'deleted');
    }

    expect(($this->page)()['rows'])->toHaveCount(50)
        ->and(($this->page)()['pages'])->toBe(2)
        ->and(($this->page)('?page=9')['page'])->toBe(2)
        ->and(($this->page)('?page=9')['rows'])->toHaveCount(1);
});

it('gives no title for a post it never saw in public', function (): void {
    $draft = $this->draft('Secret plans');
    publishWith($this->draft('Article'), ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'soon', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'teme:content/'.strtolower($draft->id)]]]]]]]]);

    $page = ($this->page)('?fix='.rowOf(strtolower($draft->id)));

    expect($page['rows'][0]['title'])->toBeNull()->and($page['rows'][0]['words'])->toBe('soon')
        ->and(json_encode($page))->not->toContain('Secret plans');
});

it('opens one post, with its articles and the sentence around each link', function (): void {
    $post = $this->publish('Boat hire');
    $article = $this->draft('Article');
    publishWith($article, linksTo($post));
    $this->unpublish($post);

    $fix = ($this->page)('?fix='.rowOf(strtolower($post->id)))['fix'];

    expect($fix['title'])->toBe('Boat hire')->and($fix['state'])->toBe('unpublished')
        ->and($fix['editAddress'])->toContain('/admin/')
        ->and($fix['articles'])->toBe(1)
        ->and($fix['shown'][0])->toMatchArray(['title' => 'Article', 'before' => 'See ', 'words' => 'Boat hire', 'after' => ' first.', 'place' => 'text'])
        ->and(strtolower($fix['shown'][0]['editAddress']))->toContain(strtolower($article->id));

    $this->trash($post);
    expect(($this->page)('?fix='.rowOf(strtolower($post->id)))['fix']['editAddress'])->toBeNull()
        ->and(($this->page)('?fix=999999')['fix'])->toBeNull();
});

it('shows a hundred links at most for one post, and how many articles there are', function (): void {
    foreach (range(1, 101) as $number) {
        kept("Article {$number}", id('a'));
    }

    $fix = ($this->page)('?fix='.rowOf(id('a')))['fix'];

    expect($fix['shown'])->toHaveCount(100)->and($fix['articles'])->toBe(101);
});

it('ignores a post, keeps ignoring it after a check, and lists it again', function (): void {
    $draft = $this->draft('Not yet');
    publishWith($this->draft('Article'), linksTo($draft));
    $id = rowOf(strtolower($draft->id));

    expect(($this->act)('ignore', ['ids' => [$id]])['accepted'])->toBeTrue();
    $this->linkmend->runJob('check-site');
    $page = ($this->page)('?tab=ignored');

    expect($page['counts'])->toBe(['broken' => 0, 'all' => 1, 'ignored' => 1])->and($page['rows'])->toHaveCount(1)
        ->and($page['summary'])->toBe(['links' => 0, 'opens' => 0, 'broken' => 0]);

    ($this->act)('restore', ['ids' => [$id]]);
    expect(($this->page)()['counts']['broken'])->toBe(1);
});

it('refuses to ignore nothing, or nonsense', function (mixed $ids): void {
    expect(($this->act)('ignore', ['ids' => $ids]))->toMatchArray(['accepted' => false, 'reason' => 'Choose what to ignore first.']);
})->with(['none' => [[]], 'words' => [['a']], 'too many' => [range(1, 101)], 'not a list' => ['1']]);

it('starts a check, and refuses a second while one runs', function (): void {
    $this->publish('Article');
    expect(($this->page)()['check']['state'])->toBe('never')
        ->and(($this->act)('check')['accepted'])->toBeTrue()
        ->and(($this->page)()['check'])->toMatchArray(['state' => 'done', 'read' => 1, 'total' => 1]);

    Store::startCheck(5);
    expect(($this->page)()['check']['state'])->toBe('running')
        ->and(($this->act)('check'))->toMatchArray(['accepted' => false, 'reason' => 'A check is already running.'])
        ->and($this->linkmend->runJob('check-site')->message)->toBe('A check is already running.');

    $this->travel(11)->minutes();
    expect(($this->page)()['check']['state'])->toBe('stopped')->and(($this->act)('check')['accepted'])->toBeTrue();
});

it('is closed to people without the permission', function (): void {
    kept('Article', id('a'));
    $author = $this->person('author');
    ($this->as)($author)->get(PAGE)->assertForbidden();

    foreach (['ignore', 'restore', 'check'] as $action) {
        ($this->as)($author)->postJson(PAGE."/actions/{$action}", ['input' => ['ids' => [rowOf(id('a'))]]])->assertForbidden();
    }

    expect(DB::table('linkmend_checks')->count())->toBe(0)->and(DB::table('linkmend_addresses')->whereNotNull('ignored_at')->count())->toBe(0);
});
