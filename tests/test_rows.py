"""0.6.0 striped rows and the soft row highlight in Chromium. Needs: bash tests/make_pages.sh. Run: python3 tests/test_rows.py"""
import json, re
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
    if not pg.evaluate("typeof axe!=='undefined'"):
        pg.add_script_tag(path=AXE)
    return pg.evaluate("""async()=>{const r=await axe.run(document.querySelector('.fsn'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21aa','wcag22aa','best-practice']}});
      return r.violations.map(v=>({id:v.id,nodes:v.nodes.slice(0,3).map(n=>n.target.join(' ')+' :: '+(n.any[0]&&n.any[0].message||''))}))}""")


with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])

    def page(url, w=1100, h=900, **kw):
        c = b.new_context(viewport={"width": w, "height": h}, **kw)
        pg = c.new_page()
        pg.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
        pg.on("pageerror", lambda e: errors.append(str(e)))
        pg.goto("file://" + url)
        pg.wait_for_timeout(150)
        return pg

    def bg(pg, sel):
        return pg.evaluate("s=>getComputedStyle(document.querySelector(s)).backgroundColor", sel)

    def bar(pg, sel):
        """left bar width in px from the first cell's box-shadow (0 if none)"""
        sh = pg.evaluate("s=>getComputedStyle(document.querySelector(s+' > :first-child')).boxShadow", sel)
        m = re.findall(r"(-?[\d.]+)px (-?[\d.]+)px (-?[\d.]+)px (-?[\d.]+)px inset", sh)
        return max([float(x[0]) for x in m] + [0.0])

    STRIPE = "rgba(127, 127, 127, 0.07)"

    # ---------- striping ----------
    pg = page("/tmp/stripe.html")
    rows = "#fsn1_letter_A .fsn-row"
    pg.evaluate("document.querySelector('.fsn').style.setProperty('--fsn-x','1')")
    colors = pg.evaluate("[...document.querySelectorAll('#fsn1_letter_A .fsn-row')].slice(0,4).map(r=>getComputedStyle(r.firstElementChild).backgroundColor)")
    ok(colors[0] == "rgba(0, 0, 0, 0)" and colors[1] == STRIPE and colors[2] == "rgba(0, 0, 0, 0)", "stripes alternate, first row under a letter is plain: %s" % colors)
    ok(pg.evaluate("getComputedStyle(document.querySelector('#fsn1_letter_A .fsn-lt th')).backgroundColor") != STRIPE, "letter bars are not striped")
    ok(pg.evaluate("[...document.querySelectorAll('#fsn1_letter_A .fsn-row')][1].lastElementChild && getComputedStyle([...document.querySelectorAll('#fsn1_letter_A .fsn-row')][1].lastElementChild).backgroundColor") == STRIPE, "every cell of a striped row is banded")
    pg.fill(".fsn-input", "a")
    pg.wait_for_timeout(250)
    colors = pg.evaluate("[...document.querySelectorAll('.fsn-results .fsn-row')].filter(r=>r.offsetParent).slice(0,3).map(r=>getComputedStyle(r.firstElementChild).backgroundColor)")
    ok(colors[0] == "rgba(0, 0, 0, 0)" and colors[1] == STRIPE and colors[2] == "rgba(0, 0, 0, 0)", "search results are striped from their first row: %s" % colors)
    pg = page("/tmp/small.html")
    ok(bg(pg, "#fsn1_letter_A .fsn-row > :first-child") == "rgba(0, 0, 0, 0)" and bg(pg, "#fsn1_letter_A .fsn-row:nth-child(3) > :first-child") == "rgba(0, 0, 0, 0)", "no stripes unless switched on")

    # ---------- highlight ----------
    pg = page("/tmp/small.html")
    row = "#fsn1_letter_A .fsn-row:nth-child(3)"
    ok(bar(pg, row) == 0, "no bar at rest")
    pg.hover(row)
    pg.wait_for_timeout(450)
    ok(bar(pg, row) == 4, "hover: 4px accent bar (got %s)" % bar(pg, row))
    ok(bg(pg, row + " > :first-child") == "rgba(127, 127, 127, 0.11)" and bg(pg, row + " > :last-child") == "rgba(127, 127, 127, 0.11)", "hover: faint tint across the row")
    ok(bar(pg, "#fsn1_letter_A .fsn-row:nth-child(2)") == 0, "the neighbouring row stays plain")
    pg.mouse.move(5, 5)
    pg.wait_for_timeout(450)
    ok(bar(pg, row) == 0 and bg(pg, row + " > :first-child") == "rgba(0, 0, 0, 0)", "leaving fades it back out")

    # soft transition
    ok(pg.evaluate("getComputedStyle(document.querySelector('.fsn-row > *')).transitionDuration") .startswith("0.25s"), "transition is 0.25s")
    pg.mouse.move(5, 5)
    pg.hover(row)
    pg.wait_for_timeout(90)
    mid = bar(pg, row)
    ok(0 < mid < 4, "bar is part-way mid-transition, not a jump (%s px)" % mid)
    pg.wait_for_timeout(400)

    # reduced motion
    pg = page("/tmp/small.html", reduced_motion="reduce")
    ok(pg.evaluate("getComputedStyle(document.querySelector('.fsn-row > *')).transitionDuration") == "0s", "reduced motion: no fade")
    pg.hover(row)
    pg.wait_for_timeout(50)
    ok(bar(pg, row) == 4, "reduced motion: highlight still appears, instantly")

    # keyboard focus
    pg = page("/tmp/small.html")
    pg.focus("#fsn1_letter_A .fsn-row:nth-child(4) a.fsn-ri")
    pg.wait_for_timeout(450)
    r4 = "#fsn1_letter_A .fsn-row:nth-child(4)"
    ok(bar(pg, r4) == 4 and bg(pg, r4 + " > :first-child") == "rgba(127, 127, 127, 0.11)", "keyboard focus inside a row highlights it")

    # jump marker
    pg.click("#fsn1_letter_A .fsn-row:nth-child(4) a.fsn-ri")
    pg.wait_for_timeout(450)
    ok(pg.locator(".fsn-flash").count() == 1 and bar(pg, ".fsn-flash") == 4, "the row you jump to gets the bar")
    pg.wait_for_timeout(2800)
    ok(pg.locator(".fsn-flash").count() == 0, "and loses it again")

    # off switch
    pg = page("/tmp/nohl.html")
    pg.hover(row)
    pg.wait_for_timeout(450)
    ok(bar(pg, row) == 0 and bg(pg, row + " > :first-child") == "rgba(0, 0, 0, 0)", "highlight switched off: nothing on hover")
    pg.focus("#fsn1_letter_A .fsn-row:nth-child(4) a.fsn-ri")
    pg.wait_for_timeout(300)
    ok(bar(pg, r4) == 0, "and nothing on focus")
    pg.click("#fsn1_letter_A .fsn-row:nth-child(4) a.fsn-ri")
    pg.wait_for_timeout(450)
    ok(pg.locator(".fsn-flash").count() == 1, "the jump marker still works with the highlight off")

    # stripes + highlight together
    pg = page("/tmp/stripe.html")
    pg.hover("#fsn1_letter_A .fsn-row:nth-child(4)")
    pg.wait_for_timeout(450)
    ok(bg(pg, "#fsn1_letter_A .fsn-row:nth-child(4) > :first-child") == "rgba(127, 127, 127, 0.11)", "hover tint wins over the stripe on a striped row")

    # ---------- View menu: the Striped rows checkbox ----------
    pg = page("/tmp/view.html")
    pg.click(".fsn-vbtn")
    ok(pg.locator("[data-fsn-v=stripes]").count() == 1 and not pg.is_checked("[data-fsn-v=stripes]"), "checkbox present, starts off")
    ok(pg.locator(".fsn-vset legend", has_text="Rows").count() == 1 and pg.get_by_label("Striped rows").count() == 1, "checkbox has a label and group name")
    ev = pg.evaluate("new Promise(r=>{document.addEventListener('fishionary:view',e=>r(e.detail),{once:true});document.querySelector('[data-fsn-v=stripes]').click()})")
    ok(ev == {"look": "corporate", "mode": "auto", "pos": "top", "stripes": "on"}, "event: %s" % ev)
    ok("fsn--striped" in pg.get_attribute(".fsn", "class") and pg.evaluate("JSON.parse(localStorage.getItem('fishionary:view'))") == {"stripes": "on"}, "stripes on and stored")
    pg.reload()
    pg.wait_for_timeout(150)
    ok("fsn--striped" in pg.get_attribute(".fsn", "class"), "remembered after reload")
    pg.click(".fsn-vbtn")
    ok(pg.is_checked("[data-fsn-v=stripes]"), "menu shows it checked")
    pg.click("[data-fsn-v-reset]")
    ok("fsn--striped" not in pg.get_attribute(".fsn", "class") and not pg.is_checked("[data-fsn-v=stripes]"), "Reset turns stripes off again")
    pg = page("/tmp/stripe.html")
    ok("fsn--striped" in pg.get_attribute(".fsn", "class"), "admin default on: striped from the start")

    # ---------- axe: every look, light / dark / forced, at rest, hovered and focused ----------
    sets = [("st", "light page"), ("sd", "dark page"), ("sf", "forced dark"), ("sl", "forced light on dark")]
    for look in LOOKS:
        for pre, label in sets:
            pg = page("/tmp/%s-%s.html" % (pre, look))
            v = axe(pg)
            ok(not v, "%s %s: axe at rest: %s" % (look, label, json.dumps(v)[:500]))
            pg.hover("#fsn1_letter_A .fsn-row:nth-child(4)")
            pg.wait_for_timeout(450)
            v = axe(pg)
            ok(not v, "%s %s: axe with a hovered row: %s" % (look, label, json.dumps(v)[:500]))
            pg.mouse.move(5, 5)
            pg.focus("#fsn1_letter_A .fsn-row:nth-child(3) a.fsn-ri")
            pg.wait_for_timeout(450)
            v = axe(pg)
            ok(not v, "%s %s: axe with a focused row: %s" % (look, label, json.dumps(v)[:500]))
            if pre in ("st", "sd") and look in ("corporate", "cleanchaos", "appropriatechaos", "friendly"):
                pg.mouse.move(5, 5)
                pg.hover("#fsn1_letter_A .fsn-row:nth-child(4)")
                pg.wait_for_timeout(450)
                pg.screenshot(path="/tmp/r-%s-%s.png" % (pre, look))
            pg.context.close()

    ok(not errors, "no console errors: %s" % errors[:3])
    b.close()

print("\n%d passed, %d failed" % (passed, failed))
raise SystemExit(1 if failed else 0)
