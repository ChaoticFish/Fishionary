"""0.4.0 visitor choices in Chromium: the View menu, remembered choices, forced light/dark, letters that move, axe.
Needs the pages from: bash tests/make_pages.sh. Run: python3 tests/test_view.py"""
import json
from playwright.sync_api import sync_playwright

AXE = "/home/claude/tools/node_modules/axe-core/axe.min.js"
LOOKS = ["corporate", "classic", "simple", "elegant", "cleanchaos", "appropriatechaos", "civic", "friendly"]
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
      return r.violations.map(v=>({id:v.id,nodes:v.nodes.slice(0,3).map(n=>n.target.join(' ')+' :: '+(n.any[0]&&n.any[0].message||''))}))}""")


with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])

    def ctx(**kw):
        return b.new_context(viewport={"width": kw.pop("w", 1100), "height": kw.pop("h", 800)}, **kw)

    def page(url, c=None, **kw):
        c = c or ctx(**kw)
        pg = c.new_page()
        pg.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
        pg.on("pageerror", lambda e: errors.append(str(e)))
        pg.goto("file://" + url)
        pg.wait_for_timeout(150)
        return pg

    def store(pg):
        return pg.evaluate("JSON.parse(localStorage.getItem('fishionary:view')||'null')")

    def bg(pg, sel=".fsn"):
        return pg.evaluate("s=>getComputedStyle(document.querySelector(s)).backgroundColor", sel)

    # ---------- the menu ----------
    pg = page("/tmp/view.html")
    ok(pg.locator(".fsn-view").is_visible() and not pg.locator(".fsn-vmenu").is_visible(), "View button shows, menu closed")
    ok(pg.locator(".fsn-acts .fsn-view").count() == 1 and pg.locator(".fsn-acts .fsn-export").count() == 1, "View and Export sit together")
    pg.click(".fsn-vbtn")
    ok(pg.get_attribute(".fsn-vbtn", "aria-expanded") == "true" and pg.locator(".fsn-vmenu").is_visible(), "menu opens")
    ok(pg.locator(".fsn-vsel option").count() == 8 and pg.locator("[data-fsn-v=mode]").count() == 3 and pg.locator("[data-fsn-v=pos]").count() == 3, "8 looks, 3 modes, 3 letter positions")
    ok(pg.evaluate("document.querySelector('.fsn-vsel').value") == "corporate" and pg.is_checked("[data-fsn-v=mode][value=auto]") and pg.is_checked("[data-fsn-v=pos][value=top]"), "menu starts on the admin defaults")
    ok(pg.locator("label[for=fsn1_vl]").inner_text() == "Look" and pg.locator(".fsn-vset legend").count() == 3, "select has a label, radio groups have legends")
    pg.keyboard.press("Escape")
    ok(not pg.locator(".fsn-vmenu").is_visible() and pg.evaluate("document.activeElement.classList.contains('fsn-vbtn')"), "Esc closes and returns focus to View")
    pg.click(".fsn-vbtn")
    pg.click("h1")
    ok(not pg.locator(".fsn-vmenu").is_visible(), "click outside closes")
    pg.click(".fsn-vbtn")
    pg.click(".fsn-xbtn")
    ok(not pg.locator(".fsn-vmenu").is_visible() and pg.locator(".fsn-xmenu").is_visible(), "opening Export closes View")
    pg.click(".fsn-vbtn")
    pg.keyboard.press("Tab")
    pg.keyboard.press("Tab")
    ok(pg.evaluate("document.activeElement.closest('.fsn-vmenu')!==null"), "Tab moves into the open menu")

    # ---------- look ----------
    ev = pg.evaluate("new Promise(r=>{document.addEventListener('fishionary:view',e=>r(e.detail),{once:true});const s=document.querySelector('.fsn-vsel');s.value='civic';s.dispatchEvent(new Event('change',{bubbles:true}))})")
    ok(ev == {"look": "civic", "mode": "auto", "pos": "top", "stripes": "off"}, "event on change: %s" % ev)
    cls = pg.get_attribute(".fsn", "class")
    ok("fsn--civic" in cls and "fsn--corporate" not in cls and "fsn--sticky" in cls, "look class swapped, others kept: " + cls)
    ok(pg.evaluate("getComputedStyle(document.querySelector('.fsn-table thead th')).borderBottomWidth") == "4px", "civic rules apply (looks stylesheet was loaded for the visitor)")
    ok(store(pg) == {"look": "civic"}, "choice stored: %s" % store(pg))
    pg.reload()
    pg.wait_for_timeout(150)
    ok("fsn--civic" in pg.get_attribute(".fsn", "class") and pg.evaluate("document.querySelector('.fsn-vsel').value") == "civic", "choice survives a reload and the menu shows it")
    pg.click(".fsn-vbtn")
    pg.click("[data-fsn-v-reset]")
    ok("fsn--corporate" in pg.get_attribute(".fsn", "class") and store(pg) in ({}, None) and pg.evaluate("document.querySelector('.fsn-vsel').value") == "corporate", "Reset goes back to the default and clears the store: %s" % store(pg))
    pg.select_option(".fsn-vsel", "corporate")
    ok(store(pg) in ({}, None), "picking the default stores nothing")

    # ---------- colour mode ----------
    pg = page("/tmp/view.html")
    pg.click(".fsn-vbtn")
    pg.check("[data-fsn-v=mode][value=dark]")
    ok(pg.get_attribute(".fsn", "data-fsn-mode") == "dark" and bg(pg) == "rgb(33, 37, 41)", "dark on a light page: dark box %s" % bg(pg))
    ok(pg.evaluate("getComputedStyle(document.querySelector('.fsn-term')).color") == "rgb(222, 226, 230)", "dark text colour")
    def near(c, want):
        inner = c[c.index("(") + 1:c.index(")")]
        if inner.startswith("srgb"):
            got = [round(float(x) * 255) for x in inner.split()[1:4]]
        else:
            got = [int(x) for x in inner.split(",")[:3]]
        return all(abs(a - b) <= 2 for a, b in zip(got, want))

    lc = pg.evaluate("getComputedStyle(document.querySelector('a.fsn-ri')).color")
    ok(near(lc, (130, 179, 250)), "dark link colour: the Bootstrap dark blue nudged toward the text colour: " + lc)
    ok(pg.evaluate("getComputedStyle(document.querySelector('.fsn')).colorScheme") == "dark", "native controls told it is dark")
    v = axe(pg)
    ok(not v, "axe, forced dark on a light page: %s" % json.dumps(v)[:400])
    pg.screenshot(path="/tmp/v-dark-on-light.png")
    pg.check("[data-fsn-v=mode][value=auto]")
    ok(pg.get_attribute(".fsn", "data-fsn-mode") is None and bg(pg) == "rgba(0, 0, 0, 0)", "auto removes the forced mode")
    pg = page("/tmp/view-dark.html")
    pg.click(".fsn-vbtn")
    pg.check("[data-fsn-v=mode][value=light]")
    lc = pg.evaluate("getComputedStyle(document.querySelector('a.fsn-ri')).color")
    ok(bg(pg) == "rgb(255, 255, 255)" and near(lc, (14, 79, 173)), "light on a dark page: white box, blue links: " + lc)
    v = axe(pg)
    ok(not v, "axe, forced light on a dark page: %s" % json.dumps(v)[:400])
    pg.screenshot(path="/tmp/v-light-on-dark.png")

    # ---------- letters ----------
    pg = page("/tmp/view.html")
    pg.click(".fsn-vbtn")
    pg.check("[data-fsn-v=pos][value=left]")
    r = pg.evaluate("""()=>{const n=document.querySelector('.fsn-letters'),t=document.querySelector('.fsn-table');
      return {inBody:n.parentElement.classList.contains('fsn-body'),rail:n.classList.contains('fsn-rail'),root:document.querySelector('.fsn').classList.contains('fsn--rail-left'),
      beside:n.getBoundingClientRect().right<=t.getBoundingClientRect().left+1,inBar:!!document.querySelector('.fsn-bar .fsn-letters')}}""")
    ok(r == {"inBody": True, "rail": True, "root": True, "beside": True, "inBar": False}, "left rail: %s" % r)
    pg.check("[data-fsn-v=pos][value=right]")
    r = pg.evaluate("""()=>{const n=document.querySelector('.fsn-letters'),t=document.querySelector('.fsn-table');
      return {after:n.getBoundingClientRect().left>=t.getBoundingClientRect().right-1,left:document.querySelector('.fsn').classList.contains('fsn--rail-left'),right:document.querySelector('.fsn').classList.contains('fsn--rail-right')}}""")
    ok(r == {"after": True, "left": False, "right": True}, "right rail, left class gone: %s" % r)
    pg.check("[data-fsn-v=pos][value=top]")
    r = pg.evaluate("""()=>({inBar:!!document.querySelector('.fsn-bar .fsn-letters'),rail:!!document.querySelector('.fsn-rail'),cls:/rail/.test(document.querySelector('.fsn').className)})""")
    ok(r == {"inBar": True, "rail": False, "cls": False}, "back on top: %s" % r)
    ok(store(pg) in ({}, None), "top is the default so nothing is stored")
    pg.check("[data-fsn-v=pos][value=left]")
    pg.click(".fsn-letters a >> text=M")
    pg.wait_for_timeout(250)
    ok(pg.evaluate("document.querySelector('#fsn1_letter_M').getBoundingClientRect().top") < 200, "letter links still jump after the move")
    pg.reload()
    pg.wait_for_timeout(150)
    ok(pg.evaluate("document.querySelector('.fsn-letters').classList.contains('fsn-rail')") and store(pg) == {"pos": "left"}, "left rail remembered")

    pg = page("/tmp/view-big.html", h=600)
    pg.click(".fsn-vbtn")
    pg.check("[data-fsn-v=pos][value=left]")
    pg.keyboard.press("Escape")
    pg.mouse.wheel(0, 3000)
    pg.wait_for_timeout(250)
    r = pg.evaluate("""()=>{const n=document.querySelector('.fsn-rail').getBoundingClientRect(),bar=document.querySelector('.fsn-bar').getBoundingClientRect();return {top:n.top,barBottom:bar.bottom,bottom:n.bottom,vh:innerHeight}}""")
    ok(r["top"] >= r["barBottom"] - 1 and r["bottom"] <= r["vh"] + 1, "a rail made by the visitor sticks under the bar: %s" % r)

    pg = page("/tmp/view-side.html")
    ok(pg.evaluate("document.querySelector('.fsn-letters').classList.contains('fsn-rail')") and pg.locator(".fsn-bar .fsn-letters").count() == 0, "admin default left: starts as a rail")
    pg.click(".fsn-vbtn")
    pg.check("[data-fsn-v=pos][value=top]")
    ok(pg.locator(".fsn-bar .fsn-letters").count() == 1, "and can go to the top")

    pg = page("/tmp/view.html", w=400, h=800)
    pg.click(".fsn-vbtn")
    pg.check("[data-fsn-v=pos][value=right]")
    pg.click(".fsn-vbtn")
    r = pg.evaluate("""()=>{const m=document.querySelector('.fsn-vmenu').getBoundingClientRect();return {l:m.left,r:m.right,sw:document.documentElement.scrollWidth,pos:getComputedStyle(document.querySelector('.fsn-rail')).position}}""")
    ok(r["l"] >= 0 and r["r"] <= 400 and r["sw"] <= 400 and r["pos"] == "static", "phone: open menu fits, rail becomes a row: %s" % r)

    # ---------- limits ----------
    pg = page("/tmp/view-limited.html")
    pg.click(".fsn-vbtn")
    ok(pg.locator(".fsn-vsel option").count() == 2 and pg.locator("[data-fsn-v=mode]").count() == 2 and pg.locator("[data-fsn-v=pos]").count() == 2, "limited: 2 looks, 2 modes, 2 positions")
    ok(sorted(pg.eval_on_selector_all(".fsn-vsel option", "o=>o.map(x=>x.value)")) == ["civic", "corporate"], "only the ticked look and the default")
    pg.evaluate("localStorage.setItem('fishionary:view', JSON.stringify({look:'friendly',mode:'light',pos:'right'}))")
    pg.reload()
    pg.wait_for_timeout(150)
    ok("fsn--corporate" in pg.get_attribute(".fsn", "class") and pg.get_attribute(".fsn", "data-fsn-mode") is None and not pg.evaluate("document.querySelector('.fsn-letters').classList.contains('fsn-rail')"), "stored choices the admin has not allowed are ignored")
    pg.evaluate("localStorage.setItem('fishionary:view', 'not json {')")
    pg.reload()
    pg.wait_for_timeout(150)
    ok("fsn--corporate" in pg.get_attribute(".fsn", "class"), "a damaged store is ignored")
    pg.evaluate("localStorage.setItem('fishionary:view', JSON.stringify({look:'civic',mode:'dark',pos:'left'}))")
    pg.reload()
    pg.wait_for_timeout(150)
    ok("fsn--civic" in pg.get_attribute(".fsn", "class") and pg.get_attribute(".fsn", "data-fsn-mode") == "dark" and pg.evaluate("document.querySelector('.fsn-letters').classList.contains('fsn-rail')"), "stored choices the admin allows are applied")

    pg = page("/tmp/view-noremember.html")
    pg.click(".fsn-vbtn")
    pg.select_option(".fsn-vsel", "friendly")
    ok("fsn--friendly" in pg.get_attribute(".fsn", "class") and store(pg) is None, "remember off: choice works on the page but is not stored")
    pg.reload()
    pg.wait_for_timeout(150)
    ok("fsn--corporate" in pg.get_attribute(".fsn", "class"), "remember off: next load starts from the default")

    pg = page("/tmp/small.html")
    ok(pg.locator(".fsn-view").count() == 0, "choices off: no View button")
    pg = page("/tmp/view.html", java_script_enabled=False)
    ok(not pg.locator(".fsn-view").is_visible(), "no JavaScript: View stays hidden and the table shows the admin's choice")

    # ---------- two glossaries share the choice ----------
    c = ctx()
    pg = page("/tmp/view-two.html", c=c)
    pg.locator("#fsn1_vb").click()
    pg.select_option("#fsn1_vl", "civic")
    ok("fsn--civic" in pg.get_attribute("#fsn2", "class"), "a second glossary on the page follows the choice")
    pg.locator("#fsn1_v").get_by_label("Dark").check()
    ok(pg.get_attribute("#fsn2", "data-fsn-mode") == "dark", "and the colour mode")
    ok(pg.evaluate("[...document.querySelectorAll('#fsn2_vl option')].length") == 3, "its own list is the ticked ones plus its default")
    pg.select_option("#fsn1_vl", "elegant")
    ok("fsn--elegant" not in pg.get_attribute("#fsn2", "class") and "fsn--corporate" in pg.get_attribute("#fsn2", "class"), "a look the second glossary does not offer is not forced onto it (it uses its default)")
    pg2 = page("/tmp/view.html", c=c)
    ok(pg2.get_attribute(".fsn", "data-fsn-mode") == "dark", "another page in the same browser picks the choice up")
    pg.close()

    # ---------- Easter egg ----------
    pg = page("/tmp/small.html")
    pg.fill(".fsn-input", "Fishionary")
    pg.wait_for_timeout(250)
    ok("glossary kept by fish" in pg.inner_text(".fsn-empty") and pg.locator(".fsn-empty").is_visible(), "egg: fishionary")
    pg.fill(".fsn-input", "glub")
    pg.wait_for_timeout(250)
    ok(pg.inner_text(".fsn-empty").startswith("Glub."), "egg: glub")
    pg.fill(".fsn-input", "zzzz")
    pg.wait_for_timeout(250)
    ok(pg.inner_text(".fsn-empty") == "No entries match your search.", "normal empty message comes back")
    pg.fill(".fsn-input", "api")
    pg.wait_for_timeout(250)
    ok(not pg.locator(".fsn-empty").is_visible(), "egg words that do match an entry show the entry, not the egg")

    # ---------- print ----------
    pg = page("/tmp/view.html")
    pg.emulate_media(media="print")
    ok(not pg.locator(".fsn-view").is_visible(), "print: View hidden")

    # ---------- every look, forced dark / forced light, with the menu open ----------
    for look in LOOKS:
        for pre, label in (("fd", "forced dark on a light page"), ("fl", "forced light on a dark page")):
            pg = page("/tmp/%s-%s.html" % (pre, look), h=900)
            v = axe(pg)
            ok(not v, "%s, %s: axe at rest: %s" % (look, label, json.dumps(v)[:500]))
            pg.click(".fsn-vbtn")
            v = axe(pg)
            ok(not v, "%s, %s: axe with the View menu open: %s" % (look, label, json.dumps(v)[:500]))
            pg.fill(".fsn-input", "authority")
            pg.wait_for_timeout(250)
            v = axe(pg)
            ok(not v, "%s, %s: axe while searching: %s" % (look, label, json.dumps(v)[:500]))
            pg.screenshot(path="/tmp/v-%s-%s.png" % (pre, look))
            pg.close()

    ok(not errors, "no console errors: %s" % errors[:3])
    b.close()

print("\n%d passed, %d failed" % (passed, failed))
raise SystemExit(1 if failed else 0)
