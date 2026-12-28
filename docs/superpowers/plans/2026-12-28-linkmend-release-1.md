# Linkmend Release 1 (Missing Posts) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A Teme plugin that lists every link in published articles to a post that was deleted or isn't published, and opens each article in the editor to fix it.

**Architecture:** Jobs read published bodies through Teme's contracts and keep the links in Linkmend's own tables. A second job works out the state of each linked post that isn't public. One admin page, written by hand with Teme's kit, reads those tables. Nothing in this release changes an article or uses the network.

**Tech Stack:** PHP 8.4, `teme/contracts`, Laravel's query builder on Linkmend's own tables, PostgreSQL, Pest with `teme/testing`, React through `@teme/kit` with no build step.

**Spec:** `docs/superpowers/specs/2026-12-28-linkmend-design.md`. The drawing is `workshop/Demo/linkmend.html`.

## Global Constraints

- Read `workshop/AGENTS.md` first. Work only in `workshop/plugins/linkmend`.
- Package `krafty-sprouts/linkmend`, code `linkmend`, label `Linkmend`, namespace `KraftySprouts\Linkmend\`, version `0.1.0`, licence `GPL-2.0-or-later`, author `Krafty Sprouts Media, LLC`.
- `requires.teme` is `^1.30` (the developer kit's version, not Teme's).
- Capabilities, exactly: `content.read`, `jobs`, `admin.code`. No `http`, `content.write` or `redirects` in this release.
- Code only against `Teme\Contracts\…`. `App\…` may appear in tests only. `src/Store.php` is the only class that touches the database.
- Tables: `linkmend_items`, `linkmend_addresses`, `linkmend_links`, `linkmend_checks`.
- Tests use the database `linkmend_test`, never `balafama`, one run at a time, only through `dev/test.ps1`.
- Never store a draft's text or title.
- What waits for Teme is marked, not hidden: a "Soon" tag where it will stand, nothing there that can be pressed, and a comment in the code naming the issue: `// Waits for temecms/teme#1912: …`. The page tells people what is coming in plain words, never an issue number.
- Interface words: sentence case, plain, curly quotes, as in the design. Every PHP file has the header docblock the sibling plugins use, with `@since 0.1.0`.
- Commit in `linkmend`'s own repository after each task. Never push, make a remote or edit `balafama/.env`.

## Review Focus

1. **An article over 1 MB:** Teme refuses its body the same way it refuses an unpublished one. It must stay "public", not be reported as a missing post. (Task 3)
2. **A link with a place, `teme:content/{id}#fares`:** counts as a link to that post. (Task 2)
3. **An article published while a check is running:** the end of the check must not remove it. (Task 4)
4. **One article linking to the same missing post twice:** two links, one article. (Task 5)
5. **A check that dies halfway:** the page must say so and allow a new one, not show "Checking" for ever. (Task 5)

## Files

| File | Holds |
|---|---|
| `teme-plugin.json`, `composer.json` | Manifest and package |
| `database/migrations/2026_12_28_000001_create_linkmend_tables.php` | The four tables |
| `src/LinkmendPlugin.php` | Hooks, jobs and page; no rules of its own |
| `src/Links/FoundLink.php`, `src/Links/LinkFinder.php` | Links to posts in one document; no database |
| `src/Store.php` | Every query |
| `src/Reading/ArticleReader.php` | Reads one article into the store |
| `src/Reading/PostCheck.php` | The state of one linked post |
| `src/Jobs/CheckSite.php`, `CheckPosts.php`, `ReadItem.php` | The three jobs |
| `src/Admin/LinksPage.php` | The page's data and actions |
| `dist/links.js`, `dist/links.css` | The page |
| `tests/…`, `dev/test.ps1`, `phpunit.xml` | Tests and the only way to run them |

---

### Task 1: A plugin that turns on

