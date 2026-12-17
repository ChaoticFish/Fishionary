# Fishionary

A searchable glossary table for Joomla, built from one or more CSV or JSON files. Part of the Chaotic Fish Design tools.

- Search as you type, with the words you typed highlighted and the best matches (exact term, then terms that start with it) listed first.
- A jump-to-letter bar, kept in view while the table scrolls.
- A simple table: the term in bold, then whichever of Meaning, Definition and Related terms your file has.
- Long definitions are cut at a limit you set and expand in place with **More**.
- Related terms that are also entries become links that jump to them.
- Eight looks: **Corporate** (the default: flat, neutral, thin rules), **Classic** (the original teal look), **Simple**, **Elegant**, **Civic** and **Friendly**, plus the two Chaotic Fish Design looks: **Clean Chaos** (cream paper in an inked box) and **Appropriate Chaos** (the loud one: tilted colour cards, always cream paper). Every look except Appropriate Chaos follows the site's light or dark theme.
- The letters can run across the top or down the left or right side.
- An **Export** button (CSV, JSON, Print) that you can limit to an access level or switch off.
- Optional **striped rows**, and a soft **row highlight** (an accent bar on the left that fades in, with a faint tint) for the row under the mouse or holding keyboard focus.
- Optional **visitor choices**: a **View** button where visitors pick their own look, light or dark, and letter position, from the options you tick. Remembered in their browser.
- CSV and JSON files, mixed freely.
- Every entry has its own link (`#fsn1-ato`), so you can point someone straight at a term.
- The full table is real HTML from the server, so it works without JavaScript (the search and More button need it).

**Version 0.6.0 (beta).** Joomla 5 or 6, PHP 8.2 or newer. Prefix `fsn-`. Element `mod_fishionary`.

## Install

1. Download `mod_fishionary-0.6.0.zip`.
2. System → Install → Extensions → upload the zip.
3. Put your CSV or JSON file in the site's `files` folder (or anywhere inside the site folder).
4. Content → Site Modules → New → **Fishionary**. Set **Glossary files**, pick a position (or leave the position empty and load it from an article, see below), and publish.

Updates come through System → Update → Extensions once the site has the Chaotic Fish Design update server.

## Your files

### CSV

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

### JSON

A `.json` file is read the same way, with the same header names and the same rules. These shapes work:

```json
[
  {"Acronym": "ATO", "Meaning": "Authority to Operate", "Definition": "Formal permission to run.", "Related terms": ["RMF", "POA&M"]},
  {"Acronym": "RMF", "Definition": "A process."}
]
```

- **A list of objects** (above). Key names are matched like CSV headers and **case does not matter** (`Term` and `term` are one column). Use the same key names in every entry. Related terms can be a list or one string separated by `;`.
- **A list of lists**, where the first list is the header: `[["Term","Definition"],["Cache","A nearby copy."]]`.
- **An object that holds the list** under `entries`, `terms`, `glossary`, `items`, `data`, `rows`, `records` or `definitions`: `{"entries": [ ... ]}`.
- **An object keyed by term**: `{"Cache": "A nearby copy.", "Bandwidth": {"meaning": "Capacity", "definition": "How much data."}}`. A plain string is the definition.
- UTF-8 (with or without a byte order mark) is expected. A file that is not valid JSON is skipped, and a Super User sees a note with the reason.
- To go the other way, **Export → Download JSON** writes a file in the first shape, which this module reads back.

### More than one file

Put one path per line in **Glossary files**:

```
files/glossary/network.csv
files/glossary/security.csv
```

or let a pattern pick up everything in a folder:

```
files/glossary/*
```

CSV and JSON files can be listed together. All files are merged into one glossary. Each file is matched by its own header names, so the files should share the same headers, but the columns can be in a different order. Paths are from the site folder, may not contain `..`, must end in `.csv` or `.json`, and must stay inside the site folder. A pattern quietly skips other kinds of file in the folder.

## Settings

