<?php

/**
 * Keeping up with the site: the scheduled check, and what Linkmend hears.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use App\Domain\Plugins\Doors\PluginContentReader;
use Illuminate\Support\Facades\DB;
use KraftySprouts\Linkmend\Jobs\CheckSite;
use KraftySprouts\Linkmend\Reading\ArticleReader;
use KraftySprouts\Linkmend\Store;
use Teme\Testing\TemeTestCase;

uses(TemeTestCase::class);

beforeEach(function (): void {
    $this->linkmend = $this->plugin(dirname(__DIR__, 2));
});

it('finds a link to a deleted post from the schedule alone', function (): void {
    [$gone, $article] = [$this->publish('Gone'), $this->draft('Article')];
    publishWith($article, linksTo($gone));
    $this->trash($gone);
    $this->linkmend->enable();

    expect($this->linkmend->runSchedules())->toBe(1)
        ->and(stateOf($gone))->toBe('deleted')
        ->and((array) DB::table('linkmend_checks')->first(['read', 'total']))->toBe(['read' => 1, 'total' => 1])
        ->and(DB::table('linkmend_checks')->value('finished_at'))->not->toBeNull();
});

it('reads more articles than one run holds', function (): void {
    foreach (range(1, 101) as $number) {
        $this->publish("Article {$number}");
    }

    $this->linkmend->enable()->runJob('check-site');

    expect(DB::table('linkmend_items')->count())->toBe(101)
        ->and((array) DB::table('linkmend_checks')->first(['read', 'total']))->toBe(['read' => 101, 'total' => 101])
        ->and(DB::table('linkmend_checks')->count())->toBe(1);
});

it('hears an article being published', function (): void {
    $this->linkmend->enable();
    [$draft, $article] = [$this->draft('Not yet'), $this->draft('Article')];
    publishWith($article, linksTo($draft));

    expect(DB::table('linkmend_items')->pluck('title')->all())->toBe(['Article'])
        ->and(DB::table('linkmend_links')->pluck('words')->all())->toBe(['Not yet'])
        ->and(stateOf($draft))->toBe('unpublished');
});

it('hears a linked post go, and come back', function (): void {
    $this->linkmend->enable();
    [$post, $article] = [$this->publish('Post'), $this->draft('Article')];
    publishWith($article, linksTo($post));
    expect(stateOf($post))->toBe('opens');

    $this->unpublish($post);
    expect(stateOf($post))->toBe('unpublished');

    $this->publish($post);
    expect(stateOf($post))->toBe('opens');

    showTo($post, 'private');
    expect(stateOf($post))->toBe('private');

    showTo($post, 'protected');
    expect(stateOf($post))->toBe('opens');

    showTo($post, 'public');
    expect(stateOf($post))->toBe('opens');

    $this->trash($post);
    expect(stateOf($post))->toBe('deleted');

    $this->restore($post);
    expect(stateOf($post))->toBe('unpublished')
        ->and(DB::table('linkmend_items')->where('title', 'Post')->value('public'))->toBeFalse();

    $this->trash($post);
    $this->deleteForGood($post);
    expect(stateOf($post))->toBe('deleted');
});

it('keeps an article published while a check was running', function (): void {
    $this->linkmend->enable();
    $check = Store::startCheck(1);
    $this->travel(1)->minutes();
    $article = $this->publish('Published during the check');
    (new ArticleReader(app(PluginContentReader::class), app(PluginContentReader::class)))->read($article->id);

    Store::withdrawUnseen($check);

    expect(Store::isPublic($article->id))->toBeTrue();
});

it('withdraws an article that went away while Linkmend was off', function (): void {
    [$post, $article] = [$this->publish('Post'), $this->draft('Article')];
    publishWith($article, linksTo($post));
    $this->linkmend->enable()->runJob('check-site');
    $this->linkmend->disable();
    $this->unpublish($article);
    $this->linkmend->enable();
    $this->travel(1)->minutes();
    $this->linkmend->runJob('check-site');

    expect(DB::table('linkmend_links')->count())->toBe(0)
        ->and(DB::table('linkmend_items')->pluck('title')->all())->toBe(['Post']);
});

it('checks every day, or every week when asked', function (): void {
    $this->linkmend->enable();
    expect($this->linkmend->runSchedules())->toBe(1)
        ->and($this->linkmend->runSchedules(now()->addDay()))->toBe(1);

    $this->linkmend->changeSettings(['check_every' => 'week']);
    expect($this->linkmend->runSchedules(now()->addDays(3)))->toBe(0)
        ->and($this->linkmend->runSchedules(now()->addDays(9)))->toBe(1);
});

it('says how many it read, and names articles too large to read', function (): void {
    $this->publish('Short');

    expect($this->linkmend->enable()->runJob('check-site')->message)->toBe('Read 1 article.')
        ->and(CheckSite::closing(5012, []))->toBe('Read 5,012 articles.')
        ->and(CheckSite::closing(2, ['A very long read']))->toBe('Read 2 articles. 1 is too large to read: “A very long read”.')
        ->and(CheckSite::closing(9, ['A', 'B', 'C', 'D']))->toBe('Read 9 articles. 4 are too large to read: “A”, “B”, “C” and 1 more.');
});

it('keeps the last ten checks', function (): void {
    $this->linkmend->enable();

    foreach (range(1, 12) as $ignored) {
        $this->travel(1)->minutes();
        $this->linkmend->runJob('check-site');
    }

    expect(DB::table('linkmend_checks')->count())->toBe(10);
});
