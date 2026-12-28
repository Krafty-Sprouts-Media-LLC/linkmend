<?php

/**
 * Shared by Linkmend's tests.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use App\Domain\Contents\Operations\ChangeVisibility;
use App\Domain\Contents\Operations\Input\ChangeVisibilityInput;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\SaveDraft;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Content\ItemRef;

/** A paragraph for each post linked to, reading "See {title} first.". */
function linksTo(ItemRef|string ...$posts): array
{
    return ['type' => 'doc', 'content' => array_map(fn (ItemRef|string $post): array => ['type' => 'paragraph', 'content' => [
        ['type' => 'text', 'text' => 'See '],
        ['type' => 'text', 'text' => $post instanceof ItemRef ? $post->title : 'the guide', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'teme:content/'.strtolower($post instanceof ItemRef ? $post->id : $post)]]]],
        ['type' => 'text', 'text' => ' first.'],
    ]], $posts)];
}

/** Gives a draft or a published article this body and publishes it, as an administrator. */
function publishWith(ItemRef $item, array $document): void
{
    $by = (string) User::query()->orderBy('id')->value('id');
    $working = fn (): string => (string) DB::table('contents')->where('id', $item->id)->value('working_revision_id');

    app(SaveDraft::class)->execute(new SaveDraftInput($item->id, $item->title, $document, [], $working(), $by));
    app(PublishRevision::class)->execute(new PublishRevisionInput($item->id, $working(), $by));
}

function showTo(ItemRef $item, string $visibility): void
{
    app(ChangeVisibility::class)->execute(new ChangeVisibilityInput($item->id, $visibility, $visibility === 'protected' ? 'a long password 42' : null, (string) User::query()->orderBy('id')->value('id')));
}

/** The state Linkmend holds for a linked post, or null when nothing links to it. */
function stateOf(ItemRef|string $post): ?string
{
    return DB::table('linkmend_addresses')->where('target', strtolower($post instanceof ItemRef ? $post->id : $post))->value('state');
}
