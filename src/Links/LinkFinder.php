<?php

/**
 * Finds the links to posts in an article's document. It reads no database.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Linkmend\Links;

/**
 * Finds links kept by a post's ID (`teme:content/…`), wherever Teme's documents hold one.
 *
 * Waits for temecms/teme#1912: links kept as an address (`/old-post/`) are read here too, once a plugin can ask what answers there.
 * Waits for temecms/teme#1913: links to other sites.
 */
final class LinkFinder
{
    /** The most characters kept on either side of a link. */
    private const int AROUND = 80;

    /** Elements of an imported block that stand inside a line of text. */
    private const array INLINE = ['a', 'abbr', 'b', 'cite', 'code', 'del', 'em', 'i', 'ins', 'mark', 's', 'small', 'span', 'strong', 'sub', 'sup', 'u'];

    /**
     * Every link to a post, in reading order.
     *
     * @param  array<mixed>  $document  a Tiptap document
     *
     * @return list<FoundLink>
     */
    public static function in(array $document): array
    {
        $found = [];
        self::node($document, 'text', $found);

        return $found;
    }

    /**
     * @param  array<mixed>  $node
     * @param  list<FoundLink>  $found
     */
    private static function node(array $node, string $place, array &$found): void
    {
        $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];

        if (is_array($attrs['caption'] ?? null)) {
            self::node($attrs['caption'], 'caption', $found);
        }

        if (is_array($attrs['markup'] ?? null)) {
            self::markup($attrs['markup'], $found);
        }

        // A picture's link, then a button's post.
        self::alone($attrs['href'] ?? null, '', 'picture', $found);

        if (is_string($attrs['contentId'] ?? null)) {
            self::alone('teme:content/'.$attrs['contentId'], is_string($attrs['label'] ?? null) ? $attrs['label'] : '', 'button', $found);
        }

        $line = [];

        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            if (! is_array($child)) {
                continue;
            }

            if (($child['type'] ?? null) === 'text') {
                $line[] = [self::href($child), is_string($child['text'] ?? null) ? $child['text'] : ''];
            } elseif (($child['type'] ?? null) === 'hardBreak') {
                $line[] = [null, ' '];
            } else {
                self::line($line, $place, $found);
                $line = [];
                self::node($child, $place, $found);
            }
        }

        self::line($line, $place, $found);
    }

    /**
     * The parts of a block an import brought: `element`, `attrs` and `children`, or `text`.
     *
     * @param  array<mixed>  $parts
     * @param  list<FoundLink>  $found
     */
    private static function markup(array $parts, array &$found): void
    {
        $line = [];
        self::parts($parts, null, $line, $found);
        self::line($line, 'imported', $found);
    }

    /**
     * @param  array<mixed>  $parts
     * @param  list<array{0: ?string, 1: string}>  $line
     * @param  list<FoundLink>  $found
     */
    private static function parts(array $parts, ?string $href, array &$line, array &$found): void
    {
        foreach ($parts as $part) {
            if (! is_array($part)) {
                continue;
            }

            if (is_string($part['text'] ?? null)) {
                $line[] = [$href, $part['text']];
            }

            $children = is_array($part['children'] ?? null) ? $part['children'] : [];
            $element = $part['element'] ?? null;

            if (in_array($element, self::INLINE, true)) {
                $own = $element === 'a' && is_string($part['attrs']['href'] ?? null) ? $part['attrs']['href'] : $href;
                self::parts($children, $own, $line, $found);
            } elseif ($children !== []) {
                self::line($line, 'imported', $found);
                $line = [];
                self::markup($children, $found);
            }
        }
    }

    /**
     * The links in one line of text. Neighbours with the same address are one link, as a reader sees it.
     *
     * @param  list<array{0: ?string, 1: string}>  $line
     * @param  list<FoundLink>  $found
     */
    private static function line(array $line, string $place, array &$found): void
    {
        $runs = [];

        foreach ($line as [$href, $text]) {
            $last = array_key_last($runs);

            if ($last !== null && $runs[$last][0] === $href) {
                $runs[$last][1] .= $text;
            } else {
                $runs[] = [$href, $text];
            }
        }

        $texts = array_column($runs, 1);

        foreach ($runs as $at => [$href, $text]) {
            $target = self::target($href);

            if ($target !== null) {
                $found[] = new FoundLink(
                    $target,
                    $text,
                    self::end(implode('', array_slice($texts, 0, $at))),
                    self::start(implode('', array_slice($texts, $at + 1))),
                    $place,
                );
            }
        }
    }

    /** @param  list<FoundLink>  $found */
    private static function alone(mixed $href, string $words, string $place, array &$found): void
    {
        $target = self::target(is_string($href) ? $href : null);

        if ($target !== null) {
            $found[] = new FoundLink($target, $words, '', '', $place);
        }
    }

    /**
     * The address on a text node's link mark, if it has one.
     *
     * @param  array<mixed>  $node
     */
    private static function href(array $node): ?string
    {
        foreach (is_array($node['marks'] ?? null) ? $node['marks'] : [] as $mark) {
            if (is_array($mark) && ($mark['type'] ?? null) === 'link' && is_string($mark['attrs']['href'] ?? null)) {
                return $mark['attrs']['href'];
            }
        }

        return null;
    }

    /** The post a link leads to; null for any other link. */
    private static function target(?string $href): ?string
    {
        return $href !== null && preg_match('~^teme:content/([0-9a-z]{26})(?:#.*)?$~iD', $href, $match) === 1 ? strtolower($match[1]) : null;
    }

    /** The last words of a text. */
    private static function end(string $text): string
    {
        return mb_strlen($text) <= self::AROUND ? $text : '…'.(string) preg_replace('/^\S*\s+/u', '', mb_substr($text, -self::AROUND));
    }

    /** The first words of a text. */
    private static function start(string $text): string
    {
        return mb_strlen($text) <= self::AROUND ? $text : (string) preg_replace('/\s+\S*$/u', '', mb_substr($text, 0, self::AROUND)).'…';
    }
}
