# Findings: what Linkmend waits for in Teme

| Issue | What is missing | What Linkmend does until then |
|---|---|---|
| [temecms/teme#1912](https://github.com/temecms/teme/issues/1912) | A plugin can’t ask what the site answers at one of its own addresses | Leaves out links kept as an address; “Dead addresses” and “Sent on” are marked Soon |
| [temecms/teme#1418](https://github.com/temecms/teme/issues/1418) | A change, or a publish, made from an older revision isn’t refused | Changes no article; “Change the link” and “Take the link out” are marked Soon, and each article opens in the editor |
| [temecms/teme#1913](https://github.com/temecms/teme/issues/1913) | A plugin can’t check an address on a site it didn’t name in advance | “Links to other sites” is marked Soon |
| [temecms/teme#1771](https://github.com/temecms/teme/issues/1771) | A plugin can’t ask where a link by ID to a category, a person or a file leads | Leaves those links out |
| [temecms/teme#1916](https://github.com/temecms/teme/issues/1916) | A job queued after a scheduled publish has no person, though the handbook says it runs as the administrator | Reads the article anyway; a linked post it can't tell about waits for the next check |
| [temecms/teme#213](https://github.com/temecms/teme/issues/213) | `/?p=123` opens the home page instead of the post | Nothing yet: it joins dead addresses |

Two things to know, not filed:

- **`ReadRefused` doesn’t say why.** An article too large to read and one that isn’t public are refused alike, so Linkmend asks for the article’s card to tell them apart. A deleted post and one the person may not edit are refused alike too, so only a person who may manage Linkmend is believed.
- **A job runs as whoever caused it.** After an author publishes, `read-item` runs as that author; after a scheduled publish, as nobody. That is why states come from hooks wherever they can.
