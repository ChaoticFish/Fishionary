"""0.6.0 Clean Chaos / Appropriate Chaos in Chromium: old names, always-paper, contrast, tilt, motion, phone, axe.
Needs the pages from: bash tests/make_pages.sh. Run: python3 tests/test_chaos.py"""
import json
from playwright.sync_api import sync_playwright

AXE = "/home/claude/tools/node_modules/axe-core/axe.min.js"
PAPER = "rgb(248, 240, 234)"
passed = failed = 0
errors = []


def ok(c, label):
    global passed, failed
    if c:
        passed += 1
    else:
        failed += 1
        print("FAIL:", label)


def lum(c):
    def ch(v):
        v /= 255
        return v / 12.92 if v <= 0.03928 else ((v + 0.055) / 1.055) ** 2.4
    r, g, b = c
    return 0.2126 * ch(r) + 0.7152 * ch(g) + 0.0722 * ch(b)


def ratio(a, b):
    la, lb = lum(a), lum(b)
    hi, lo = max(la, lb), min(la, lb)
    return (hi + 0.05) / (lo + 0.05)


def hexrgb(h):
    h = h.lstrip("#")
    return tuple(int(h[i:i + 2], 16) for i in (0, 2, 4))


INK, PAPERC = hexrgb("1f1f1c"), hexrgb("f8f0ea")
ORANGE, PURPLE, TEAL, YELLOW = hexrgb("f77605"), hexrgb("721a82"), hexrgb("05b5c3"), hexrgb("fcd602")
MUTED, RULE, STRIPE, HL = hexrgb("5f5e5a"), hexrgb("d9cfc6"), hexrgb("f1e6dc"), hexrgb("fbe6d2")

# 1. Every colour pairing the look uses (text 4.5:1; the large Caveat letters and borders 3:1)
pairs = [
    ("ink on paper", INK, PAPERC, 4.5), ("muted on paper", MUTED, PAPERC, 4.5), ("paper on ink (search bar)", PAPERC, INK, 4.5),
    ("ink on orange (header, keys)", INK, ORANGE, 4.5), ("ink on teal (header)", INK, TEAL, 4.5), ("ink on yellow (header)", INK, YELLOW, 4.5),
    ("paper on purple (header)", PAPERC, PURPLE, 4.5), ("ink on stripe", INK, STRIPE, 4.5), ("ink on highlight", INK, HL, 4.5),
    ("muted on stripe", MUTED, STRIPE, 4.5), ("purple link rule on paper", PURPLE, PAPERC, 3), ("ink on hit yellow", INK, YELLOW, 4.5),
    ("ink edge of the hover bar on paper", INK, PAPERC, 3), ("orange hover bar beside its ink edge", ORANGE, INK, 3), ("purple jump marker on paper", PURPLE, PAPERC, 3), ("ink border on paper", INK, PAPERC, 3), ("orange key on ink bar", ORANGE, INK, 3),
    ("yellow focus ring on ink bar", YELLOW, INK, 3), ("purple focus ring on paper", PURPLE, PAPERC, 3),
]
for name, a, b, need in pairs:
    r = ratio(a, b)
    ok(r >= need, "contrast %s: %.2f (needs %s)" % (name, r, need))

