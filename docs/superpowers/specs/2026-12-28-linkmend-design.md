# Linkmend for Teme: design

Status: approved 28/12/2026. Written the same day against Teme 4.9.13.

## What it is for

Editors see which links in their published articles lead nowhere, and put each right in a few clicks. It is the plugin asked for in temecms/teme#1863. The case behind it: a site of 5,000 posts brought in from WordPress, with some 430 different dead addresses in over 1,800 links.

**Goals**
- Find every link to this site, kept as an address, that nothing answers.
- Find every link to a post or page that was deleted or isn't published.
- Fix one address in every article at once, or several addresses at once.
- Never call a working link broken, and never publish someone's unfinished work.

**Not in the first version**
- Links to other sites. They are the second step, below.
- Links outside an article's body: menus, category descriptions, comments, people's bios.
- Broken pictures and videos.
- Marking, in Teme's own **Not found** tab, the addresses this site links to. #1863 asks for it too, but that screen is Teme's, so it stays with Teme.
- Emails or notices about new broken links.
- Rank tracking, uptime checks, AI fixes. Never.

**It fails if** it lists links that work, changes a link nobody asked it to, or slows the site down.

**Two kinds of broken link, in one list.** An *address* leads nowhere, and readers get an error page. A *missing post* is a link Teme keeps by the post's ID: when the post isn't there, Teme shows the words with no link, so readers lose the link without anyone noticing. Teme SEO is for search engines, and Postlinkly is a paid plugin, so neither is where people should have to look for these.

## Decided with the owner

- The name is Linkmend.
- It is a plugin of its own, not part of Teme SEO.
- It adds to Teme's own redirects and has no redirect system of its own.
- The screen is the one drawn in `workshop/Demo/linkmend.html`.
- Gaps in Teme are filed and waited for, never worked around.
- Links to deleted and unpublished posts are Linkmend's job (28/12/2026).

## Approaches

**How a link is found to be broken**

| Approach | Trade-off |
|---|---|
| **Keep a record of links; ask Teme what each address answers (chosen)** | Fast, nothing sent over the network, no false alarms from slow pages. Waits for #1912 |
| Request each page, as the WordPress plugins do | Thousands of requests to the site itself, and timeouts look like broken links |
| Compare with the list of published posts | Possible today, but calls category pages, redirects and old files broken |

**How the screen is drawn**

| Approach | Trade-off |
|---|---|
| **A page of Linkmend's own, made with Teme's kit (chosen)** | Can show what a fix will change before it happens. Asks for `admin.code`, which lets a plugin run its own code in the admin |
| Teme's ready-made plugin tables | Less code and one permission fewer, but an action runs with at most a confirmation, and can't show the articles first |

The owner chose the screen by approving the drawing. The first choice follows from #1863, which asks for Teme's own answer.

## What waits for Teme

| Issue | What it gives | What waits |
|---|---|---|
| temecms/teme#1912 | What the site answers at one of its own addresses, whether a redirect there is off or waiting, and whether a redirect is one someone added or Teme's own for a moved post or an old file | Everything about addresses, redirects included |
| temecms/teme#1418, **for publishing as well as changing** | A change, or a publish, is refused when the article has moved on since it was read | "Change the link" and "Take the link out" |
| temecms/teme#1913 | Whether an address on another site still works | The second step only |

Two of these details were added as comments on 28/12/2026: on #1912, telling the kinds of redirect apart; on #1418, covering `publish()` as well as `change()`, because it publishes whatever revision is newest at that moment.

Without #1418, someone who saves in the moment while Linkmend works on the same article could have that edit overwritten or published. The gap is small, but the promise above is that it never happens, so the two choices that change articles stay "Coming soon" until it lands. Redirects don't touch articles and don't wait for it.

So it comes in three parts, each a working product:

1. **Missing posts.** Needs nothing new from Teme. The list, "All links", "Ignored", the settings, and "Open in the editor" for each article.
2. **Addresses,** when #1912 lands: they join the list, with suggestions, "Send readers on" and "Sent on".
3. **Changing articles,** when #1418 lands: "Change the link" and "Take the link out", for both kinds.

If #1418 lands first, parts 2 and 3 swap. A part that isn't ready is marked "Coming soon" where it will stand, can't be used, and has a short comment in the code naming the Teme issue it waits for (the owner's decision, 28/12/2026). Each part asks only for what it uses, so an administrator agrees again when a part adds something.

Linkmend asks Teme through one small class of its own. Everything else can be built and tested before #1912 lands, with a stand-in for that class in the tests only. The plugin never ships with a guess in its place.

## Finding links

Linkmend reads the published body of every item a visitor can open (`ContentReader::published()`, then `ItemBodyReader::body()`). It takes:

- links on words, in paragraphs, headings, lists, tables, quotes and captions; words split by bold or italic inside one link are one link;
- a picture's link and a button's address;
- links inside imported markup blocks. These are listed, but Linkmend can't change them: the article is skipped with "Inside an imported block. Change it in the editor."