**Files:** Create the manifest, `composer.json`, migration, `src/LinkmendPlugin.php`, `dev/test.ps1`, `phpunit.xml`, `.gitignore`, `.gitattributes`, `LICENSE`; Test: `tests/Kit/EnableTest.php`

**Interfaces — Produces:** the four tables and `LinkmendPlugin implements Plugin`.

- [ ] **Step 1: Repository and test runner.** `git init -b main` in the plugin folder. Copy `adplacr/dev/test.ps1` and `adplacr/phpunit.xml`, replacing every `adplacr` with `linkmend`; the suites are `tests/Unit` and `tests/Kit`. Copy `.gitignore`, `.gitattributes` and `LICENSE` from `editorial-planner`. Commit the design and this plan with them.

- [ ] **Step 2: Make the test database once.**

```powershell
& "C:\Program Files\FlyEnv-Data\app\postgresql-18.7\pgsql\bin\psql.exe" -h 127.0.0.1 -U root -d postgres -c "CREATE DATABASE linkmend_test OWNER teme ENCODING 'UTF8' TEMPLATE template0 LC_COLLATE 'C' LC_CTYPE 'C'"
```

- [ ] **Step 3: Write the failing test**

```php
uses(Teme\Testing\TemeTestCase::class);

it('passes Teme’s check and makes its tables', function (): void {
    $plugin = $this->plugin(dirname(__DIR__, 2));
    expect($plugin->check())->toBe([]);
    $plugin->enable();
    foreach (['items', 'addresses', 'links', 'checks'] as $table) {
        expect(Schema::hasTable("linkmend_{$table}"))->toBeTrue();
    }
});
```

- [ ] **Step 4: Run** `powershell -File dev\test.ps1 --filter=EnableTest`. Expected: FAIL, no manifest.

- [ ] **Step 5: Write the manifest.** `adminApi: 1`; `owns.tables` the four tables; description "Finds links in your articles to posts that were deleted or aren’t published." Declare jobs, schedule, hooks, settings and page only in the tasks that add them. Permission:

```json
{"id": "manage", "label": "Find and fix broken links", "description": "See which links in published articles are broken, and check the site again.", "roles": ["editor"]}
```

- [ ] **Step 6: Write the migration**

| Table | Columns |
|---|---|
| `linkmend_items` | `item_id` string 26 primary; `title` text; `url` text nullable; `language` string 35; `revision_id` string 26 nullable; `public` boolean; `unread` boolean default false; `seen_at` timestampTz, indexed |
| `linkmend_addresses` | `id` bigint; `kind` string 10 (`post`); `target` string 26; unique (`kind`, `target`); `state` string 12 default `unchecked`, indexed; `ignored_at`, `first_broken_at`, `checked_at` timestampTz nullable |
| `linkmend_links` | `id` bigint; `item_id` string 26, indexed; `address_id` foreign, cascade on delete; `position` integer; `place` string 10; `words`, `before`, `after` text |
| `linkmend_checks` | `id` ULID primary; `read`, `total` integer default 0; `started_at`, `moved_at` timestampTz; `finished_at` timestampTz nullable |

- [ ] **Step 7: Write `LinkmendPlugin`** with an empty `register(Hooks $hooks): void`. Run Step 4's command. Expected: PASS.

- [ ] **Step 8: Commit** `feat: a plugin that turns on, with its tables`

---

### Task 2: Find the links in one article

**Files:** Create `src/Links/FoundLink.php`, `src/Links/LinkFinder.php`; Test: `tests/Unit/LinkFinderTest.php`

**Interfaces — Produces:**
- `final readonly class FoundLink { public string $target; public string $words; public string $before; public string $after; public string $place; }` where `place` is `text`, `caption`, `picture`, `button` or `imported`
- `LinkFinder::in(array $document): array` answering `list<FoundLink>` in reading order

- [ ] **Step 1: Write the failing tests.** Helpers build documents; `POST` is `01jd0000000000000000000abc`.

