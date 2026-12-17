#!/bin/bash
# Makes every page the browser tests use. Run from the fishionary folder: bash tests/make_pages.sh
F="files/glossary-1.csv
files/glossary-2.csv"
R=/tmp/site
mk() { php tests/make_page.php "$1" $R "$2" "$3" 1 "$4" >/dev/null; }
mk /tmp/small.html "$F" '{}' ''
mk /tmp/small-dark.html "$F" '{}' 1
mk /tmp/small-classic.html "$F" '{"look":"classic"}' ''
mk /tmp/small-classic-dark.html "$F" '{"look":"classic"}' 1
mk /tmp/big.html "files/big.csv" '{}' ''
for look in simple elegant cleanchaos appropriatechaos civic friendly; do
  mk /tmp/small-$look.html "$F" "{\"look\":\"$look\"}" ''
  mk /tmp/small-$look-dark.html "$F" "{\"look\":\"$look\"}" 1
done
for pos in left right; do
  mk /tmp/small-rail-$pos.html "$F" "{\"letters_pos\":\"$pos\"}" ''
  mk /tmp/small-rail-$pos-dark.html "$F" "{\"letters_pos\":\"$pos\",\"look\":\"civic\"}" 1
done

mk /tmp/inj.html "files/inj.csv" '{}' ''
mk /tmp/big-rail-left.html "files/big.csv" '{"letters_pos":"left"}' ''
mk /tmp/big-rail-right.html "files/big.csv" '{"letters_pos":"right"}' ''
mk /tmp/small-noexport.html "$F" '{"show_export":0}' ''
ALLM='"view_looks":["corporate","classic","simple","elegant","cleanchaos","appropriatechaos","civic","friendly"],"view_modes":["auto","light","dark"],"view_letters":["top","left","right"]'
mk /tmp/view.html "$F" "{\"allow_view\":1,$ALLM}" ''
mk /tmp/view-dark.html "$F" "{\"allow_view\":1,$ALLM}" 1
mk /tmp/view-limited.html "$F" '{"allow_view":1,"view_looks":["civic"],"view_modes":["dark"],"view_letters":["left"]}' ''
mk /tmp/view-noremember.html "$F" "{\"allow_view\":1,\"view_remember\":0,$ALLM}" ''
mk /tmp/view-side.html "$F" "{\"allow_view\":1,\"letters_pos\":\"left\",$ALLM}" ''
mk /tmp/view-big.html "files/big.csv" "{\"allow_view\":1,$ALLM}" ''
mk /tmp/view-two.html "$F" "{\"allow_view\":1,$ALLM,\"__also\":{\"allow_view\":1,\"view_looks\":[\"civic\",\"friendly\"],\"view_modes\":[\"auto\",\"light\",\"dark\"]}}" ''
mk /tmp/force-dark.html "$F" '{"color_mode":"dark"}' ''
mk /tmp/force-light-dark.html "$F" '{"color_mode":"light"}' 1
for look in corporate classic simple elegant cleanchaos appropriatechaos civic friendly; do
  mk /tmp/fd-$look.html "$F" "{\"look\":\"$look\",\"color_mode\":\"dark\",\"allow_view\":1,$ALLM}" ''
  mk /tmp/fl-$look.html "$F" "{\"look\":\"$look\",\"color_mode\":\"light\",\"allow_view\":1,$ALLM}" 1
done
mk /tmp/stripe.html "$F" '{"striped":1}' ''
mk /tmp/stripe-dark.html "$F" '{"striped":1}' 1
mk /tmp/nohl.html "$F" '{"row_highlight":0}' ''
for look in corporate classic simple elegant cleanchaos appropriatechaos civic friendly; do
  mk /tmp/st-$look.html "$F" "{\"look\":\"$look\",\"striped\":1}" ''
  mk /tmp/sd-$look.html "$F" "{\"look\":\"$look\",\"striped\":1}" 1
  mk /tmp/sf-$look.html "$F" "{\"look\":\"$look\",\"striped\":1,\"color_mode\":\"dark\"}" ''
  mk /tmp/sl-$look.html "$F" "{\"look\":\"$look\",\"striped\":1,\"color_mode\":\"light\"}" 1
done
echo pages made
