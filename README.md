# Fishionary

A searchable glossary table for Joomla, built from one or more CSV files. Part of the Chaotic Fish Design tools.

- Search as you type, with the words you typed highlighted and the best matches (exact term, then terms that start with it) listed first.
- A jump-to-letter bar, kept in view while the table scrolls.
- A simple table: the term in bold, then whichever of Meaning, Definition and Related terms your file has.
- Long definitions are cut at a limit you set and expand in place with **More**.
- Related terms that are also entries become links that jump to them.
- Two looks: **Corporate** (the default: flat, neutral, thin rules, follows the site's light or dark theme) and **Classic** (the original teal look).
- Every entry has its own link (`#fsn1-ato`), so you can point someone straight at a term.
- The full table is real HTML from the server, so it works without JavaScript (the search and More button need it).

**Version 0.2.0 (beta).** Joomla 5 or 6, PHP 8.2 or newer. Prefix `fsn-`. Element `mod_fishionary`.

## Install

1. Download `mod_fishionary-0.2.0.zip`.
2. System → Install → Extensions → upload the zip.
3. Put your CSV file in the site's `files` folder (or anywhere inside the site folder).
4. Content → Site Modules → New → **Fishionary**. Set **CSV files**, pick a position (or leave the position empty and load it from an article, see below), and publish.

Updates come through System → Update → Extensions once the site has the Chaotic Fish Design update server.

## Your CSV

One header row, then one entry per row. Any of these layouts work:

| Acronym | Meaning | Definition | Related terms |
|---|---|---|---|
| ATO | Authority to Operate | Formal permission for a system to run. | RMF; POA&M |

| Term | Definition |
|---|---|
| Cache | A nearby copy of data kept so it can be fetched faster. |

- **Header names are matched, not their order.** Term is also read from *Acronym, Abbreviation, Word, Name, Entry*. Meaning from *Expansion, Stands for, Full form*. Definition from *Description, Explanation, Details*. Related from *Related terms, See also, See*. Other columns are ignored.
- **The column titles on the page are your header text**, so a file headed *Acronym* shows *Acronym*.
- A column that no entry fills (for example Related terms) is left out of the table.
- If no header is recognised, the column order is used (term, [meaning], definition, [related]) and a Super User sees a note.
- **Related terms** are separated by a semicolon or a `|`. Commas are not separators unless you change that setting, because a term can contain one.
- **Encoding and separators:** UTF-8 (with or without the byte order mark) and Excel's plain "CSV" (Windows-1252) are both read. Commas, semicolons and tabs are detected from the header row.
- Entries are sorted A to Z automatically (numbers first, accents ignored: *École* is under E). A term that starts with a symbol, such as `(U)`, is placed by its first letter or digit.
- Plain text only. Anything that looks like HTML is shown as written.
- Rows with no term are skipped. Exact duplicate rows (same term, meaning and definition) are dropped; the same term with a different definition is kept, and gets its own link.
- Files over 10 MB are skipped.

### More than one file

Put one path per line in **CSV files**:

```
files/glossary/network.csv
files/glossary/security.csv
```

or let a pattern pick up everything in a folder:

```
files/glossary/*.csv
```

All files are merged into one glossary. Each file is matched by its own header names, so the files should share the same headers, but the columns can be in a different order. Paths are from the site folder, may not contain `..`, must end in `.csv`, and must stay inside the site folder.

## Settings

| Setting | Default | What it does |
|---|---|---|
| CSV files | `files/glossary.csv` | One path per line; `*` allowed. |
| Look | Corporate | Corporate or Classic (teal). See "Looks" below. |
| Related terms are separated by | Semicolons or `\|` | Add commas only if your file uses them. |
| Definition length limit | 200 | Longer definitions are cut near this many characters and get a **More** button. 0 never cuts. A definition only slightly over the limit (under 20 characters over) stays whole. |
| Search box | Yes | Filter as you type. |
| Best matches first | Yes | While searching, exact and starts-with matches on the term come first. Off keeps A to Z. |
| Highlight search words | Yes | Marks what you typed. A hit that is hidden by the cut opens that definition for you. |
| Show the entry count | Yes | "12 of 1,000 entries". When off it is still read out to screen readers. |
| Jump-to-letter bar | Yes | A to Z links; letters with no entries are greyed out. Clicking one during a search clears the search. |
| Link related terms | Yes | A related term that is also an entry becomes a link. |
| Keep the search and letters in view | Yes | Sticky bar. Not used on screens narrower than 600 px. |
| Distance from the top (px) | 0 | Raise it if your site has a fixed header that would cover the bar. |

Joomla's own module settings apply as usual: **Access** (who sees it), **Position**, **Pages**, and **Caching** (worth turning on for a long glossary).

## Looks

**Corporate** (default) is flat and restrained: your template's own type, thin grey rules, a light grey header band, square corners (2 px), a navy accent used only for the header rule and the letter buttons' hover, a soft yellow for search hits, and a thin accent bar at the left of the row under the pointer. Nothing is tinted behind text, so links keep their contrast. It reads the site's Bootstrap colours, so a dark theme (`data-bs-theme="dark"`) gives a dark table with no extra CSS.

**Classic** is the original look: teal letter buttons and group bars, rounder corners, bright yellow hits.

### Overriding the look

Both looks are made of custom properties on the `.fsn` wrapper, so a few lines in the site's CSS restyle the whole table without touching the module. For example, to use a company blue:

```css
.fsn{--fsn-accent:#005a9c;--fsn-radius:0}
```

| Property | What it colours |
|---|---|
| `--fsn-accent` | the rule under the table header and the letter buttons' hover fill (white text sits on it, so keep it dark) |
| `--fsn-bg` | the page behind the sticky bar and the search box |
| `--fsn-line` | row rules, the sticky bar's bottom rule and the letter buttons' outline |
| `--fsn-field-line` | the search box outline (keep at least 3:1 against `--fsn-bg`) |
| `--fsn-head-bg` | the table header band |
| `--fsn-group-bg`, `--fsn-group-ink` | the A, B, C... group bars |
| `--fsn-hover` | the bar at the left of the row under the pointer (`transparent` turns it off) |
| `--fsn-flash` | the lines around an entry you jumped to (default: the accent) |
| `--fsn-hit-bg` | the highlighter behind search hits (text stays black) |
| `--fsn-key-bg`, `--fsn-key-ink`, `--fsn-key-line` | the letter buttons at rest |
| `--fsn-key-hover-bg`, `--fsn-key-hover-ink` | the letter buttons on hover |
| `--fsn-focus` | the keyboard focus ring (default: the text colour) |
| `--fsn-radius` | the corner radius of the search box and letter buttons |
| `--fsn-muted` | the entry count |

## Using it inside an article

Give the module no position, note its ID in the module list, and put this in the article:

```
{loadmoduleid 123}
```

The article's Access level then controls who can read the page, and the module's own Access level is a second lock.

### Keeping the CSV itself private

The module reads the file from the server's disk, so visitors never need to download it. But a CSV in `files/` can still be opened by anyone who knows its address, which would bypass the article's access level. To block that, put the CSVs in their own folder (for example `files/glossary/`) and add a file called `.htaccess` in that folder:

```
Require all denied
```

The module keeps working. This works on Apache and LiteSpeed; Nginx needs its own rule. Test it: opening the CSV's address in a browser should give a "forbidden" page.

## Wording

Every word Fishionary adds comes from the language file. Change any of them in System → Language Overrides (search for `MOD_FISHIONARY`).

## For developers

- Everything uses the `fsn-` prefix: classes (`.fsn`, `.fsn-bar`, `.fsn-table`, `.fsn-row`, `.fsn-term`, `.fsn-hit`), custom properties (`--fsn-accent`, `--fsn-bg`, `--fsn-line`, `--fsn-top`, `--fsn-bar`) and data attributes (`data-fsn-*`).
- Events (they bubble from the `.fsn` element): `fishionary:search` with `{query, count}` and `fishionary:jump` with `{id, term}`.
- Anchors: each entry's row is `#fsn<moduleId>-<term>` (for example `#fsn123-ato`; a repeated term gets `-2`), each letter group is `#fsn<moduleId>_letter_A` (`_0` for numbers and symbols).
- Where the entries come from is one function (`loadEntries` in `FishionaryHelper`). It returns plain arrays (term, meaning, definition, related), so a database source can replace the CSV reading without changing the table, script or styles. Planned, not built.
- Size: a 1,000-entry glossary with a quarter of its definitions long is about 600 KB of HTML, about 80 KB once gzip is on (long definitions are written twice so the page works without JavaScript). Make sure gzip is on and turn on module caching.

## Changelog

### 0.2.0 (beta, 2026-12-04)

- New **Look** setting. **Corporate** is the new default: flat and neutral, with thin rules, a grey header band, square corners, a navy accent, a quieter highlight and a hover bar, and it follows the site's light or dark theme. **Classic** keeps the 0.1.0 teal look.
- The stylesheet is now one structure driven by `--fsn-*` custom properties (listed in the README), so a site can restyle it with a few lines of its own CSS.
- The keyboard focus ring uses the text colour in Corporate (clear in light and dark), and the entry count uses the theme's muted text colour.
- An entry you jump to is now marked with two thin lines and a bar at its left edge (in both looks) instead of a yellow tint, so link colours never lose contrast.
- A letter group that has no entries is greyed without the dashed outline.

### 0.1.0 (beta, 2026-12-04)

- First release: table from one or more CSV files, search as you type, best matches first, highlighted words, jump-to-letter bar, expandable long definitions, related-term links, per-entry links, install check for missing files.

## Test checklist

1. Install the zip on a test site (Joomla 5 and 6 if you can). The Update Sites list should gain "Chaotic Fish Design" once the first update-server version is released.
2. Upload a CSV to `files/`, create the module, publish it. The table, search box and letters show.
3. Type a known acronym: it is first in the list and highlighted. Type a word from a meaning: that entry appears. Press Esc: the full list returns.
4. Click a letter, then a related term: the page lands just below the sticky bar and the row flashes.
5. Find a long definition: **More** opens it, **Less** closes it. Search for a word near its end: it opens by itself and closes when you clear the search.
6. Add a second CSV with the same headers and list both paths: entries merge into one A to Z list.
7. Save the CSV from Excel as "CSV" and as "CSV UTF-8": accents look right in both.
8. Put the module in an article with `{loadmoduleid N}` and set the article to Registered: a logged-out visitor cannot see it. Add the `.htaccess` file and check the CSV address gives "forbidden".
9. Turn each setting off in turn: the matching part disappears and nothing else breaks. Switch **Look** between Corporate and Classic and reload.
10. On a Bootstrap 5.3 site, switch the theme to dark: the Corporate table goes dark with readable text, rules and hover. View on a phone: the rows stack with labels, and nothing scrolls sideways.
11. Tab through: search box, letters, More buttons and related links all show a visible focus ring.
12. Point CSV files at a missing path: a Super User sees a note, other visitors see nothing.

## License

GNU General Public License version 2 or later. See `LICENSE.txt`.
