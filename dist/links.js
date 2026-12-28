// The Broken links page: links in published articles to posts that were deleted or aren’t public. Written by hand, not built.
import { createElement as h, Fragment, useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import {
    Badge, BulkBar, Button, Checkbox, DataTable, EmptyState, FilterRow, InPageNav, Input, Notice, PageHeader, Panel, PanelBody, PanelHeader,
    Progress, Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, Spinner, StatusPill, toast, usePluginPage,
} from '@teme/kit';

const STATES = {
    deleted: ['danger', 'Post deleted', 'This post was deleted.'],
    unpublished: ['warn', 'Not published', 'This post isn’t published.'],
    private: ['warn', 'Private', 'This post is private.'],
    'no-page': ['warn', 'No page', 'This post has no page of its own.'],
    opens: ['ok', 'Opens', 'This post opens.'],
    unchecked: ['neutral', 'Not checked yet', 'This post hasn’t been checked yet.'],
};

// What waits for Teme, and where it will stand:
// temecms/teme#1912: a plugin can’t ask what the site answers at an address, so dead addresses, suggestions and redirects wait.
// temecms/teme#1418: a change or publish made from an older revision isn’t refused, so changing articles waits.
// temecms/teme#1913: a plugin can’t check an address on a site it didn’t name in advance.
const SOON = [
    ['Dead addresses', 'Old links on your site that lead nowhere, with a suggestion and a redirect for each.'],
    ['One-click fixes', 'Change a link, or take it out, in every article at once.'],
    ['Links to other sites', 'Find the ones that stopped working.'],
];

const number = (value) => value.toLocaleString();
const many = (value, one) => number(value) + ' ' + one + (value === 1 ? '' : 's');
const pill = (state) => h(StatusPill, { tone: (STATES[state] || STATES.unchecked)[0] }, (STATES[state] || STATES.unchecked)[1]);
const soon = () => h(Badge, { variant: 'secondary' }, 'Soon');

// A post deleted before Linkmend was turned on has no title it could know.
const nameOf = (post) => (post.title ? '“' + post.title + '”' : post.state === 'deleted' ? 'A deleted post' : 'A post that isn’t public');
const heldBy = (row) => (row.in.length === 0 ? 'No article links to it now'
    : 'In ' + row.in.join(row.articles === 2 ? ' and ' : ', ') + (row.articles > 2 ? ' and ' + number(row.articles - 2) + ' more' : ''));

// This page’s address with some of its choices changed; one at its default is left out.
function address(changes) {
    const query = new URLSearchParams(window.location.search);
    Object.entries(changes).forEach(([key, value]) => (value === null || value === '' ? query.delete(key) : query.set(key, value)));
    const text = query.toString();
    return window.location.pathname + (text ? '?' + text : '');
}
const go = (changes, options = {}) => router.get(address(changes), {}, { preserveState: true, preserveScroll: true, ...options });

function Check({ check }) {
    return h(Panel, null, h(PanelBody, { className: 'lm-check' },
        h('p', null, h('strong', null, check.finishedAt ? 'Checking your articles' : 'Reading your articles'), ' ',
            h('span', { className: 'lm-quiet' }, number(Math.min(check.read, check.total)) + ' of ' + number(check.total) + '. You can leave this page.')),
        h(Progress, { value: Math.min(check.read, check.total), max: Math.max(check.total, 1), label: 'Articles read' })));
}

function Summary({ summary }) {
    const { links, opens, broken } = summary;
    const unknown = links - opens - broken;
    if (links === 0) { return null; }
    const parts = [['ok', opens, 'open'], ['bad', broken, 'broken'], ['new', unknown, 'not checked yet']].filter(([, count]) => count > 0);

    return h(Panel, null, h(PanelBody, { className: 'lm-summary' },
        h('h2', null, broken > 0 ? number(broken) + ' of the ' + many(links, 'link') + ' to your own posts ' + (broken === 1 ? 'is' : 'are') + ' broken'
            : unknown > 0 ? many(links, 'link') + ' to your own posts found' : links === 1 ? 'The 1 link to your own posts works' : 'All ' + many(links, 'link') + ' to your own posts work'),
        h('div', { className: 'lm-bar', 'aria-hidden': true }, parts.map(([kind, count]) => h('i', { key: kind, className: 'lm-' + kind, style: { flexGrow: count } }))),
        h('ul', { className: 'lm-key' }, parts.map(([kind, count, label]) => h('li', { key: kind }, h('i', { className: 'lm-' + kind, 'aria-hidden': true }), h('span', null, h('strong', null, number(count)), ' ' + label))))));
}

function Fix({ post, close }) {
    const words = STATES[post.state] || STATES.unchecked;
    const broken = words[0] === 'danger' || words[0] === 'warn';
    const help = post.state === 'private' ? 'Only people who are signed in can open it.'
        : !broken ? null : 'Readers see the words with no link.' + (post.state === 'unpublished' ? ' Publish the post, and every link to it comes back.' : '');

    return h(Sheet, { open: true, onOpenChange: (open) => { if (!open) { close(); } } },
        h(SheetContent, {
            className: 'lm-sheet',
            // Nothing here is the sheet’s own trigger, so it is told which row to go back to.
            onCloseAutoFocus: (event) => { event.preventDefault(); document.querySelector('[data-lm-row="' + post.id + '"]')?.focus(); },
        },
            h(SheetHeader, null, h(SheetTitle, null, nameOf(post)), h(SheetDescription, null, words[2])),
            h('div', { className: 'lm-fix' },
                help ? h(Notice, { tone: 'info', action: post.editAddress ? h(Button, { asChild: true, size: 'sm' }, h('a', { href: post.editAddress }, 'Open the post in the editor')) : null }, help) : null,
                broken ? h('ul', { className: 'lm-soon', 'aria-label': 'Fixes coming soon' },
                    h('li', null, h('p', null, h('strong', null, 'Change the link'), ' ', soon()), h('p', { className: 'lm-quiet' }, 'Point it to another post in every article.')),
                    h('li', null, h('p', null, h('strong', null, 'Take the link out'), ' ', soon()), h('p', { className: 'lm-quiet' }, 'Keep the words, without the link.'))) : null,
                post.shown === undefined ? h('p', { className: 'lm-wait', role: 'status' }, h(Spinner, null), ' Finding the articles') : h(Fragment, null, h('h3', null, post.articles === 1 ? 'The article with this link' : post.articles === 0 ? 'No article links to it now' : 'The ' + number(post.articles) + ' articles with this link'),
                h('ul', { className: 'lm-articles' }, post.shown.map((link, index) => h('li', { key: index },
                    h('strong', null, link.title),
                    h('p', { className: 'lm-quiet' }, link.place === 'picture' ? 'On a picture' : link.place === 'button' ? h(Fragment, null, 'On the button ', h('u', null, link.words)) : h(Fragment, null, link.before, h('u', null, link.words), link.after)),
                    h(Button, { asChild: true, variant: 'link', size: 'sm' }, h('a', { href: link.editAddress, 'aria-label': 'Open ' + link.title + ' in the editor' }, 'Open in the editor'))))),
                post.shown.length === 100 ? h('p', { className: 'lm-quiet' }, 'The first 100 links are shown.') : null))));
}

export default function Links() {
    const { props, act, reload } = usePluginPage();
    const { tab, q, order, page, pages, total, rows, counts, summary, check, fix } = props;
    const [search, setSearch] = useState(q);
    const [picked, setPicked] = useState(new Set());
    const [busy, setBusy] = useState(false);
    // The panel opens and closes at once; its articles follow when the server has answered.
    const [opening, setOpening] = useState(null);
    const [closed, setClosed] = useState(null);
    const running = check.state === 'running';

    // Another list has other rows.
    useEffect(() => { setPicked(new Set()); }, [tab, q, page, order]);

    // The box follows the address only when something else changed it, such as Back: never over what is being typed.
    const asked = useRef(q);
    useEffect(() => { if (q !== asked.current) { asked.current = q; setSearch(q); } }, [q]);

    useEffect(() => {
        if (search.trim() === asked.current) { return undefined; }
        const wait = setTimeout(() => { asked.current = search.trim(); go({ q: asked.current, page: null }, { replace: true }); }, 300);
        return () => clearTimeout(wait);
    }, [search]);

    useEffect(() => {
        if (!running) { return undefined; }
        const ask = setInterval(() => { if (document.visibilityState === 'visible') { reload(); } }, 5000);
        return () => clearInterval(ask);
    }, [running]);

    const open = (row) => { setClosed(null); setOpening(row); go({ fix: row.id }, { onFinish: () => setOpening(null) }); };
    const close = () => { setClosed(opening?.id ?? fix?.id ?? null); setOpening(null); go({ fix: null }); };
    const shown = opening !== null && fix?.id !== opening.id ? opening : fix;

    const run = async (action, input, done, undo) => {
        setBusy(true);
        const answer = await act(action, input);
        setBusy(false);
        if (!answer.accepted) { toast.error(answer.reason); reload(); return; }
        setPicked(new Set());
        if (done) { toast(done, undo ? { duration: 10000, action: { label: 'Undo', onClick: () => run(undo, input) } } : undefined); }
        reload();
    };
    const ignore = (ids) => run('ignore', { ids }, ids.length === 1 ? 'Ignored' : number(ids.length) + ' ignored', 'restore');
    const restore = (ids) => run('restore', { ids }, 'Listed again');
    const tick = (ids, on) => setPicked((before) => { const next = new Set(before); ids.forEach((id) => (on ? next.add(id) : next.delete(id))); return next; });

    const again = h(Button, { variant: 'neutral', disabled: running || busy, onClick: () => run('check', {}) }, 'Check again');
    const last = check.finishedAt ? 'Last checked ' + new Date(check.finishedAt).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) + '.' : running ? 'The first check is running.' : 'Not checked yet.';
    const ids = rows.map((row) => row.id);
    const ticks = tab !== 'all' && rows.length > 0;

    const columns = [
        ...(ticks ? [{
            id: 'select', owner: 'linkmend', width: 48, label: 'Select',
            header: h(Checkbox, { 'aria-label': 'Select every post shown', checked: ids.every((id) => picked.has(id)) ? true : picked.size > 0 ? 'indeterminate' : false, onCheckedChange: (on) => tick(ids, on === true) }),
            cell: (row) => h(Checkbox, { 'aria-label': 'Select ' + nameOf(row), checked: picked.has(row.id), onCheckedChange: (on) => tick([row.id], on === true) }),
        }] : []),
        {
            id: 'title', owner: 'linkmend', header: 'Link to', minWidth: 280,
            cell: (row) => h('div', { className: 'lm-title' },
                h('button', { type: 'button', 'data-lm-row': row.id, onClick: () => open(row) }, nameOf(row)),
                h('p', { className: 'lm-quiet' }, (row.title || !row.words ? '' : 'Linked on “' + row.words + '”. ') + heldBy(row)),
                h('div', { className: 'lm-actions' },
                    h(Button, { variant: 'link', size: 'sm', 'aria-label': (tab === 'broken' ? 'Fix ' : 'Open ') + nameOf(row), onClick: () => open(row) }, tab === 'broken' ? 'Fix' : 'Open'),
                    tab === 'broken' ? h(Button, { variant: 'link', size: 'sm', disabled: busy, 'aria-label': 'Ignore ' + nameOf(row), onClick: () => ignore([row.id]) }, 'Ignore') : null,
                    tab === 'ignored' ? h(Button, { variant: 'link', size: 'sm', disabled: busy, 'aria-label': 'Stop ignoring ' + nameOf(row), onClick: () => restore([row.id]) }, 'Stop ignoring') : null)),
        },
        { id: 'state', owner: 'linkmend', header: 'What happened', width: 180, cell: (row) => pill(row.state) },
        { id: 'articles', owner: 'linkmend', header: 'Articles', width: 116, className: 'text-right tabular-nums', sort: { key: 'articles', direction: order === 'least' ? 'asc' : 'desc' }, cell: (row) => h(Fragment, null, number(row.articles), h('span', { className: 'lm-unit' }, row.articles === 1 ? ' article' : ' articles')) },
    ];

    const empty = q !== '' ? h(EmptyState, { kind: 'nothing-matches', title: 'No links match', description: 'Try fewer words.', clearHref: address({ q: null, page: null }) })
        : tab === 'ignored' ? h(EmptyState, { kind: 'nothing-yet', title: 'Nothing ignored', description: 'Ignore a broken link, and it’s listed here instead.' })
        : !check.finishedAt ? h(EmptyState, { kind: 'nothing-yet', title: running ? 'Nothing found so far' : 'Your articles haven’t been checked yet', description: running ? 'Broken links appear here as they’re found.' : 'The first check starts by itself within a few minutes.' })
        : tab === 'all' ? h(EmptyState, { kind: 'nothing-yet', title: 'No links to your own posts', description: 'When an article links to another post, it’s listed here.' })
        : h(EmptyState, { kind: 'nothing-yet', title: 'No broken links', description: 'Every link to your own posts opens.' });

    const pager = total === 0 ? null : h('div', { className: 'lm-pager' },
        h('span', { className: 'lm-quiet' }, number((page - 1) * 50 + 1) + ' to ' + number((page - 1) * 50 + rows.length) + ' of ' + number(total)),
        pages > 1 ? h('nav', { 'aria-label': 'Pages of links' },
            h(Button, { variant: 'ghost', size: 'sm', disabled: page <= 1, onClick: () => go({ page: page - 1 }, { preserveScroll: false }) }, 'Previous'),
            h(Button, { variant: 'ghost', size: 'sm', disabled: page >= pages, onClick: () => go({ page: page + 1 }, { preserveScroll: false }) }, 'Next')) : null);

    const views = [['broken', 'Broken'], ['all', 'All links'], ['ignored', 'Ignored']].map(([id, label]) => ({
        href: address({ tab: id === 'broken' ? null : id, q: null, page: null, fix: null }), label, count: counts[id], current: tab === id,
    }));

    return h('div', { className: 'lm' },
        h(PageHeader, { title: 'Broken links', showTitle: true, as: 'div', description: (counts.broken > 0 ? number(counts.broken) + ' to look at. ' : '') + last, actions: again }),
        running ? h(Check, { check }) : null,
        check.state === 'stopped' ? h(Notice, { tone: 'warn', title: 'The last check didn’t finish.' }, 'Choose Check again to start a new one.') : null,
        h(Summary, { summary }),
        // Waits for temecms/teme#1912: the addresses a redirect answers.
        h(InPageNav, { label: 'Kinds of link', items: [...views, { href: '#', label: 'Sent on', soon: true }] }),
        h(FilterRow, { active: 0, search: h(Input, { type: 'search', className: 'lm-search', 'aria-label': 'Search posts, linked words and articles', placeholder: 'Search links and articles', maxLength: 100, value: search, onChange: (e) => setSearch(e.target.value) }) }),
        picked.size > 0 ? h(BulkBar, { count: picked.size, onClear: () => setPicked(new Set()) },
            h(Button, { size: 'sm', disabled: busy, onClick: () => (tab === 'ignored' ? restore : ignore)([...picked]) }, tab === 'ignored' ? 'Stop ignoring' : 'Ignore')) : null,
        h(DataTable, {
            columns, rows, rowKey: (row) => row.id, caption: 'Posts your articles link to', empty, selectedKeys: picked, footer: pager,
            onSort: () => go({ order: order === 'least' ? null : 'least', page: null }),
            cards: { titleColumn: 'title', select: ticks ? 'select' : undefined, facts: ['state', 'articles'], selectLabel: 'Select every post shown', sort: { options: [{ key: 'articles', label: 'Articles' }], current: 'articles', direction: order === 'least' ? 'asc' : 'desc' } },
        }),
        h(Panel, null, h(PanelHeader, null, h('h2', null, 'Coming soon')), h(PanelBody, null,
            h('ul', { className: 'lm-soon' }, SOON.map(([name, what]) => h('li', { key: name }, h('p', null, h('strong', null, name), ' ', soon()), h('p', { className: 'lm-quiet' }, what)))))),
        shown && shown.id !== closed ? h(Fix, { post: shown, close }) : null);
}