Of addresses, it keeps only those on this site: a path starting `/`, or a full address on the site's own host, with or without `www.`, http or https. It also takes links by ID to posts and pages (`teme:content/…`). Links by ID to a category, a person or a file are left out until Teme lets a plugin ask about them (#1771). It leaves out `#` places on the same page, `mailto:`, `tel:` and everything else.

**One address, however it is written.** For grouping, an address loses its host, its `#` part, and any `utm_` parameters, `fbclid` and `gclid`; the path is decoded, lower-cased and loses its end slash, as Teme's redirects do. The rest of the query stays, so `/shop/?page=2` is its own address. The list shows the form most articles use.

**Keeping up**

| When | What happens |
|---|---|
| The plugin is enabled | A job reads the whole site |
| An item is published, or published again | It is read again, about a minute later, and links to it by ID stop being broken |
| An item is unpublished, trashed, deleted or made private | Its links leave the record, and every link to it, by address or by ID, is checked again |
| Linkmend adds or removes a redirect | That address is checked at once |
| Every day, or as often as the settings say | Every published item is read again, and every address is checked again. Teme's list of items doesn't say which changed, and an import announces nothing, so all are read; an item whose revision is the same is left as recorded |
| "Check again" | The same, now |

Reading is a long job, 2,000 items a run, each queuing the next: shorter runs would fill Tools › Jobs with a line for every hundred articles. On a site of 6,656 articles a check took five and a half minutes. An item too large to read in one piece is counted and named in the job's closing line. The daily check catches what no hook announces, such as a redirect someone deletes or an address pattern changed in Settings.

## Checking an address

Teme's answer decides the state:

| Teme answers | State | Where it shows |
|---|---|---|
| A page | Opens | All links |
| A redirect someone or a plugin added | Sent on | Sent on |
| Teme's own redirect, for a post that moved or an old file | Opens | All links |
| Nothing, or gone (410) | Broken | Broken |
| Nothing, but a redirect is off or waiting | Broken, with a note | Broken; no "Send readers on", and a link to Tools › Redirects |
| Don't know | Couldn't check | All links only. Never listed as broken |

**Old WordPress addresses on the home page,** such as `/?p=4182`, `/?page_id=12` and `/?cat=3`, are the one case Linkmend decides itself. Teme ignores the query and answers with the home page, so the reader never gets the post the link promised. Linkmend lists these as broken, with "Opens your home page instead". Teme can't redirect them, so the link itself has to change. If Teme later sends them on (#213), its answer is used.

## Checking a link to a post

A post Linkmend has read as published and public is fine. For any other, the job asks for its draft as the administrator it runs for (`ContentReader::draft()`), and keeps only the state:

| The post is | Shown as |
|---|---|
| A draft, in review or scheduled | Not published |
| Private | Private: only people signed in can open it |
| Published, behind a password | Not listed: readers can open it with the password |
| Published, but with no page of its own | No page |
| Not found, or in the trash | Deleted |

The list shows the title the post had when it was last public, which Linkmend keeps for this. One it never saw public reads "A post that was never public", because its title may not be everyone's to see. Every link to one post is one row, like an address.

## Suggestions

Plugins can't use Teme's search, so Linkmend compares words itself, with no AI and no network:

1. Take the last part of the broken path, split it into words, and drop years, numbers and very common words.
2. Compare them with the words of each published item's address and title, in the same language when the path names one.
3. Suggest the best match only when at least two words match, at least 60% of the words in both are shared, and no other item scores the same.

Suggestions are for addresses only; for a missing post, someone picks the new one. Otherwise it says "No close match". `/?p=4182` never gets one, as it holds no words. A suggestion is never used without someone choosing it. The two numbers are a starting point: before release they are tried on balafama's own broken addresses, and a wrong suggestion counts as worse than none.

## The screen

As drawn in `workshop/Demo/linkmend.html`. The black bar at its top is the demo's own.

- **Summary:** how many links open, are sent on and are broken, with "Review suggestions".
- **Broken:** the most linked first, 50 a page, with search. Each row has the address or the missing post, what happened, the articles, the suggestion, and Fix, Ignore and "Send readers on". A filter shows addresses or missing posts alone.
- **Sent on:** broken addresses in articles that a redirect now answers, and every redirect Linkmend added, even when no article uses the address any more. "Added by" reads Linkmend, or "Someone else", because Teme doesn't tell a plugin who.
- **All links** and **Ignored**.
- **Settings:** Teme's own settings page for the plugin.

First visit, before the first check ends: "Reading your articles", with how far it is. The page's filters, its page number and the open Fix panel are in its address, so Back works and a link to one address can be shared. A Fix panel shows up to 100 articles, then how many more.

**In the menu** Linkmend's line reads "Linkmend", as every plugin's line carries its name; the page's heading is "Broken links". It is reached from Plugins, and each person can add it to their own menu. It doesn't ask for a line in everyone's menu.

## The fixes

**Send readers on.** Adds a 301 through `RedirectWriter::add()` to the chosen post's address, which Teme keeps as the post itself, so it follows the post if that address changes. The note reads "Broken link found by Linkmend". Any published post or page can be picked, with or without a suggestion. Teme's refusals are shown in Teme's own words. Undo removes that redirect. It isn't offered for an address with a `?`, because Teme redirects paths only, nor for a missing post, because such a link has no address.