| Test | Document | Expected |
|---|---|---|
| finds a link on words | "Check **the ferry timetable** tonight." | one: words `the ferry timetable`, before `Check `, after ` tonight.`, place `text` |
| joins one link split by bold | `the ` + bold `ferry` + ` timetable`, same `href` | one, words `the ferry timetable` |
| keeps two links apart | same post, two paragraphs | two |
| keeps the post when a link names a place | `teme:content/{POST}#fares` | one, target `POST` |
| lower-cases the ID | upper-case ID | target `POST` |
| reads lists, tables, quotes and headings | a link in each | four |
| reads a caption | `image`, `attrs.caption` a `doc` | one, place `caption` |
| reads a picture's link | `image`, `attrs.href` | one, place `picture`, words `''` |
| reads a button | `button`, `attrs.contentId` | one, place `button`, words its label |
| reads an imported block | parts with `element: a`, `attrs.href`, nested in `children` | one, place `imported` |
| leaves out everything else | `/old-post/`, `https://example.com`, `#here`, `mailto:a@example.com`, `teme:term/…`, `teme:user/…`, `teme:media/…` | none |
| survives a broken document | nodes that are strings, null, or missing `content` | none, no error |

- [ ] **Step 2: Run** `powershell -File dev\test.ps1 tests\Unit`. Expected: FAIL, class not found.

- [ ] **Step 3: Implement.** Match `#^teme:content/([0-9a-z]{26})(?:\#.*)?$#iD`. `before` and `after` come from the same block's text, at most 80 characters each, cut at a word. Read the exact names of the button's label and the imported block's parts from `app/Domain/Cards` (`DocumentNormaliser`, `Imported/MarkupTree`), and use a fixture copied from Teme's own tests for each, so the shape isn't guessed.

- [ ] **Step 4: Run.** Expected: PASS. **Step 5: Commit** `feat: find links to posts in an article`

---

### Task 3: Read one article, and check one post

**Files:** Create `src/Store.php`, `src/Reading/ArticleReader.php`, `src/Reading/PostCheck.php`, `tests/Kit/helpers.php`; Test: `tests/Kit/ReadingTest.php`

**Interfaces**
- Consumes: `LinkFinder::in()`
- Produces:
  - `ArticleReader::__construct(ItemBodyReader $bodies, ItemCardReader $cards)`; `read(string $itemId): bool`, true when visitors can open it
  - `PostCheck::__construct(ContentReader $reader)`; `state(string $itemId, string $personId): string`, one of `opens`, `unpublished`, `private`, `no-page`, `deleted`
  - `Store::saveArticle(ItemRef $item, ?string $revisionId, array $links): void`, `revisionOf(string $itemId): ?string`, `withdraw(string $itemId): void`, `isPublic(string $itemId): bool`, `setState(string $itemId, string $state): void`; all static
  - test helper `article(string $title, array $document, ?ItemRef $existing = null): ItemRef`, which writes and publishes through `SaveDraft` and `PublishRevision`, as `EditorialPlannerTest` does

- [ ] **Step 1: Write the failing tests**

```php
it('keeps an article’s links, and replaces them when it changes', …);      // 2 links, then 1 after a new publish
it('keeps an article too large to read as public', …);                    // body refused, card answered: public true, unread true, no links
it('forgets the links of an article visitors can’t open', …);              // unpublish, read() is false, no links left, title kept
it('keeps no title for a post that was never public', …);                 // link to a draft: no linkmend_items row for it
it('writes the same links once when run twice', …);
it('says what became of a linked post', function (string $what, string $state): void { … })->with([
    ['published', 'opens'], ['draft', 'unpublished'], ['scheduled', 'unpublished'], ['private', 'private'],
    ['password', 'opens'], ['trashed', 'deleted'], ['deleted for good', 'deleted'], ['never existed', 'deleted'],
]);
it('remembers when a post was first found missing', …);                    // first_broken_at stays on a second check, clears on 'opens'
```

