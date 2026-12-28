<img src="art/icon.png" width="96" height="96" alt="">

# Linkmend for Teme

Finds links in your published articles to posts that were deleted or aren’t published.

When a post goes, Teme shows the words that linked to it with no link, so nobody notices. Linkmend lists those links, says what happened to each post, and opens every article that holds one.

![The Broken links page: 37 of 1,284 links are broken, listed with what happened to each post](art/list.png)

## What it does

- **Checks the whole site** every day or every week, and whenever you choose **Check again**.
- **Keeps up as you work:** publishing an article checks it about a minute later. Unpublishing, trashing or restoring a post updates the links to it at once.
- **Says what happened:** deleted, not published, private, or with no page of its own.
- **Shows where:** each article, and the sentence around the link.
- **Ignores** what you don’t want listed, until you say otherwise.

Publish a post again, and every link to it comes back with no article changed.

## Coming soon

Each of these waits for something in Teme, and is marked “Soon” on the page:

- Dead addresses, such as old links an import brought, with a suggestion and a redirect for each.
- Changing a link, or taking it out, in every article at once.
- Links to other sites.

## What it asks for

| Permission | Why |
|---|---|
| Read content | To read published articles and hear when they change |
| Background jobs | To check the site without making anyone wait |
| Its own admin page | To draw the Broken links page |

Linkmend changes no article and sends nothing out of your site. It keeps the titles of public articles, the links to your own posts and the words around them, in tables of its own. It never keeps a draft’s title or words. Removing the plugin’s data deletes all of it.

Editors and administrators can open it, from **Plugins › Linkmend**.

## What it doesn’t see

- Links in menus, comments, category descriptions and people’s bios.
- Links to a category, a person or a file.
- Articles over 1 MB, which Teme doesn’t hand to plugins. A check names them in **Tools › Jobs**.
- The title of a post that was gone before Linkmend was turned on. It shows the linked words instead.

## Requirements

Teme with developer kit 1.30 or later.

## Licence

GPL-2.0-or-later. Made by [Krafty Sprouts Media, LLC](https://kraftysprouts.com).