| Setting | Default | What it does |
|---|---|---|
| Glossary files | `files/glossary.csv` | One path per line; `*` allowed; CSV and JSON. |
| Look | Corporate | Corporate, Classic, Simple, Elegant, Clean Chaos, Appropriate Chaos, Civic or Friendly. See "Looks" below. |
| Related terms are separated by | Semicolons or `\|` | Add commas only if your file uses them. |
| Definition length limit | 200 | Longer definitions are cut near this many characters and get a **More** button. 0 never cuts. A definition only slightly over the limit (under 20 characters over) stays whole. |
| Search box | Yes | Filter as you type. |
| Best matches first | Yes | While searching, exact and starts-with matches on the term come first. Off keeps A to Z. |
| Highlight search words | Yes | Marks what you typed. A hit that is hidden by the cut opens that definition for you. |
| Show the entry count | Yes | "12 of 1,000 entries". When off it is still read out to screen readers. |
| Jump-to-letter bar | Yes | A to Z links; letters with no entries are greyed out. Clicking one during a search clears the search. |
| Letters go | Across the top | Across the top, or in a column down the left or right side. On screens narrower than 600 px a side column becomes a row above the table. |
| Link related terms | Yes | A related term that is also an entry becomes a link. |
| Keep the search and letters in view | Yes | Sticky bar. Not used on screens narrower than 600 px. |
| Distance from the top (px) | 0 | Raise it if your site has a fixed header that would cover the bar. |
| Colour mode | Match the site | Match the site follows its light or dark theme (`data-bs-theme`). Light or Dark fixes the table to that mode whatever the page does. |
| Striped rows | No | Every other entry gets a very faint grey band, restarting under each letter. |
| Row highlight | Yes | The row under the mouse or holding keyboard focus gets a 4 px accent bar on its left edge and a faint tint, fading in over a quarter of a second (no fade for visitors who ask their device to reduce motion). Off removes it; the marker on a row you jump to stays. |
| Hidden fish | Yes | A playful reply to a couple of search words when nothing matches. Off removes it. |
| Let visitors choose (Visitor choices tab) | No | Adds the **View** button. See "Visitor choices" below. |
| Looks / Colour modes / Letter positions a visitor may pick | all ticked | Checkboxes. Your own default is always offered too. |
| Let visitors turn striping on or off | Yes | Adds a **Striped rows** checkbox to the View menu (only when **Let visitors choose** is on). |
| Remember the visitor's choices | Yes | In their browser only; applies to every Fishionary on the site. |
| Export button (Export tab) | Yes | Shows **Export** above the table. |
| Who sees the Export button | Public | An access level. Only people in it see the button. |
| Download file name | `glossary` | For the CSV and JSON downloads. |

Joomla's own module settings apply as usual: **Access** (who sees it), **Position**, **Pages**, and **Caching** (worth turning on for a long glossary).

## Looks

All eight share one structure. Seven of them follow the site's Bootstrap colours, so a dark theme (`data-bs-theme="dark"`) gives a dark table with no extra CSS; Appropriate Chaos is the exception and is always cream paper. Nothing is tinted behind a link, so links keep their contrast. Corporate and Classic are in the main stylesheet; the other six are in a second file that loads only when one of them is chosen.

- **Corporate** (default): flat and restrained. Your template's own type, thin grey rules, a light grey header band, square corners (2 px), a navy accent used only for the header rule and the letter buttons' hover, a soft yellow for search hits, and a thin accent bar at the left of the row under the pointer.
- **Classic**: the original look. Teal letter buttons and group bars, rounder corners, bright yellow hits.
- **Simple**: adds nothing of its own. Your template's borders and greys, no colour accent. Pick it when the template already styles tables well.
- **Elegant**: serif headings and terms, small capitals in the header, an underline-only search box, letters as plain links, and lots of air. A slate-blue accent.
- **Clean Chaos** (called **Chaotic** before 0.6.0): Chaotic Fish Design with the volume down. Cream paper in an inked box with a hard purple shadow, orange letter keys with a hard shadow, purple handwriting for terms and purple group bars. It follows a dark page. The handwriting font is Caveat if your site already has it, otherwise the system's handwriting face (nothing loads from outside).
- **Appropriate Chaos**: the loud one. Always cream paper (`#f8f0ea`) with ink (`#1f1f1c`), even on a dark page or with Colour mode set to Dark, so it reads as a sheet of paper laid on the page. Each letter group is its own card with a 3 px ink border, a hard offset shadow and a header that cycles orange, purple, teal and yellow. The search bar is an ink bar with paper text, the letters are paper pills with coloured shadows, terms are in handwriting and column headings in a monospace face. Related links get a wavy underline. The cards and letter buttons sit at a slight angle (under 0.6 degrees) that straightens on hover and focus; it never moves, and nothing is animated when the visitor's device asks to reduce motion. Fonts come through `--font-voice` (Caveat), `--font-mono` (Space Mono) and `--font-ui` (Atkinson Hyperlegible) if your site defines them, with plain system fallbacks otherwise; nothing loads from outside. On phones the cards become plain bordered boxes, and printing drops the tilt and shadows. Technical note: the cards are the table's own `tbody` groups (the table stays a table); the shadows use `filter: drop-shadow`, and the gap between cards is a generated empty row.
- **Civic**: plain-spoken and sturdy, in the style of government service sites. Larger text, bold terms, 2 px dark outlines, a thick rule under the header, group bars with a thick blue edge and large letter targets.
- **Friendly**: rounded and soft. Pill-shaped letter keys and search box, tinted group bars and a teal accent.

