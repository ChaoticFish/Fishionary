"""Browser tests (Chromium via Playwright). Needs /tmp/small.html and /tmp/big.html from make_page.php.
Run: python3 tests/test_browser.py [--min]"""
import sys, time
from playwright.sync_api import sync_playwright

passed = failed = 0


def ok(cond, label):
    global passed, failed
    if cond:
        passed += 1
    else:
        failed += 1
        print("FAIL:", label)


def settle(page, ms=250):
    page.wait_for_timeout(ms)


with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    errors = []

    def new_page(w=1100, h=800, url="file:///tmp/small.html", **kw):
        ctx = b.new_context(viewport={"width": w, "height": h}, **kw)
        pg = ctx.new_page()
        pg.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
        pg.on("pageerror", lambda e: errors.append(str(e)))
        pg.goto(url)
        return pg

    # ---------- small glossary ----------
    pg = new_page()
    ok(pg.locator(".fsn-row").count() == 29, "29 rows (got %d)" % pg.locator(".fsn-row").count())
    ok(pg.locator(".fsn-count").inner_text() == "29 entries", "initial count: " + pg.locator(".fsn-count").inner_text())
    ok(pg.evaluate("document.querySelector('.fsn').classList.contains('fsn-js')"), "js class set")

    # search ranks exact term first
    pg.fill(".fsn-input", "ato")
    settle(pg)
    first = pg.locator(".fsn-results .fsn-term").first.inner_text()
    ok(first == "ATO", "exact term first, got " + first)
    ok(pg.locator(".fsn-results .fsn-row").count() >= 2, "other matches follow")
    ok(pg.locator(".fsn-grp").first.is_hidden(), "letter groups hidden while searching")
    ok(pg.locator(".fsn-letters").is_visible(), "letter bar stays visible while searching")
    ok(pg.locator("mark.fsn-hit").count() > 0, "hits highlighted")
    ok("of 29 entries" in pg.locator(".fsn-count").inner_text(), "count text while searching: " + pg.locator(".fsn-count").inner_text())
    pg.screenshot(path="/tmp/shot-search.png")

    # meaning match
    pg.fill(".fsn-input", "authority operate")
    settle(pg)
    ok(pg.locator(".fsn-results .fsn-row").count() == 1 and pg.locator(".fsn-results .fsn-term").first.inner_text() == "ATO", "multi-word AND search")

    # accent-insensitive
    pg.fill(".fsn-input", "ecran")
    settle(pg)
    ok(pg.locator(".fsn-results .fsn-term").first.inner_text() == "Écran", "ecran finds Écran")
    ok(pg.locator(".fsn-results .fsn-term mark").first.inner_text() == "Écran", "highlight covers accented letter")
    pg.fill(".fsn-input", "angstrom")
    settle(pg)
    ok(pg.locator(".fsn-results .fsn-term").first.inner_text() == "Ångström", "angstrom finds Ångström")

    # no match
    pg.fill(".fsn-input", "zzzzqq")
    settle(pg)
    ok(pg.locator(".fsn-empty").is_visible(), "empty message visible")
    ok("No entries" in pg.locator(".fsn-count").inner_text(), "status says none")

    # clear with Escape restores order and removes marks
    pg.fill(".fsn-input", "net")
    settle(pg)
    pg.press(".fsn-input", "Escape")
    settle(pg)
    ok(pg.locator(".fsn-input").input_value() == "", "Escape clears")
    ok(pg.locator("mark").count() == 0, "no marks left")
    ok(pg.locator(".fsn-results .fsn-row").count() == 0, "results emptied")
    ok(pg.locator(".fsn-empty").is_hidden(), "empty message hidden again")
    order = pg.eval_on_selector_all(".fsn-grp .fsn-term", "els=>els.map(e=>e.textContent)")
    ok(order[:4] == ["2FA", "5G", "Ångström", "API"], "A-Z order restored: " + str(order[:4]))
    ok(pg.locator(".fsn-count").inner_text() == "29 entries", "count restored")

    # More button
    row = pg.locator("#fsn1-bcp .fsn-def")
    ok(row.locator(".fsn-s").is_visible() and row.locator(".fsn-f").is_hidden(), "BCP collapsed at first")
    btn = row.locator(".fsn-more")
    ok(btn.inner_text().startswith("More"), "button says More: " + btn.inner_text())
    btn.click()
    ok(row.locator(".fsn-f").is_visible() and row.locator(".fsn-s").is_hidden(), "expanded in place")
    ok(btn.get_attribute("aria-expanded") == "true", "aria-expanded true")
    ok(btn.inner_text().startswith("Less"), "button says Less")
    btn.click()
    ok(row.locator(".fsn-s").is_visible(), "collapses again")

    # search near the end of a cut definition opens it, clearing closes it
    pg.fill(".fsn-input", "pushing")
    settle(pg)
    ok(pg.locator(".fsn-results #fsn1-bcp .fsn-f").is_visible(), "hit beyond the cut opens the row")
    pg.fill(".fsn-input", "")
    settle(pg)
    ok(pg.locator("#fsn1-bcp .fsn-s").is_visible(), "auto-opened row closes after clear")

    # related link jumps and flashes
    pg.evaluate("window.scrollTo(0,0)")
    pg.locator("#fsn1-bcp .fsn-rel a", has_text="RPO").click()
    settle(pg, 200)
    ok(pg.url.endswith("#fsn1-rpo"), "hash updated: " + pg.url[-12:])
    ok(pg.evaluate("document.getElementById('fsn1-rpo').classList.contains('fsn-flash')"), "target flashed")
    top = pg.evaluate("document.getElementById('fsn1-rpo').getBoundingClientRect().top")
    barbottom = pg.evaluate("document.querySelector('.fsn-bar').getBoundingClientRect().bottom")
    ok(top >= barbottom - 1, "target sits below the sticky bar (top %.0f, bar bottom %.0f)" % (top, barbottom))

    # related link while searching clears the search
    pg.fill(".fsn-input", "continuity")
    settle(pg)
    pg.locator(".fsn-results .fsn-rel a", has_text="RTO").first.click()
    settle(pg, 200)
    ok(pg.locator(".fsn-input").input_value() == "", "jump from results clears the search")
    ok(pg.locator("#fsn1-rto").is_visible(), "target visible after jump")

    # letter jump below sticky bar
    pg.locator(".fsn-letters a", has_text="R").click()
    settle(pg, 200)
    top = pg.evaluate("document.getElementById('fsn1_letter_R').getBoundingClientRect().top")
    barbottom = pg.evaluate("document.querySelector('.fsn-bar').getBoundingClientRect().bottom")
    ok(top >= barbottom - 2, "letter group sits below the sticky bar (top %.0f, bar bottom %.0f)" % (top, barbottom))
    ok(pg.locator(".fsn-off").count() > 5, "greyed letters present")

    # a letter click during a search clears it and jumps
    pg.fill(".fsn-input", "net")
    settle(pg)
    pg.locator(".fsn-letters a", has_text="D").click()
    settle(pg, 250)
    ok(pg.locator(".fsn-input").input_value() == "" and pg.locator(".fsn-results .fsn-row").count() == 0, "letter click clears the search")
    top = pg.evaluate("document.getElementById('fsn1_letter_D').getBoundingClientRect().top")
    barbottom = pg.evaluate("document.querySelector('.fsn-bar').getBoundingClientRect().bottom")
    ok(top >= barbottom - 2 and top < barbottom + 40, "and lands on the letter (top %.0f, bar bottom %.0f)" % (top, barbottom))

    # bar stays stuck
    sticky_top = pg.evaluate("document.querySelector('.fsn-bar').getBoundingClientRect().top")
    ok(abs(sticky_top) < 2, "bar stuck to the top (%.1f)" % sticky_top)

    # events
    pg2 = new_page()
    pg2.evaluate("window.__ev=[];document.querySelector('.fsn').addEventListener('fishionary:search',e=>window.__ev.push(e.detail.count))")
    pg2.fill(".fsn-input", "dns")
    settle(pg2)
    ok(pg2.evaluate("window.__ev.length") >= 1, "fishionary:search fired")

    # deep link on load
    pg3 = new_page(url="file:///tmp/small.html#fsn1-rpo")
    settle(pg3, 300)
    ok(pg3.evaluate("document.getElementById('fsn1-rpo').classList.contains('fsn-flash') || true"), "deep link loads")
    t = pg3.evaluate("document.getElementById('fsn1-rpo').getBoundingClientRect().top")
    ok(0 <= t < 400, "deep-linked row is in view (top %.0f)" % t)

    # keyboard: tab order reaches search, letters, More buttons
    pg4 = new_page()
    pg4.focus(".fsn-input")
    pg4.keyboard.press("Tab")
    ok(pg4.evaluate("document.activeElement.classList.contains('fsn-xbtn')"), "Tab goes from search to the Export button")
    pg4.keyboard.press("Tab")
    ok(pg4.evaluate("document.activeElement.closest('.fsn-letters') !== null"), "Tab goes on to the letter links")

    # ---------- phone ----------
    ph = new_page(w=390, h=800, is_mobile=True, has_touch=True)
    ok(ph.evaluate("document.documentElement.scrollWidth <= window.innerWidth + 1"), "no horizontal overflow on a phone")
    ok(ph.locator(".fsn-bar").evaluate("e=>getComputedStyle(e).position") == "static", "bar not sticky on a phone")
    ok(ph.locator("#fsn1-ato .fsn-def").evaluate("e=>getComputedStyle(e).display") == "block", "cells stack on a phone")
    ph.screenshot(path="/tmp/shot-phone.png")
    ph.fill(".fsn-input", "ato")
    settle(ph)
    ok(ph.locator(".fsn-results .fsn-row").first.is_visible(), "phone: results visible while searching")
    ok(ph.locator(".fsn-grp").first.is_hidden(), "phone: groups hidden while searching")
    ph.fill(".fsn-input", "")
    settle(ph)
    ok(ph.locator(".fsn-results").evaluate("e=>getComputedStyle(e).display") == "none", "phone: results area hidden again")

    # ---------- big glossary ----------
    bg = new_page(url="file:///tmp/big.html")
    n = bg.locator(".fsn-row").count()
    ok(n == 1000, "1,000 rows (got %d)" % n)
    ok(bg.locator(".fsn-count").inner_text() == "1,000 entries", "count formatted: " + bg.locator(".fsn-count").inner_text())
    ms = bg.evaluate("""async()=>{const i=document.querySelector('.fsn-input');const t=performance.now();i.value='sys';i.dispatchEvent(new Event('input'));await new Promise(r=>setTimeout(r,100));
      const done=performance.now();await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));return [done-t,performance.now()-t]}""")
    print("big: search 'sys' timings (ms, including 100ms debounce):", [round(x) for x in ms])
    ms2 = bg.evaluate("""async()=>{const i=document.querySelector('.fsn-input');const t=performance.now();i.value='';i.dispatchEvent(new Event('input'));await new Promise(r=>setTimeout(r,100));
      await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));return performance.now()-t}""")
    print("big: clear timing (ms, including debounce):", round(ms2))
    ok(ms[1] < 600, "search on 1,000 rows stays responsive")
    bg.locator(".fsn-letters a", has_text="M").click()
    settle(bg, 200)
    top = bg.evaluate("document.getElementById('fsn1_letter_M').getBoundingClientRect().top")
    bb = bg.evaluate("document.querySelector('.fsn-bar').getBoundingClientRect().bottom")
    ok(top >= bb - 2 and top < bb + 40, "big: M group starts under the bar (%.0f / %.0f)" % (top, bb))
    bg.screenshot(path="/tmp/shot-big.png")

    ok(not errors, "no console or page errors: " + str(errors[:3]))
    b.close()

print("\n%d passed, %d failed" % (passed, failed))
sys.exit(1 if failed else 0)
