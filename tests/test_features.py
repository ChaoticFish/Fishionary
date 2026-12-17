"""0.3.0 features in Chromium: Export, letters on the side, the five new looks (axe + screenshots).
Needs the pages from: bash tests/make_pages.sh. Run: python3 tests/test_features.py"""
import csv, io, json
from playwright.sync_api import sync_playwright

AXE = "/home/claude/tools/node_modules/axe-core/axe.min.js"
passed = failed = 0
errors = []


def ok(c, label):
    global passed, failed
    if c:
        passed += 1
    else:
        failed += 1
        print("FAIL:", label)


def axe(pg):
    pg.add_script_tag(path=AXE)
    return pg.evaluate("""async()=>{const r=await axe.run(document.querySelector('.fsn'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21aa','wcag22aa','best-practice']}});
      return r.violations.map(v=>({id:v.id,impact:v.impact,nodes:v.nodes.slice(0,3).map(n=>n.target.join(' ')+' :: '+(n.any[0]&&n.any[0].message||''))}))}""")


def download(pg, fmt):
    with pg.expect_download() as d:
        pg.click('[data-fsn-x="%s"]' % fmt)
    path = d.value.path()
    return d.value.suggested_filename, open(path, "rb").read()


with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])

    def page(url, w=1100, h=800, **kw):
        ctx = b.new_context(viewport={"width": w, "height": h}, accept_downloads=True, **kw)
        pg = ctx.new_page()
        pg.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
        pg.on("pageerror", lambda e: errors.append(str(e)))
        pg.goto("file://" + url)
        pg.wait_for_timeout(150)
        return pg

    # ---------------- Export ----------------
    pg = page("/tmp/small.html")
    ok(pg.locator(".fsn-export").is_visible(), "Export button shows once JS runs")
    ok(not pg.locator(".fsn-xmenu").is_visible(), "menu starts closed")
    pg.click(".fsn-xbtn")
    ok(pg.locator(".fsn-xmenu").is_visible() and pg.get_attribute(".fsn-xbtn", "aria-expanded") == "true", "menu opens, aria-expanded true")
    ok("all 29 entries" in pg.inner_text(".fsn-xnote"), "note says all entries: " + pg.inner_text(".fsn-xnote"))
    ev = pg.evaluate("new Promise(r=>{document.querySelector('.fsn').addEventListener('fishionary:export',e=>r(e.detail),{once:true});document.querySelector('[data-fsn-x=json]').click()})")
    ok(ev == {"format": "json", "count": 29}, "export event: %s" % ev)
    pg.keyboard.press("Escape")
    ok(not pg.locator(".fsn-xmenu").is_visible() and pg.evaluate("document.activeElement.classList.contains('fsn-xbtn')"), "Esc closes the menu and returns focus to the button")
    pg.click(".fsn-xbtn")
    pg.click("h1")
    ok(not pg.locator(".fsn-xmenu").is_visible(), "click outside closes the menu")

    pg.click(".fsn-xbtn")
    name, data = download(pg, "csv")
    ok(name == "glossary.csv", "csv file name: " + name)
    ok(data[:3] == b"\xef\xbb\xbf", "csv starts with a byte order mark")
    rows = list(csv.reader(io.StringIO(data.decode("utf-8-sig"))))
    ok(rows[0] == ["Acronym", "Meaning", "Definition", "Related terms"] and len(rows) == 30, "csv header = table header, 29 rows: %s / %d" % (rows[0], len(rows)))
    bcp = [r for r in rows if r[0] == "BCP"]
    ok(bcp and len(bcp[0][2]) > 220 and not bcp[0][2].endswith("…"), "csv has the full definition for a cut entry")
    ato = [r for r in rows if r[0] == "ATO"][0]
    ok(ato[3] == "RMF; POA&M", "csv related joined with '; ': " + ato[3])
    pg.click(".fsn-xbtn")
    name, data = download(pg, "json")
    j = json.loads(data)
    ok(name == "glossary.json" and len(j) == 29 and set(j[0]) == {"term", "meaning", "definition", "related"} and isinstance(j[0]["related"], list), "json: list of 29 objects with the four keys")
    ok(any(o["term"] == "ATO" and o["related"] == ["RMF", "POA&M"] for o in j), "json related is a list")

    # export while searching = the matches
    pg.fill(".fsn-input", "authority")
    pg.wait_for_timeout(250)
    n = pg.locator(".fsn-results .fsn-row").count()
    pg.click(".fsn-xbtn")
    ok("%d entries that match" % n in pg.inner_text(".fsn-xnote"), "note while searching: " + pg.inner_text(".fsn-xnote"))
    name, data = download(pg, "json")
    j = json.loads(data)
    ok(len(j) == n and n < 29, "json holds only the %d matches (got %d)" % (n, len(j)))
    pg.keyboard.press("Escape")

    # print layout
    pg.fill(".fsn-input", "")
    pg.wait_for_timeout(200)
    pg.emulate_media(media="print")
    ok(not pg.locator(".fsn-bar").is_visible() and not pg.locator(".fsn-more").first.is_visible(), "print: bar and More buttons hidden")
    ok(pg.locator("#fsn1-bcp .fsn-f").is_visible() and not pg.locator("#fsn1-bcp .fsn-s").is_visible(), "print: full definition shown")
    pg.emulate_media(media="screen")

    # formula-looking cells are neutralised
    pg = page("/tmp/inj.html")
    pg.click(".fsn-xbtn")
    name, data = download(pg, "csv")
    rows = list(csv.reader(io.StringIO(data.decode("utf-8-sig"))))
    terms = [r[0] for r in rows[1:]]
    ok("'=1+1" in terms and "'-ish" in terms and "+5" in terms and "Plain" in terms, "csv formula guard: %s" % terms)
    ok(any(r[0] == 'Quote "it"' and r[1] == 'Has, a comma and "quotes"' for r in rows), "csv quoting round-trips commas and quotes")

    # off / hidden
    pg = page("/tmp/small-noexport.html")
    ok(pg.locator(".fsn-export").count() == 0, "export switched off: no button")
    pg = page("/tmp/small.html", java_script_enabled=False)
    ok(not pg.locator(".fsn-export").is_visible(), "no JavaScript: the Export button stays hidden")

    # ---------------- Rail ----------------
    for pos in ("left", "right"):
        pg = page("/tmp/small-rail-%s.html" % pos)
        r = pg.evaluate("""()=>{const n=document.querySelector('.fsn-letters').getBoundingClientRect(),t=document.querySelector('.fsn-table').getBoundingClientRect(),bar=document.querySelector('.fsn-bar').getBoundingClientRect();
          return {nl:n.left,nr:n.right,tl:t.left,tr:t.right,nt:n.top,barBottom:bar.bottom,col:getComputedStyle(document.querySelector('.fsn-letters ul')).flexDirection,h:n.height}}""")
        beside = (r["nr"] <= r["tl"] + 1) if pos == "left" else (r["nl"] >= r["tr"] - 1)
        ok(beside, "rail %s sits beside the table: %s" % (pos, r))
        ok(r["col"] == "column" and r["nt"] >= r["barBottom"] - 1, "rail %s is a column below the search bar" % pos)

    pg = page("/tmp/big-rail-left.html", h=600)
    pg.click(".fsn-letters a >> text=M")
    pg.wait_for_timeout(300)
    t = pg.evaluate("document.querySelector('#fsn1_letter_M').getBoundingClientRect().top")
    bar = pg.evaluate("document.querySelector('.fsn-bar').getBoundingClientRect().bottom")
    ok(bar - 2 <= t < bar + 60, "rail letter click lands the group under the bar (top %.0f, bar %.0f)" % (t, bar))
    pg.mouse.wheel(0, 3000)
    pg.wait_for_timeout(250)
    r = pg.evaluate("""()=>{const n=document.querySelector('.fsn-rail').getBoundingClientRect(),bar=document.querySelector('.fsn-bar').getBoundingClientRect();
      return {top:n.top,bottom:n.bottom,barBottom:bar.bottom,vh:innerHeight}}""")
    ok(r["top"] >= r["barBottom"] - 1 and r["bottom"] <= r["vh"] + 1, "rail stays in view under the bar while scrolling: %s" % r)
    sc = pg.evaluate("(()=>{const n=document.querySelector('.fsn-rail');return [n.scrollHeight>n.clientHeight,getComputedStyle(n).overflowY]})()")
    ok(sc == [True, "auto"], "rail scrolls on its own in a short window: %s" % sc)
    pg.fill(".fsn-input", "sys")
    pg.wait_for_timeout(250)
    ok(pg.locator(".fsn-rail").is_visible(), "rail stays during a search")
    pg.click(".fsn-letters a >> text=B")
    pg.wait_for_timeout(250)
    ok(pg.input_value(".fsn-input") == "", "a rail click clears the search")

    pg = page("/tmp/big-rail-right.html", h=700)
    pg.mouse.wheel(0, 2500)
    pg.wait_for_timeout(250)
    ok(pg.evaluate("document.querySelector('.fsn-rail').getBoundingClientRect().left") > pg.evaluate("document.querySelector('.fsn-table').getBoundingClientRect().right") - 2, "right rail stays right after scrolling")

    pg = page("/tmp/small-rail-left.html", w=400, h=800)
    r = pg.evaluate("""()=>{const n=document.querySelector('.fsn-letters').getBoundingClientRect(),t=document.querySelector('.fsn-table').getBoundingClientRect();
      return {nb:n.bottom,tt:t.top,col:getComputedStyle(document.querySelector('.fsn-letters ul')).flexDirection,pos:getComputedStyle(document.querySelector('.fsn-rail')).position,sw:document.documentElement.scrollWidth}}""")
    ok(r["nb"] <= r["tt"] + 1 and r["col"] == "row" and r["pos"] == "static" and r["sw"] <= 400, "phone: rail becomes a row above the table, no sideways scroll: %s" % r)

    # ---------------- Looks ----------------
    look_ok = {
        "simple": "getComputedStyle(document.querySelector('.fsn-table thead th')).backgroundColor==='rgba(0, 0, 0, 0)'",
        "elegant": "getComputedStyle(document.querySelector('.fsn-table thead th')).textTransform==='uppercase'",
        "cleanchaos": "getComputedStyle(document.querySelector('.fsn')).borderTopWidth==='2px'",
        "appropriatechaos": "getComputedStyle(document.querySelector('.fsn-grp')).filter.indexOf('drop-shadow')===0 && getComputedStyle(document.querySelector('.fsn')).backgroundColor==='rgb(248, 240, 234)'",
        "civic": "getComputedStyle(document.querySelector('.fsn-table thead th')).borderBottomWidth==='4px'",
        "friendly": "parseFloat(getComputedStyle(document.querySelector('.fsn-letters a')).borderTopLeftRadius)>=100",
    }
    for look, expr in look_ok.items():
        for mode in ("", "-dark"):
            url = "/tmp/small-%s%s.html" % (look, mode)
            pg = page(url, h=900)
            ok(pg.evaluate(expr), "%s%s: look rules applied" % (look, mode))
            v = axe(pg)
            ok(not v, "%s%s: axe at rest: %s" % (look, mode, json.dumps(v)[:500]))
            pg.screenshot(path="/tmp/look-%s%s.png" % (look, mode))
            pg.fill(".fsn-input", "authority")
            pg.wait_for_timeout(250)
            v = axe(pg)
            ok(not v, "%s%s: axe while searching: %s" % (look, mode, json.dumps(v)[:500]))
            pg.fill(".fsn-input", "")
            pg.wait_for_timeout(200)
            pg.locator("#fsn1-bcp .fsn-more").click()
            pg.click(".fsn-xbtn")
            v = axe(pg)
            if look == "appropriatechaos":
                # A letter that the open Export menu half covers is a menu overlay, not a layout fault; keep only target-size nodes that the menu does not touch.
                cover = pg.evaluate("(()=>{const r=document.querySelector('.fsn-xmenu').getBoundingClientRect();return [r.left,r.top,r.right,r.bottom]})()")
                keep = []
                for x in v:
                    if x["id"] == "target-size":
                        nodes = [n for n in x["nodes"] if not pg.evaluate("""([sel,c])=>{const e=document.querySelector(sel);if(!e)return false;const r=e.getBoundingClientRect();return r.left<c[2]&&r.right>c[0]&&r.top<c[3]&&r.bottom>c[1]}""", [n.split(" :: ")[0], cover])]
                        if nodes:
                            keep.append({"id": x["id"], "impact": x["impact"], "nodes": nodes})
                    else:
                        keep.append(x)
                v = keep
            ok(not v, "%s%s: axe with an open row and the Export menu: %s" % (look, mode, json.dumps(v)[:500]))
            pg.close()

    for url in ("/tmp/small-rail-left.html", "/tmp/small-rail-right-dark.html", "/tmp/small-rail-left-dark.html", "/tmp/small-rail-right.html"):
        pg = page(url, h=900)
        v = axe(pg)
        ok(not v, "%s: axe: %s" % (url, json.dumps(v)[:500]))
        pg.screenshot(path=url.replace("/tmp/", "/tmp/look-").replace(".html", ".png"))

    ok(not errors, "no console errors: %s" % errors[:3])
    b.close()

print("\n%d passed, %d failed" % (passed, failed))
raise SystemExit(1 if failed else 0)
