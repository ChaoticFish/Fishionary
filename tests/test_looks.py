"""Both looks, light and dark: axe-core (contrast, labels, names) plus screenshots.
Needs /tmp/small*.html from make_page.php and axe-core in ../tools. Run: python3 tests/test_looks.py"""
import json, sys
from playwright.sync_api import sync_playwright

AXE = "/home/claude/tools/node_modules/axe-core/axe.min.js"
pages = {
    "corporate-light": "/tmp/small.html",
    "corporate-dark": "/tmp/small-dark.html",
    "classic-light": "/tmp/small-classic.html",
    "classic-dark": "/tmp/small-classic-dark.html",
}
passed = failed = 0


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


with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    for name, url in pages.items():
        pg = b.new_page(viewport={"width": 1100, "height": 900})
        pg.goto("file://" + url)
        pg.wait_for_timeout(200)
        v = axe(pg)
        ok(not v, "%s: axe at rest: %s" % (name, json.dumps(v)[:600]))
        pg.screenshot(path="/tmp/look-%s.png" % name)

        pg.fill(".fsn-input", "authority")
        pg.wait_for_timeout(250)
        v = axe(pg)
        ok(not v, "%s: axe while searching: %s" % (name, json.dumps(v)[:600]))
        pg.screenshot(path="/tmp/look-%s-search.png" % name, clip={"x": 0, "y": 0, "width": 1100, "height": 420})

        # expanded long definition
        pg.fill(".fsn-input", "")
        pg.wait_for_timeout(200)
        pg.locator("#fsn1-bcp .fsn-more").click()
        v = axe(pg)
        ok(not v, "%s: axe with an expanded row: %s" % (name, json.dumps(v)[:600]))

        # keyboard focus ring visible on a letter link
        pg.locator(".fsn-letters a").first.focus()
        pg.keyboard.press("Shift+Tab")
        pg.keyboard.press("Tab")
        ring = pg.evaluate("(()=>{const e=document.activeElement;const s=getComputedStyle(e);return [s.outlineStyle,s.outlineWidth,s.outlineColor]})()")
        ok(ring[0] == "solid" and ring[1] == "2px", "%s: focus ring on letter link %s" % (name, ring))
        pg.close()
    ok(True, "")
    b.close()

print("\n%d passed, %d failed" % (passed, failed))
sys.exit(1 if failed else 0)