**Open the post.** For a post that isn't published, Fix also links to it in the editor. Publishing it brings every link to it back, with no article changed.

**Change the link.** In every article that holds the link, the link becomes a link to the chosen post by ID. A `#` place or a query on the old link is dropped, because the new post may have no such place.

**Take the link out.** The link goes and the words stay. A picture stays without its link. A button is skipped, because a button with no address is nothing: "This is a button. Change it in the editor."

**On several at once:** use the suggestions (redirects), take the links out, or ignore. Each asks first, with the numbers.

**Sent on** offers "Change the links too", which works as "Change the link" and keeps the redirect. It is offered only when the redirect leads to a published post or page Linkmend has read. One that leads to a category, a file or another site shows only where it goes.

### Changing an article safely

"Change" and "Take out" run as a job for the person who asked, 20 articles a run. For each article:

1. Read the published body and the working draft. **If they aren't the same revision, skip it:** "Has unpublished edits". Skip it too when it is in review or has an update scheduled.
2. Change every link in the body to this address or post. Change nothing else.
3. Save, naming the revision that was read, then publish, naming the revision just saved (#1418). If either is refused because the article moved on, skip it: "Someone just changed this article".

Teme checks that person's own rights on every article. One they may not edit or publish is skipped: "You can't change this article". If the save goes through and Teme then refuses to publish, the article is listed as "Changed, but not published yet".

The address stays on the Broken list with only the articles that were skipped, each with its reason. The job tells the person how many were changed and skipped. The job is safe to run twice: an article already changed no longer holds the address.

There is no Undo for changed articles. Each keeps its earlier version, which can be restored in the editor. Publishing again keeps the article's publish date, but moves the date it was last changed, and tells other plugins, such as Pings and Apple News, that the article was updated. The confirmation says so: "12 articles will be published again."

**Ignore** hides an address from Broken and from the summary until someone chooses "Stop ignoring". It changes nothing on the site.

## Who can use it

One permission, "Find and fix broken links", given to editors; administrators always have it. Changing an article also needs that person's own right to it, as above. A redirect is added by the plugin, so anyone with this permission can add one; editors can already do that in Teme.

What the plugin asks for when it is enabled:

| Asks for | Why |
|---|---|
| `content.read` | Read published articles and hear when they change |
| `content.write` | Change or take out links |
| `redirects` | Add redirects, and remove its own |
| `jobs` | Read, check and fix in the background |
| `admin.code` | Draw its own page |

The first version asks for no network access. If #1912 comes with a capability of its own, that is added.

## Settings

- **Check every:** day (default) or week.
- **Never list these addresses:** one a line, with `*` for anything, such as `/shop/*`. For whole groups; "Ignore" is for one.

## What it stores

| Table | Holds |
|---|---|
| `linkmend_items` | Each item read: its ID, title, address, language, the revision that was read, and whether it is still public. A row stays after its post goes while a link still leads to it |
| `linkmend_addresses` | Each address, or missing post, once: its state, suggestion, whether it is ignored, and when it was first found broken and last checked |
| `linkmend_checks` | Each check of the whole site: when it started and ended, and how far it got. The last ten are kept |
| `linkmend_links` | Each link: its item, its address, its words, the sentence around it, and why it was last skipped |

No draft text or draft title is ever stored. The tables can be rebuilt by reading the site again, except for what is ignored. Removing the plugin's data drops them; the redirects stay, because they are the site's.

## The second step: other sites

Built only after #1913. The same screen gains more reasons under "What happened" and more filters, as drawn under "Later" in the demo.

- An address is asked again on another day before it is called broken: three failures over at least three days.
- **Broken:** not found, gone, no such site, or a certificate browsers refuse.
- **Couldn't tell:** blocked, needs a login, too slow, too many requests, or the other site's own error. These are never called broken.
- Redirect isn't offered, because Teme redirects only this site's addresses.

It gets its own short design when #1913 is settled.

## Testing

- Finding links: each kind above, links split by formatting, each way of writing one address, and each kind left out.
- Changing links: only the chosen address changes, and the rest of the document is the same to the byte once encoded.
- Skipping: unpublished edits, in review, scheduled, no rights, an imported block, a button. Each writes nothing.
- Missing posts: each state above, a post published again, and one never public.
- States: each of Teme's answers, "don't know" above all, and the old WordPress addresses.
- Suggestions: a list of real old addresses with the right answer, or none.
- Jobs: running twice changes nothing more; a cancelled run stops cleanly.
- By hand on balafama: the whole path on desktop and phone, in light and dark, by keyboard. Read-only first; any fix that changes balafama's real articles is agreed with the owner before it is run.

Tests run against their own database, `linkmend_test`, never `balafama`, as the workshop's rules say.

## Left to the builder

Class names, indexes, the exact list of common words, how the page's script is split, and the wording of small messages, within Teme's writing rules.

The package is `krafty-sprouts/linkmend`, in its own Git repository like the other plugins. `requires.teme` names Teme's developer kit, not Teme: `^1.30` for the first part, then the first kit that holds what each later part needs.