### Overriding the look

Every look is a set of custom properties on the `.fsn` wrapper, so a few lines in the site's CSS restyle the whole table without touching the module. Each look has its own class (`fsn--corporate`, `fsn--classic`, `fsn--elegant` and so on), so name it to win over the look's own values. For example, to use a company blue in the Corporate look:

```css
.fsn.fsn--corporate{--fsn-accent:#005a9c;--fsn-radius:0}
```

In dark mode the look's own dark values apply from `[data-bs-theme="dark"] .fsn--<look>`; give your own dark override the same selector.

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
| `--fsn-radius` | the corner radius of the search box and the Export menu |
| `--fsn-key-r` | the corner radius of the letter and Export buttons (default: `--fsn-radius`) |
| `--fsn-bw` | the width of the search box and key outlines |
| `--fsn-head-rule` | the thickness of the rule under the table header |
| `--fsn-pad-y` | the up and down padding of table cells |
| `--fsn-shadow` | a shadow behind the letter and Export buttons (default: none) |
| `--fsn-font-head` | the font of terms and group letters (default: the template's) |
| `--fsn-ink`, `--fsn-size` | the text colour and size of the whole table (default: inherited) |
| `--fsn-muted` | the entry count |

Clean Chaos also keeps the class `fsn--chaotic` next to `fsn--cleanchaos`, so CSS you wrote for the old name still applies. Appropriate Chaos is built from fixed paper, ink and four accent colours (orange `#f77605`, purple `#721a82`, teal `#05b5c3`, yellow `#fcd602`) that were checked for contrast together, so most of its colours are written out in the look rather than read from the properties above; change them in your own CSS with the selector `.fsn.fsn--appropriatechaos` and check the contrast yourself.

## Letters on the side

**Letters go** sets the letter bar across the top (default) or as a column down the left or right side of the table. The search box and Export button stay on top. With **Keep the search and letters in view** on, the column stays in view while the table scrolls, and scrolls on its own if the window is too short to show all 26 letters. On screens narrower than 600 px it becomes a row above the table.

## Visitor choices

Switch on **Let visitors choose** (Visitor choices tab) and a **View** button appears next to Export. It opens a small menu with up to four groups: **Look** (a list), **Colours** (Match the site, Light, Dark), **Letters** (across the top, down the left, down the right) and **Rows** (a Striped rows checkbox). Under the groups, **Reset to default** returns to your settings.

- **You decide what is offered.** Tick the looks, colour modes and letter positions a visitor may pick. Appropriate Chaos ignores the colour choice (it is always paper); the menu says so. Your own Look, Colour mode and Letters settings are the starting point and are always offered, so Reset always has somewhere to go. A group with only your default left is not shown, and with nothing to choose the button does not appear.
- **Match the site** follows the template's light or dark theme (`data-bs-theme`), as before. **Light** and **Dark** fix the table to that mode and paint its own background, so a dark table on a light page (or the reverse) is readable. They set the Bootstrap colour variables inside the table only. If your template styles links with a rule more specific than `a`, related-term links may keep the template's colour in a forced mode.
- **Remembering.** With **Remember the visitor's choices** on, the choice is kept in the visitor's own browser (`localStorage`, key `fishionary:view`; nothing goes to the server) and applies to every Fishionary on the site, including other glossaries on the same page and other tabs. A saved choice that a given module does not offer is ignored by that module. Picking your default clears that part of the saved choice. Off means every page load starts from your defaults.
- The saved choice is applied when the script loads, so with a non-default choice the table can show your default for a moment first.
- Needs JavaScript; without it the table simply shows your defaults and the button stays hidden.

## Export

The **Export** button opens a small menu: **Download CSV**, **Download JSON** and **Print**. A line in the menu says what will be exported: all the entries, or only the ones matching the current search.

- The export is built in the visitor's browser from what is on the page, so it never holds more than the page shows, and no file address is exposed. It needs JavaScript (the button stays hidden without it).
- CSV opens in Excel with accents intact (it has a byte order mark), uses the table's column titles as its header, and gives full definitions even where the page shows a cut. Related terms are joined with `; `. A cell that starts with `=`, `+`, `-` or `@` gets a leading `'` so a spreadsheet will not run it as a formula (numbers are left alone).
- JSON is a list of objects with the keys `term`, `meaning`, `definition` and `related` (a list), for the columns that exist. Fishionary reads it back as a glossary file.
- **Print** uses the browser's print dialog with a clean layout: the search, letters and buttons are hidden and every definition is shown in full.
- **Who sees the Export button** picks an access level. Note that this only hides the button; whoever can see the glossary can already read every entry on the page. Switch **Export button** off to remove it.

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
- Events (they bubble from the `.fsn` element): `fishionary:search` with `{query, count}`, `fishionary:jump` with `{id, term}` and `fishionary:export` with `{format, count}` and `fishionary:view` with `{look, mode, pos, stripes}` (a visitor changed the look, colour mode or letter position).
- Anchors: each entry's row is `#fsn<moduleId>-<term>` (for example `#fsn123-ato`; a repeated term gets `-2`), each letter group is `#fsn<moduleId>_letter_A` (`_0` for numbers and symbols).
- Where the entries come from is one interface: `Source\SourceInterface::load()`, chosen in `FishionaryHelper::source()`. `Source\FileSource` reads CSV and JSON. It returns plain arrays (term, meaning, definition, related), so a database source can implement the same interface without changing the table, script or styles. Planned, not built.
- Size: a 1,000-entry glossary with a quarter of its definitions long is about 600 KB of HTML, about 80 KB once gzip is on (long definitions are written twice so the page works without JavaScript). Make sure gzip is on and turn on module caching.

## Changelog

### 0.6.0 (beta, 2026-12-16)

- **Chaotic is now Clean Chaos**, with the same styling. The old name still works everywhere it was saved: a module set to `chaotic` loads Clean Chaos, a visitor who saved `chaotic` in their browser gets Clean Chaos, and `chaos` is accepted too. The Look list keeps an entry called **Clean Chaos (old name)** so an old module does not silently fall back to Corporate. Pick **Clean Chaos** there once and save to move to the new name. Clean Chaos keeps the old `fsn--chaotic` class next to `fsn--cleanchaos`.
- **New look: Appropriate Chaos.** Always cream paper and ink, even on a dark page; every letter group is a tilted card with a hard coloured shadow and a header that cycles orange, purple, teal and yellow; ink search bar; handwriting terms; coloured letter pills; wavy related links. The tilt is static (under 0.6 degrees), straightens on hover and focus, and is eased only when the visitor has not asked to reduce motion. Phones get plain bordered cards; printing is flat. The View menu's colour choice stays, with a short note that this look is always paper.
- **If visitors could pick looks** (Visitor choices tab): saved lists that contain the old `chaotic` still offer Clean Chaos, but the Clean Chaos box appears unticked until you tick it. Tick it once and save, and also tick Appropriate Chaos if you want to offer it. Saving without ticking it drops the old value.
- **Menu fix (all looks):** when the search bar wraps so View and Export drop below the search box, the buttons now stay at the right edge, so their menus open inside the window instead of running off the left side.
- Also in this build, carried over from the 0.5.1 and 0.5.2 fixes: the module's own template now registers its stylesheet and script (so Joomla no longer needs to know them in advance), and a safety net stops an error inside the module from breaking the page. It is logged under `mod_fishionary`; only people who can manage modules see the message.

### 0.5.0 (beta, 2026-12-08)

- **Striped rows** setting (off by default), and a **Striped rows** checkbox in the View menu when visitors may choose. The stripe is a faint neutral grey (`--fsn-stripe`) that works on light and dark, restarting under each letter and from the first result while searching.
- **Row highlight** setting (on by default): the row under the mouse, or holding keyboard focus, gets a 4 px accent bar and a faint tint (`--fsn-hl-bg`) that fade in over 0.25 s. The fade is skipped when the visitor's device asks to reduce motion. The row you jump to keeps its own marker, now with the same bar and a soft fade, and works even with the highlight off.
- The Classic look now shows the accent bar on hover too (it had none before).
- With stripes or the highlight on, related-term links are nudged about 18% toward the text colour (`--fsn-link`) so they keep 4.5:1 contrast on the tint. Set `--fsn-link` yourself to change it.

### 0.4.0 (beta, 2026-12-08)

- **Visitor choices**: an optional **View** button where visitors pick their own look, colour mode (match the site, light, dark) and letter position (top, left, right). The admin ticks which alternatives are offered, sets the defaults, and can switch remembering off. Choices are kept in the visitor's browser and shared by every Fishionary on the site.
- **Colour mode** setting: Match the site (as before), Light or Dark, fixed whatever the page does.
- The letters now move between the bar and the side without a reload, so a side column can be chosen by the visitor.
- **Hidden fish**: a tiny Easter egg in the search box (two words, only when nothing matches), switchable off.
- Radio buttons and menus are sized for touch (24 px targets).

### 0.3.0 (beta, 2026-12-08)

- **Five more looks**, matching SquidForm's: Simple, Elegant, Chaotic, Civic and Friendly, each with light and dark versions. They load from a second stylesheet only when chosen. Corporate and Classic are unchanged apart from a new `fsn--corporate` class on the wrapper.
- **JSON files** are read as well as CSV, in four shapes (list of objects, list of lists, an object holding the list, an object keyed by term). CSV and JSON can be mixed in one glossary and one pattern (`files/glossary/*`).
- **Letters go**: across the top, or down the left or right side, with a sticky column that scrolls if it is taller than the window and a row on phones.
- **Export**: CSV, JSON and Print, limited to an access level or switched off. Exports what the page shows (all entries, or the search matches).
- The file reading moved into `Source\FileSource` behind `SourceInterface`, ready for a database source.
- The setting formerly called **CSV files** is now **Glossary files** (same saved value, so existing modules keep working).
- Related terms are now wrapped in `<span class="fsn-ri">` / `<a class="fsn-ri">` (needed for Export).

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
13. Switch **Look** through all seven (light and dark) and reload each time: readable text, visible focus ring, letter keys and search box all look like the same look.
14. Save a few entries as a `.json` file in each of the shapes above and add it to **Glossary files** next to a CSV: the entries merge. Break the JSON on purpose (delete a bracket): a Super User sees "not valid JSON", nobody else sees anything.
15. Set **Letters go** to left, then right: the column sits beside the table, stays in view while scrolling, and clicking a letter jumps to it. Narrow the window under 600 px: it becomes a row above the table.
16. Export: search for a word, open **Export**, and check the line says it exports the matches. Download CSV and open it in Excel: accents are right and the header matches the table. Download JSON and add it back as a glossary file. Print preview shows no search box or buttons and no "More" buttons.
17. Set **Who sees the Export button** to Registered: a logged-out visitor sees no button; a logged-in one does. Switch **Export button** off: nobody does.
18. Switch on **Let visitors choose** with everything ticked. A **View** button appears beside Export. Pick another look, then Dark, then Letters on the left: each applies at once. Reload: the choices are still there. Open a second page with a Fishionary: it uses the same choices. **Reset to default** returns to your settings.
19. Untick all but two looks, one colour mode and one letter position: the menu offers only those plus your own defaults. Untick everything: no View button.
20. On a light template set **Colour mode** to Dark (and on a dark one, Light): the table is readable, links included. Set it back to Match the site: it follows the template again.
21. Switch **Remember the visitor's choices** off: a choice works until the page reloads, then your defaults return. Type `fishionary` in the search box: a short joke instead of "No entries match". Switch **Hidden fish** off: the normal message returns.
22. Switch **Striped rows** on: alternate entries are banded, restarting under each letter. Search for a letter: the results are banded from the first row. Switch **Let visitors choose** on: the View menu has a **Striped rows** checkbox that works and is remembered.
23. Move the mouse over rows: a bar fades in on the left with a faint tint. Tab onto a related term: the same on that row. Click a related term: the row you land on gets the bar. Switch **Row highlight** off: hover and focus do nothing, but the landing marker stays. In your system settings turn on "reduce motion": the effects appear without fading.
24. With stripes on, check related-term links in the real template (light and dark) are still easy to read; if not, set `--fsn-link`.

## License

GNU General Public License version 2 or later. See `LICENSE.txt`.