with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])

    def page(url, w=1100, h=900, reduced=False):
        ctx = b.new_context(viewport={"width": w, "height": h}, reduced_motion="reduce" if reduced else "no-preference")
        pg = ctx.new_page()
        pg.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
        pg.on("pageerror", lambda e: errors.append(str(e)))
        pg.goto("file://" + url)
        pg.wait_for_timeout(250)
        return pg

    def axe(pg):
        pg.add_script_tag(path=AXE)
        return pg.evaluate("""async()=>{const r=await axe.run(document.querySelector('.fsn'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21aa','wcag22aa','best-practice']}});
          return r.violations.map(v=>({id:v.id,impact:v.impact,nodes:v.nodes.slice(0,3).map(n=>n.target.join(' ')+' :: '+(n.any[0]&&n.any[0].message||''))}))}""")

    # 2. Old names in the browser: saved and default values
    pg = page("/tmp/view.html")
    for old in ("chaotic", "chaos"):
        pg.evaluate("v=>localStorage.setItem('fishionary:view',JSON.stringify({look:v}))", old)
        pg.reload()
        pg.wait_for_timeout(250)
        cls = pg.evaluate("document.querySelector('.fsn').className")
        ok("fsn--cleanchaos" in cls and "fsn--chaotic" in cls and "fsn--appropriatechaos" not in cls, "saved '%s' loads Clean Chaos: %s" % (old, cls))
        ok(pg.evaluate("document.querySelector('select[data-fsn-v=look]').value") == "cleanchaos", "'%s' selects the Clean Chaos option" % old)
        ok(pg.evaluate("getComputedStyle(document.querySelector('.fsn')).borderTopWidth") == "2px", "'%s' gets the Clean Chaos styling" % old)
    pg.evaluate("localStorage.setItem('fishionary:view',JSON.stringify({look:'appropriatechaos'}))")
    pg.reload()
    pg.wait_for_timeout(250)
    cls = pg.evaluate("document.querySelector('.fsn').className")
    ok("fsn--appropriatechaos" in cls and "fsn--chaotic" not in cls and "fsn--cleanchaos" not in cls, "saved appropriatechaos loads it alone: %s" % cls)
    pg.evaluate("localStorage.setItem('fishionary:view',JSON.stringify({look:'chaotic'}))")
    pg.reload()
    pg.wait_for_timeout(250)
    pg.click(".fsn-vbtn")
    pg.select_option("select[data-fsn-v=look]", "appropriatechaos")
    cls = pg.evaluate("document.querySelector('.fsn').className")
    ok("fsn--appropriatechaos" in cls and "fsn--chaotic" not in cls and "fsn--cleanchaos" not in cls, "switching Clean Chaos to Appropriate Chaos swaps every class: %s" % cls)
    pg.select_option("select[data-fsn-v=look]", "cleanchaos")
    cls = pg.evaluate("document.querySelector('.fsn').className")
    ok("fsn--cleanchaos" in cls and "fsn--chaotic" in cls and "fsn--appropriatechaos" not in cls, "and back again")
    ok(json.loads(pg.evaluate("localStorage.getItem('fishionary:view')") or "{}").get("look") == "cleanchaos", "the stored value is the new name")
    pg.context.close()

    # 3. Appropriate Chaos is always cream paper with ink
    for url, label in (("/tmp/small-appropriatechaos.html", "light"), ("/tmp/small-appropriatechaos-dark.html", "dark page"),
                       ("/tmp/fd-appropriatechaos.html", "forced dark"), ("/tmp/fl-appropriatechaos.html", "forced light on a dark page")):
        pg = page(url)
        r = pg.evaluate("""()=>{const q=s=>getComputedStyle(document.querySelector(s));
          return {bg:q('.fsn').backgroundColor,ink:q('.fsn').color,row:q('.fsn-row td').backgroundColor,rowInk:q('.fsn-row td').color,term:q('.fsn-term').color,
            input:q('.fsn-input').backgroundColor,inputInk:q('.fsn-input').color,bar:q('.fsn-tools').backgroundColor,barInk:q('.fsn-tools').color,
            scheme:q('.fsn').colorScheme,link:q('a.fsn-ri').color,head:q('.fsn-lt th').backgroundColor}}""")
        ok(r["bg"] == PAPER and r["ink"] == "rgb(31, 31, 28)", "%s: root is paper and ink %s" % (label, r))
        ok(r["row"] == PAPER and r["rowInk"] == "rgb(31, 31, 28)" and r["term"] == "rgb(31, 31, 28)", "%s: rows are paper and ink %s" % (label, r))
        ok(r["input"] == PAPER and r["inputInk"] == "rgb(31, 31, 28)", "%s: search field stays paper and ink" % label)
        ok(r["bar"] == "rgb(31, 31, 28)" and r["barInk"] == PAPER, "%s: search bar is an ink bar with paper text" % label)
        ok(r["scheme"] == "light", "%s: native controls are light: %s" % (label, r["scheme"]))
        ok(r["link"] == "rgb(31, 31, 28)", "%s: related links are ink with a wavy rule: %s" % (label, r["link"]))
        v = axe(pg)
        ok(not v, "%s: axe at rest: %s" % (label, json.dumps(v)[:600]))
        pg.fill(".fsn-input", "authority")
        pg.wait_for_timeout(250)
        v = axe(pg)
        ok(not v, "%s: axe while searching: %s" % (label, json.dumps(v)[:600]))
        pg.context.close()

    # 4. Group cards: colour cycle, header text, tilt, shadow
    pg = page("/tmp/small-appropriatechaos.html")
    r = pg.evaluate("""()=>[...document.querySelectorAll('.fsn-grp')].slice(0,5).map(g=>{const t=getComputedStyle(g),h=getComputedStyle(g.querySelector('.fsn-lt th'));
      return {f:t.filter,tr:t.transform,hb:h.backgroundColor,hc:h.color,fs:h.fontFamily.slice(0,40)}})""")
    ok(len(r) >= 4, "at least four letter groups")
    cycle = ["rgb(247, 118, 5)", "rgb(114, 26, 130)", "rgb(5, 181, 195)", "rgb(252, 214, 2)", "rgb(247, 118, 5)"]
    ok([x["hb"] for x in r] == cycle[:len(r)], "header colours cycle orange, purple, teal, yellow: %s" % [x["hb"] for x in r])
    ok(r[1]["hc"] == PAPER and r[0]["hc"] == "rgb(31, 31, 28)" and r[2]["hc"] == "rgb(31, 31, 28)" and r[3]["hc"] == "rgb(31, 31, 28)", "letter is paper on purple and ink on the rest")
    ok(all("drop-shadow" in x["f"] and "6px" in x["f"] for x in r), "every card has a hard 6px offset shadow: %s" % r[0]["f"])
    import math
    angles = []
    for x in r:
        m = x["tr"]
        if m == "none":
            angles.append(0)
        else:
            a, b2 = [float(v) for v in m[m.index("(") + 1:m.index(")")].split(",")[:2]]
            angles.append(math.degrees(math.atan2(b2, a)))
    ok(all(abs(a) <= 0.6001 for a in angles) and any(abs(a) > 0.2 for a in angles), "card tilt stays within 0.6 degrees and is really there: %s" % [round(a, 2) for a in angles])
    ok(pg.evaluate("[...document.querySelectorAll('.fsn-row,.fsn-row>*')].every(e=>getComputedStyle(e).transform==='none')"), "rows and cells carry no tilt of their own")
    pg.hover("#fsn1_letter_A .fsn-row:nth-child(2)")
    pg.wait_for_timeout(450)
    ok(pg.evaluate("getComputedStyle(document.querySelector('#fsn1_letter_A')).transform")  == "none", "a hovered card straightens")
    pg.mouse.move(2, 2)
    ok(pg.evaluate("[...document.querySelectorAll('.fsn-letters a')].slice(0,6).map(a=>getComputedStyle(a).transform).some(t=>t!=='none')"), "letter buttons are tilted")
    pg.context.close()

    pg = page("/tmp/small-rail-left.html")
    pg.evaluate("document.querySelector('.fsn').classList.remove('fsn--corporate');document.querySelector('.fsn').classList.add('fsn--appropriatechaos')")
    ok(pg.evaluate("[...document.querySelectorAll('.fsn-rail a')].every(a=>getComputedStyle(a).transform==='none')"), "the side rail is not tilted")
    pg.context.close()

    # 5. Reduced motion: no transition, tilt still static
    pg = page("/tmp/small-appropriatechaos.html", reduced=True)
    r = pg.evaluate("""()=>[getComputedStyle(document.querySelector('.fsn-grp')).transitionDuration,getComputedStyle(document.querySelector('.fsn-letters a')).transitionDuration,
      getComputedStyle(document.querySelector('.fsn-row td')).transitionDuration]""")
    ok(all(x in ("0s", "") for x in r), "reduced motion: no transitions on cards, letters or rows: %s" % r)
    pg.context.close()
    pg = page("/tmp/small-appropriatechaos.html")
    ok(pg.evaluate("getComputedStyle(document.querySelector('.fsn-grp')).transitionDuration") != "0s", "normal motion: the straighten is eased")
    pg.context.close()

    # 6. Phone
    pg = page("/tmp/small-appropriatechaos.html", w=400, h=800)
    r = pg.evaluate("""()=>{const g=getComputedStyle(document.querySelector('.fsn-grp'));return {b:g.borderTopWidth,s:g.boxShadow,f:g.filter,sw:document.documentElement.scrollWidth,d:getComputedStyle(document.querySelector('.fsn-grp')).display}}""")
    ok(r["b"] == "3px" and "5px" in r["s"] and r["f"] == "none" and r["sw"] <= 400, "phone: cards use a border and box-shadow, no sideways scroll: %s" % r)
    v = axe(pg)
    ok(not v, "phone: axe: %s" % json.dumps(v)[:500])
    pg.context.close()

    # 7. Print: no tilt, no filter
    pg = page("/tmp/small-appropriatechaos.html")
    pg.emulate_media(media="print")
    pg.wait_for_timeout(400)
    r = pg.evaluate("(g=>[g.filter,g.transform])(getComputedStyle(document.querySelector('.fsn-grp')))")
    ok(r == ["none", "none"], "print: flat cards: %s" % r)
    pg.context.close()

    # 8. Clean Chaos is unchanged apart from its name
    pg = page("/tmp/small-cleanchaos.html")
    r = pg.evaluate("""()=>{const s=getComputedStyle(document.querySelector('.fsn'));return [s.borderTopWidth,s.backgroundColor,s.boxShadow]}""")
    ok(r[0] == "2px" and r[1] == PAPER and "7px" in r[2], "Clean Chaos keeps its box, paper and 7px shadow: %s" % r)
    pg.context.close()
    pg = page("/tmp/small-cleanchaos-dark.html")
    ok(pg.evaluate("getComputedStyle(document.querySelector('.fsn')).backgroundColor") == "rgb(44, 44, 42)", "Clean Chaos still follows a dark page")
    pg.context.close()

    # 9. The View and Export menus stay on screen when the bar wraps (0.6.0 fix; the big handwriting title wraps the buttons below the search box)
    for look in ("corporate", "cleanchaos", "appropriatechaos", "friendly"):
        for w in (1000, 700, 400):
            pg = page("/tmp/view.html", w=w, h=800)
            pg.evaluate("l=>{const r=document.querySelector('.fsn');r.className=r.className.replace(/fsn--\\w+/g,'').trim()+' fsn--'+l+' fsn--sticky';}", look)
            for btn, menu in ((".fsn-vbtn", ".fsn-vmenu"), (".fsn-xbtn", ".fsn-xmenu")):
                pg.click(btn)
                r = pg.evaluate("m=>{const x=document.querySelector(m).getBoundingClientRect();return [Math.round(x.left),Math.round(x.right),innerWidth]}", menu)
                ok(r[0] >= 0 and r[1] <= r[2], "%s at %dpx: %s menu inside the window %s" % (look, w, menu, r))
                pg.click(btn)
            pg.context.close()

    ok(not errors, "no console errors: %s" % errors[:3])
    b.close()

print("\n%d passed, %d failed" % (passed, failed))
raise SystemExit(1 if failed else 0)