- [ ] **Step 2: Run** `powershell -File dev\test.ps1 --filter=ReadingTest`. Expected: FAIL.

- [ ] **Step 3: Implement `ArticleReader`.** `body()` refuses for two reasons Teme doesn't tell apart. So when it throws `ReadRefused`, ask `card()`: an answer means the article is public but too large (`unread` true, no links); a second refusal means `withdraw()`. When the revision is the one stored, only `seen_at` and the title change. `saveArticle()` and `withdraw()` each run in one transaction, and remove addresses that no link uses and nobody ignored.

- [ ] **Step 4: Implement `PostCheck`.** Public in the store: `opens`. Otherwise `ContentReader::draft()`: refused is `deleted`; status not `published` is `unpublished`; visibility `private` is `private`; `protected` is `opens`; no address is `no-page`; anything else is `opens`. Keep nothing else from the snapshot.

- [ ] **Step 5: Run.** Expected: PASS. **Step 6: Commit** `feat: read articles and check the posts they link to`

---

### Task 4: Keep up with the site

**Files:** Create the three jobs; Modify `src/LinkmendPlugin.php`, `src/Store.php`, `teme-plugin.json`; Test: `tests/Kit/JobsTest.php`

**Interfaces**
- Consumes: Task 3's classes
- Produces: job keys `check-site`, `check-posts`, `read-item`; `Store::startCheck(int $total): string`, `moveCheck(string $id, int $read): void`, `finishCheck(string $id): void`, `withdrawUnseen(DateTimeInterface $since): void`, `addressesAfter(int $id, int $limit): array`

| Job | Payload | One run |
|---|---|---|
| `check-site`, "Check the whole site for broken links" | `check`, `after`, both absent at first | Reads 100 published items, then queues itself with the next cursor; after the last, withdraws unseen articles and queues `check-posts` |
| `check-posts`, "Check the posts your articles link to" | `check`, `after` | Checks 200 addresses, then queues itself; after the last, finishes the check |
| `read-item`, "Read an article for links" | `item` | Reads that item, then checks its own address and every address its links use |

- [ ] **Step 1: Write the failing tests**

```php
it('finds a link to a deleted post from the schedule alone', …);          // publish, trash, enable, runSchedules(): state deleted, check finished
it('reads more articles than one run holds', …);                          // 101 articles, one check, 101 rows, read 101
it('hears an article being published', …);                                // enabled, publish with a link: link stored
it('marks links broken when their post is unpublished, trashed or made private', …);
it('mends links when the post is published again', …);                    // state back to opens, no article changed
it('keeps an article published while a check was running', …);            // seen_at after started_at survives withdrawUnseen
it('withdraws an article that went away while the plugin was off', …);
it('checks every day, or every week when asked', …);                      // changeSettings(['check_every' => 'week']); a day later 0 runs, a week later 1
it('names articles too large to read in the closing line', …);
```

- [ ] **Step 2: Run** `powershell -File dev\test.ps1 --filter=JobsTest`. Expected: FAIL.

- [ ] **Step 3: Implement.** Hooks: `ContentPublished` queues `read-item` with `delaySeconds: 60`; `ContentUnpublished`, `ContentTrashed`, `ContentRestored`, `ContentDeleted` and `ContentVisibilityChanged` queue it at once. The unique key is `read:{item id, lower case}`. Follow-up runs use the unique key `{job}:{check id}`. `withdrawUnseen()` takes the check's own `started_at`. Call `progress()` every 25 items. Closing lines: "Read 5,012 articles." and, when any, "2 are too large to read: {titles, at most three}." Keep the last ten checks.

- [ ] **Step 4: Manifest.** The hooks, jobs (none `long`), and `{"job": "check-site", "every": "day", "everyFrom": "check_every"}`. The setting is a select, "Check every", `day` "Day" (default) or `week` "Week", described as "Publishing an article already checks it. This also catches everything else, such as an import."

