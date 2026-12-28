<?php

/**
 * Reading articles into Linkmend's tables, and saying what became of a post they link to.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use App\Domain\Plugins\Doors\PluginContentReader;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use KraftySprouts\Linkmend\Reading\ArticleReader;
use KraftySprouts\Linkmend\Reading\PostCheck;
use KraftySprouts\Linkmend\Store;
use Teme\Contracts\Content\ItemBody;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ReadRefused;
use Teme\Testing\TemeTestCase;

uses(TemeTestCase::class);

beforeEach(function (): void {
    $this->plugin(dirname(__DIR__, 2))->enable();
    $this->admin = $this->person('administrator');
    $this->actingAs(User::query()->findOrFail($this->admin->id));
    $doors = app(PluginContentReader::class);
    $this->reader = new ArticleReader($doors, $doors);
    $this->posts = new PostCheck($doors);
});

it('keeps an article’s links, and replaces them when it changes', function (): void {
    [$one, $two, $article] = [$this->draft('One'), $this->draft('Two'), $this->draft('Article')];
    publishWith($article, linksTo($one, $two));

    expect($this->reader->read($article->id))->toBeTrue()
        ->and(DB::table('linkmend_links')->orderBy('position')->get(['words', 'before', 'after', 'place'])->map(fn (object $l): array => (array) $l)->all())->toBe([
            ['words' => 'One', 'before' => 'See ', 'after' => ' first.', 'place' => 'text'],
            ['words' => 'Two', 'before' => 'See ', 'after' => ' first.', 'place' => 'text'],
        ])
        ->and(DB::table('linkmend_items')->pluck('title')->all())->toBe(['Article']);

    publishWith($article, linksTo($two));
    $this->reader->read($article->id);

    expect(DB::table('linkmend_links')->pluck('words')->all())->toBe(['Two'])
        ->and(stateOf($one))->toBeNull();
});

it('writes the same links once when read twice', function (): void {
    $article = $this->draft('Article');
    publishWith($article, linksTo($this->draft('One')));

    $this->reader->read($article->id);
    $this->reader->read($article->id);

    expect(DB::table('linkmend_links')->count())->toBe(1)->and(DB::table('linkmend_items')->count())->toBe(1);
});

it('keeps an article too large to read as public', function (): void {
    $article = $this->publish('A very long read');
    $tooLarge = new class implements ItemBodyReader
    {
        public function body(string $itemId): ItemBody
        {
            throw new ReadRefused('That item is too large to read in one piece.');
        }
    };

    expect((new ArticleReader($tooLarge, app(PluginContentReader::class)))->read($article->id))->toBeTrue()
        ->and((array) DB::table('linkmend_items')->first(['title', 'public', 'unread']))->toBe(['title' => 'A very long read', 'public' => true, 'unread' => true]);
});

it('doesn’t keep an article that went while it was being read', function (): void {
    $article = $this->publish('Going');
    $doors = app(PluginContentReader::class);
    $slow = new class($doors, fn () => $this->unpublish($article)) implements ItemBodyReader
    {
        public function __construct(private ItemBodyReader $bodies, private Closure $meanwhile) {}

        public function body(string $itemId): ItemBody
        {
            $body = $this->bodies->body($itemId);
            ($this->meanwhile)();

            return $body;
        }
    };

    expect((new ArticleReader($slow, $doors))->read($article->id))->toBeFalse()->and(Store::isPublic($article->id))->toBeFalse();
});

it('forgets the links of an article visitors can’t open, and keeps its title while something links to it', function (): void {
    [$old, $article] = [$this->draft('Old guide'), $this->draft('Article')];
    publishWith($old, linksTo($this->draft('One')));
    publishWith($article, linksTo($old));
    $this->reader->read($old->id);
    $this->reader->read($article->id);
    $this->unpublish($old);

    expect($this->reader->read($old->id))->toBeFalse()
        ->and(DB::table('linkmend_links')->pluck('words')->all())->toBe(['Old guide'])
        ->and((array) DB::table('linkmend_items')->where('title', 'Old guide')->first(['public']))->toBe(['public' => false]);

    publishWith($article, linksTo());
    $this->reader->read($article->id);

    expect(DB::table('linkmend_items')->pluck('title')->all())->toBe(['Article']);
});

it('says what became of a linked post', function (string $what, string $state): void {
    $post = $what === 'never existed' ? null : $this->draft('A post');

    if (! in_array($what, ['never existed', 'a draft', 'scheduled'], true)) {
        $this->publish($post);
    }

    match ($what) {
        'scheduled' => $this->schedule($post, now()->addDay()),
        'private' => showTo($post, 'private'),
        'behind a password' => showTo($post, 'protected'),
        'in the trash' => $this->trash($post),
        'deleted for good' => [$this->trash($post), $this->deleteForGood($post)],
        default => null,
    };

    expect($this->posts->state($post->id ?? '01jd0000000000000000000abc', (string) $this->admin->id, true))->toBe($state);
})->with([
    ['published', 'opens'], ['a draft', 'unpublished'], ['scheduled', 'unpublished'], ['private', 'private'],
    ['behind a password', 'opens'], ['in the trash', 'deleted'], ['deleted for good', 'deleted'], ['never existed', 'deleted'],
]);

it('doesn’t call a post deleted because the person may not see it', function (): void {
    $post = $this->draft('Someone else’s draft', by: $this->person('editor'));
    $author = $this->person('author');
    $this->actingAs(User::query()->findOrFail($author->id));

    expect($this->posts->state($post->id, (string) $author->id, false))->toBeNull();
});

it('remembers when a post was first found missing', function (): void {
    [$one, $article] = [$this->draft('One'), $this->draft('Article')];
    publishWith($article, linksTo($one));
    $this->reader->read($article->id);
    $since = fn (): ?string => DB::table('linkmend_addresses')->value('first_broken_at');

    Store::setState($one->id, 'unpublished');
    $first = $since();
    $this->travel(2)->days();
    Store::setState($one->id, 'deleted');

    expect($first)->not->toBeNull()->and($since())->toBe($first);

    Store::setState($one->id, 'opens');
    expect($since())->toBeNull();
});
