<?php

/**
 * Finding the links to posts inside one article's document.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use KraftySprouts\Linkmend\Links\FoundLink;
use KraftySprouts\Linkmend\Links\LinkFinder;

const POST = '01jd0000000000000000000abc';

/** A text node, linked when $href is given. */
function words(string $text, ?string $href = null, bool $bold = false): array
{
    $marks = [...($bold ? [['type' => 'bold']] : []), ...($href === null ? [] : [['type' => 'link', 'attrs' => ['href' => $href, 'target' => null, 'rel' => null, 'class' => null, 'title' => null]]])];

    return ['type' => 'text', 'text' => $text, ...($marks === [] ? [] : ['marks' => $marks])];
}

function block(string $type, array ...$content): array
{
    return ['type' => $type, 'content' => $content];
}

/** @return list<FoundLink> */
function found(array ...$blocks): array
{
    return LinkFinder::in(['type' => 'doc', 'content' => $blocks]);
}

it('finds a link on words, with the sentence around it', function (): void {
    expect(found(block('paragraph', words('Check '), words('the ferry timetable', 'teme:content/'.POST), words(' tonight.'))))
        ->toEqual([new FoundLink(POST, 'the ferry timetable', 'Check ', ' tonight.', 'text')]);
});

it('joins one link split by bold', function (): void {
    $href = 'teme:content/'.POST;

    expect(found(block('paragraph', words('the ', $href), words('ferry', $href, true), words(' timetable', $href))))
        ->toEqual([new FoundLink(POST, 'the ferry timetable', '', '', 'text')]);
});

it('keeps two links to one post apart', function (): void {
    $link = words('here', 'teme:content/'.POST);

    expect(found(block('paragraph', $link), block('paragraph', $link)))->toHaveCount(2)
        ->and(found(block('paragraph', $link, words(' and '), $link)))->toHaveCount(2);
});

it('reads the post from a link that names a place or is written in capitals', function (string $href): void {
    expect(found(block('paragraph', words('fares', $href)))[0]->target)->toBe(POST);
})->with(['place' => 'teme:content/'.POST.'#fares', 'capitals' => 'teme:content/'.strtoupper(POST)]);

it('reads headings, lists, tables and quotes', function (): void {
    $line = block('paragraph', words('here', 'teme:content/'.POST));

    expect(found(
        block('heading', words('here', 'teme:content/'.POST)),
        block('bulletList', block('listItem', $line)),
        block('table', block('tableRow', block('tableCell', $line))),
        block('blockquote', $line),
    ))->toHaveCount(4);
});

it('reads a caption', function (): void {
    $caption = ['type' => 'doc', 'content' => [block('paragraph', words('From '), words('our guide', 'teme:content/'.POST))]];

    expect(found(['type' => 'image', 'attrs' => ['mediaId' => 'm', 'caption' => $caption]]))
        ->toEqual([new FoundLink(POST, 'our guide', 'From ', '', 'caption')])
        ->and(found(['type' => 'image', 'attrs' => ['mediaId' => 'm', 'caption' => 'Plain words']]))->toBe([]);
});

it('reads a picture’s link and a button', function (): void {
    expect(found(
        ['type' => 'image', 'attrs' => ['mediaId' => 'm', 'href' => 'teme:content/'.POST]],
        ['type' => 'button', 'attrs' => ['label' => 'Go', 'contentId' => POST, 'url' => null]],
        ['type' => 'button', 'attrs' => ['label' => 'Out', 'contentId' => null, 'url' => 'https://example.com']],
    ))->toEqual([new FoundLink(POST, '', '', '', 'picture'), new FoundLink(POST, 'Go', '', '', 'button')]);
});

it('reads an imported block', function (): void {
    $markup = [['element' => 'p', 'children' => [['text' => 'Come back '], ['element' => 'a', 'attrs' => ['href' => 'teme:content/'.POST], 'children' => [['element' => 'strong', 'children' => [['text' => 'later']]]]], ['text' => ' and on']]]];

    expect(found(['type' => 'imported', 'attrs' => ['markup' => $markup, 'sourceKind' => 'html-block']]))
        ->toEqual([new FoundLink(POST, 'later', 'Come back ', ' and on', 'imported')]);
});

it('leaves out every other kind of link', function (string $href): void {
    expect(found(block('paragraph', words('x', $href))))->toBe([]);
})->with(['/old-post/', 'https://example.com', '#here', 'mailto:a@example.com', 'teme:term/'.POST, 'teme:user/7', 'teme:media/'.POST, 'teme:content/short']);

it('keeps at most eighty characters either side, cut at a word', function (): void {
    $link = found(block('paragraph', words(str_repeat('ferry ', 40)), words('here', 'teme:content/'.POST), words(str_repeat(' boat', 40))))[0];

    expect(mb_strlen($link->before))->toBeLessThanOrEqual(81)->and($link->before)->toStartWith('…ferry ')->toEndWith('ferry ')
        ->and(mb_strlen($link->after))->toBeLessThanOrEqual(81)->and($link->after)->toStartWith(' boat')->toEndWith('boat…');
});

it('survives a broken document', function (): void {
    expect(LinkFinder::in([]))->toBe([])
        ->and(found(['type' => 'paragraph', 'content' => ['x', null, 3, ['type' => 'text'], ['type' => 'text', 'text' => 'x', 'marks' => 'link']]], ['type' => 'image', 'attrs' => null], ['content' => 'x']))->toBe([]);
});