- [ ] **Step 5: Run.** Expected: PASS. **Step 6: Commit** `feat: check the site on a schedule and as articles change`

---

### Task 5: The page's data and actions

**Files:** Create `src/Admin/LinksPage.php`; Modify `src/LinkmendPlugin.php` (`HasPluginPages`), `src/Store.php`, `teme-plugin.json`; Test: `tests/Kit/PageTest.php`

**Interfaces**
- Consumes: `Store`, `SiteInfo::editAddress()`, `Jobs::queue()`
- Produces: `LinksPage::props(PageRequest $request): array` and `act(string $action, array $input): ActionAnswer`

Page: id `links`, label `Broken links`, icon `link`, place `tools`, entry `dist/links.js`, style `dist/links.css`, permission `plugin.linkmend.manage`.

Query: `tab` (`broken`, `all`, `ignored`), `q` (100 characters at most), `page`, `order` (`most`, `least`), `fix` (an address ID). A value that doesn't fit is read as the default. Props:

```
tab, q, order, page, pages, total
counts:  {broken, all, ignored}                      addresses
summary: {links, opens, broken}                      links, ignored ones left out
check:   {state: never|running|stopped|done, read, total, finishedAt}
rows:    [{id, title|null, state, articles, in: [title, title]}]          50 a page
fix:     {id, title|null, state, editAddress|null, articles, shown: [{title, editAddress, before, words, after, place}]} | null
```

- [ ] **Step 1: Write the failing tests**

```php
it('lists missing posts, the most linked first', …);
it('counts an article once when it links to a post twice', …);            // articles 1, summary.broken 2
it('searches post titles and article titles', …);                         // and treats % and _ as themselves
it('shows fifty a page', …);
it('gives no title for a post that was never public', …);
it('shows a hundred articles at most for one post, and how many there are', …);
it('offers the post itself only when it isn’t published', …);              // fix.editAddress set for unpublished and private, null for deleted
it('ignores, and stops ignoring', …);                                     // counts and summary follow; ignoring survives a new check
it('refuses a second check while one runs', …);                           // reason "A check is already running."
it('says a check stopped when it hasn’t moved for ten minutes', …);        // state stopped, and a new one may start
it('is closed to people without the permission', …);                      // author: 403, for the page and for each action; nothing written
```

- [ ] **Step 2: Run** `powershell -File dev\test.ps1 --filter=PageTest`. Expected: FAIL.

- [ ] **Step 3: Implement.** Actions: `check`; `ignore` and `restore`, each with `ids`, 1 to 100 integers, others refused with "Choose what to ignore first." An unknown action answers "Linkmend doesn’t know that action." Broken means a state other than `opens` and `unchecked`, and not ignored.

- [ ] **Step 4: Run.** Expected: PASS. **Step 5: Commit** `feat: the broken links page’s data and actions`

---

### Task 6: The page

**Files:** Create `dist/links.js`, `dist/links.css`

**Interfaces — Consumes:** Task 5's props and actions; from `@teme/kit`: `PageHeader`, `InPageNav`, `FilterRow`, `DataTable`, `BulkBar`, `Pager`, `StatusPill`, `EmptyState`, `Notice`, `Progress`, `Button`, `Checkbox`, `Input`, `Panel`, `Sheet` and its parts, `toast`, `usePluginPage`; `router` from `@inertiajs/react`.

Read each component's props in `resources/js/kit` and `resources/js/components` before using it. Written by hand with `createElement`, as in `editorial-planner/dist/statuses.js`. Match the drawing, less what this release leaves out. The kit has no bar of three colours, so the summary's bar is the only styling of its own, made from Teme's colour variables.

- [ ] **Step 1: Build the page to this table**

| Part | What it says or does |
|---|---|
| Header | "Broken links"; "{n} to look at. Last checked {when}."; button "Check again" |
| Summary | "{broken} of the {links} links to your own posts are broken", or "All {links} links to your own posts work"; the bar, hidden from screen readers; the figures in words |
| Tabs | Broken, All links, Ignored, each with its count |
| Rows | The title in quotes, or "A post that was never public"; "In {a}, {b} and {n} more"; Fix; Ignore; the pill; the number of articles |
| Pills | `deleted` "Post deleted" danger; `unpublished` "Not published" warn; `private` "Private" warn; `no-page` "No page" warn; `opens` "Opens" ok |
| Fix panel | "Readers see the words with no link."; for `unpublished`, "Publish the post, and every link to it comes back." with "Open the post in the editor"; for `private`, "Only people who are signed in can open it."; then each article, its sentence with the linked words underlined, and "Open in the editor" |
| Fix panel, waiting on #1418 | "Change the link" and "Take the link out", each with a Soon tag and its one-line description, not controls |
| Foot of the page | A panel, "Coming soon": "Dead addresses: old links that lead nowhere, with a suggestion and a redirect" (#1912); "One-click fixes: change or take out a link in every article" (#1418); "Links to other sites" (#1913) |
| Never checked | "Reading your articles" with the progress |
| Checking | The same progress above the list; the button is off; the data is asked for again every 5 seconds, only while the page is in view |
| Stopped | A warning: "The last check didn’t finish." with "Check again" |
| Nothing broken | "No broken links" / "Every link to your own posts opens." |
| No match | "No links match" / "Try fewer words." |
| Ignored, empty | "Nothing ignored" / "Ignore a broken link, and it’s listed here instead." |
| Bulk bar | "Ignore", or on Ignored "Stop ignoring"; then "Clear selection" |
| Toasts | "Ignored" and "{n} ignored", each with Undo; "Listed again"; a refusal in its own words |

The tab, search, page, order and open panel are kept in the address with `router.get(…, {preserveState: true, preserveScroll: true, replace: true})` for search, and without `replace` for the rest, so Back closes a panel. Search waits 300 ms after typing.

- [ ] **Step 2: Check the script parses:** `node --check dist/links.js` (as a module). Expected: no output.
- [ ] **Step 3: Run the whole suite:** `powershell -File dev\test.ps1`. Expected: PASS.
- [ ] **Step 4: Commit** `feat: the broken links page`

---

### Task 7: Try it on balafama, and write it up

**Files:** Create `README.md`, `CHANGELOG.md` (0.1.0), `FINDINGS.md`, `AGENTS.md`, `lang/en.json` if the page's words can be translated by a plugin

- [ ] **Step 1:** From `balafama/`: `php artisan teme:plugins:check workshop/plugins/linkmend`. Expected: no errors.
- [ ] **Step 2: Ask the person** to add `workshop/plugins/linkmend` to `TEME_PLUGIN_PATHS` in `balafama/.env`, and to turn the plugin on in Plugins. Stop here until they have.
- [ ] **Step 3: Read-only check on real content.** Run a check from the page. Compare ten listed links with the articles they name, and note the time a full check takes. Change no article.
- [ ] **Step 4: Look at it** on desktop and at 375 pixels, light and dark, and by keyboard alone: tabs, search, ticking, Fix, Esc, focus back on the row. Read the browser's console. Fix what's wrong.
- [ ] **Step 5: Write the documents.** The README says what it does, what each permission is for, that nothing leaves the site, and that dead addresses and one-click fixes come later. `FINDINGS.md` lists temecms/teme#1912, #1418, #1913, #1771 and #213, and what Linkmend does until each lands. File any new gap as the workshop's rules say.
- [ ] **Step 6: Run the whole suite, then commit** `docs: describe Linkmend 0.1.0`

Publishing is not part of this plan: the GitHub repository, the release and the directory listing each need the owner's word.
