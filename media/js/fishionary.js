/*!
 * Fishionary 0.6.0 - search as you type, expandable definitions, related-term jumps.
 * @package    mod_fishionary
 * @version    0.6.0
 * @license    GNU General Public License version 2 or later
 *
 * The table is complete HTML from the server; this only adds behaviour.
 * Events (bubbling, on the .fsn root): fishionary:search {query, count}, fishionary:jump {id, term},
 * fishionary:export {format, count}, fishionary:view {look, mode, pos, stripes} (a visitor changed the look, colour mode or letter position).
 */
(function () {
	'use strict';

	var doc = document;

	/** Lower case, accents removed. NFD keeps the length of precomposed letters, so match positions line up. */
	function fold(s) {
		return (s.normalize ? s.normalize('NFD').replace(/[̀-ͯ]/g, '') : s).toLowerCase();
	}

	function init(root) {
		if (root.fsnReady) {
			return;
		}

		root.fsnReady = true;
		root.classList.add('fsn-js');

		var input = root.querySelector('.fsn-input');
		var status = root.querySelector('.fsn-count');
		var bar = root.querySelector('.fsn-bar');
		var empty = root.querySelector('.fsn-empty');
		var emptyText = empty ? empty.textContent : '';
		var table = root.querySelector('.fsn-table');
		var total = parseInt(root.getAttribute('data-fsn-total'), 10) || 0;
		var rank = root.getAttribute('data-fsn-rank') !== '0';
		var highlight = root.getAttribute('data-fsn-highlight') !== '0';
		var text = {
			all: root.getAttribute('data-fsn-all') || '{n}',
			one: root.getAttribute('data-fsn-one') || '{n}',
			some: root.getAttribute('data-fsn-some') || '{n} / {total}',
			none: root.getAttribute('data-fsn-none') || '',
			more: root.getAttribute('data-fsn-more') || 'More',
			less: root.getAttribute('data-fsn-less') || 'Less'
		};

		var results = doc.createElement('tbody');
		results.className = 'fsn-results';
		table.appendChild(results);

		var rows = [].map.call(root.querySelectorAll('.fsn-row'), function (el, i) {
			var parts = [];
			var targets = [];

			[].forEach.call(el.children, function (cell) {
				var full = cell.querySelector('.fsn-f');

				if (full) {
					parts.push(full.textContent);
					targets.push(cell.querySelector('.fsn-s'), full);
				} else {
					parts.push(cell.textContent);
					targets.push(cell);
				}
			});

			return {
				el: el,
				i: i,
				home: el.parentNode,
				term: fold(el.querySelector('.fsn-term').textContent),
				hay: fold(parts.join(' \n ')),
				targets: targets,
				orig: targets.map(function (t) { return t.innerHTML; }),
				cut: el.querySelector('[data-fsn-cut]'),
				score: 0
			};
		});

		var marked = [];
		var auto = [];
		var moved = false;
		var timer = 0;
		var lastQuery = '';

		function number(n) {
			return n.toLocaleString ? n.toLocaleString() : String(n);
		}

		function setStatus(n, searching) {
			if (!status) {
				return;
			}

			var msg = !searching ? (total === 1 ? text.one : text.all) : (n === 0 ? text.none : (n === 1 && total === 1 ? text.one : text.some));
			status.textContent = msg.replace('{n}', number(searching ? n : total)).replace('{total}', number(total));
		}

		function setOpen(cell, open) {
			var btn = cell.querySelector('.fsn-more');

			cell.classList.toggle('fsn-open', open);

			if (btn) {
				btn.setAttribute('aria-expanded', open ? 'true' : 'false');
				btn.firstChild.nodeValue = open ? text.less : text.more;
			}
		}

		function restore() {
			if (!moved) {
				return;
			}

			rows.forEach(function (r) {
				r.home.appendChild(r.el);
			});

			moved = false;
		}

		function clearMarks() {
			marked.forEach(function (r) {
				r.targets.forEach(function (t, k) {
					t.innerHTML = r.orig[k];
				});
			});

			marked = [];
		}

		function markNode(node, words) {
			var original = node.nodeValue;
			var folded = fold(original);

			if (folded.length !== original.length) {
				return;
			}

			var spans = [];

			words.forEach(function (w) {
				var at = folded.indexOf(w);

				while (at > -1) {
					spans.push([at, at + w.length]);
					at = folded.indexOf(w, at + w.length);
				}
			});

			if (!spans.length) {
				return;
			}

			spans.sort(function (a, b) { return a[0] - b[0]; });

			var merged = [spans[0]];

			spans.slice(1).forEach(function (s) {
				var last = merged[merged.length - 1];

				if (s[0] <= last[1]) {
					last[1] = Math.max(last[1], s[1]);
				} else {
					merged.push(s);
				}
			});

			var frag = doc.createDocumentFragment();
			var pos = 0;

			merged.forEach(function (s) {
				if (s[0] > pos) {
					frag.appendChild(doc.createTextNode(original.slice(pos, s[0])));
				}

				var mark = doc.createElement('mark');
				mark.className = 'fsn-hit';
				mark.textContent = original.slice(s[0], s[1]);
				frag.appendChild(mark);
				pos = s[1];
			});

			if (pos < original.length) {
				frag.appendChild(doc.createTextNode(original.slice(pos)));
			}

			node.parentNode.replaceChild(frag, node);
		}

		function markRow(r, words) {
			r.targets.forEach(function (t) {
				var walker = doc.createTreeWalker(t, NodeFilter.SHOW_TEXT);
				var nodes = [];

				while (walker.nextNode()) {
					nodes.push(walker.currentNode);
				}

				nodes.forEach(function (n) { markNode(n, words); });
			});

			marked.push(r);
		}

		function score(r, q) {
			if (r.term === q) {
				return 0;
			}

			if (r.term.indexOf(q) === 0) {
				return 1;
			}

			return r.term.indexOf(q) > -1 ? 2 : 3;
		}

		function run() {
			var q = input ? fold(input.value.trim()).replace(/\s+/g, ' ') : '';

			clearMarks();

			auto.forEach(function (c) { setOpen(c, false); });
			auto = [];

			if (!q) {
				restore();
				root.classList.remove('fsn-searching');

				if (empty) {
					empty.hidden = true;
				}

				setStatus(total, false);

				if (lastQuery) {
					root.dispatchEvent(new CustomEvent('fishionary:search', { bubbles: true, detail: { query: '', count: total } }));
				}

				lastQuery = '';

				return;
			}

			var words = q.split(' ');
			var hits = rows.filter(function (r) {
				return words.every(function (w) { return r.hay.indexOf(w) > -1; });
			});

			restore();

			hits.forEach(function (r) { r.score = rank ? score(r, q) : 0; });
			hits.sort(function (a, b) { return a.score - b.score || a.i - b.i; });
			hits.forEach(function (r) { results.appendChild(r.el); });

			moved = hits.length > 0;
			root.classList.add('fsn-searching');

			if (highlight) {
				hits.forEach(function (r) {
					markRow(r, words);

					if (r.cut) {
						var s = r.cut.querySelector('.fsn-s').querySelectorAll('mark').length;
						var f = r.cut.querySelector('.fsn-f').querySelectorAll('mark').length;

						if (f > s) {
							setOpen(r.cut, true);
							auto.push(r.cut);
						}
					}
				});
			}

			if (empty) {
				empty.hidden = hits.length > 0;
				// A tiny Easter egg: only when nothing matched, and only if the admin left it on.
				empty.textContent = (!hits.length && root.getAttribute('data-fsn-egg-' + q)) || emptyText;
			}

			setStatus(hits.length, true);
			lastQuery = q;
			root.dispatchEvent(new CustomEvent('fishionary:search', { bubbles: true, detail: { query: q, count: hits.length } }));
		}

		function setBar() {
			root.style.setProperty('--fsn-bar', (bar && root.classList.contains('fsn--sticky') ? bar.offsetHeight : 0) + 'px');
		}

		function flash(el) {
			el.classList.add('fsn-flash');
			window.setTimeout(function () { el.classList.remove('fsn-flash'); }, 2500);
		}

		function jump(el) {
			if (input && input.value) {
				input.value = '';
				run();
			}

			el.scrollIntoView({ block: 'start' });
			flash(el);
			root.dispatchEvent(new CustomEvent('fishionary:jump', { bubbles: true, detail: { id: el.id, term: el.querySelector('.fsn-term').textContent } }));
		}

		function fromHash() {
			var id = '';

			try {
				id = decodeURIComponent(location.hash.slice(1));
			} catch (e) {
				return;
			}

			var el = id ? doc.getElementById(id) : null;

			if (el && root.contains(el) && el.classList.contains('fsn-row')) {
				jump(el);
			}
		}

		// Export: CSV, JSON and Print of the entries on the page right now (all, or the search matches).
		var xbox = root.querySelector('.fsn-export');

		if (xbox) {
			var xbtn = xbox.querySelector('.fsn-xbtn');
			var xmenu = xbox.querySelector('.fsn-xmenu');
			var xnote = xbox.querySelector('.fsn-xnote');
			var file = root.getAttribute('data-fsn-file') || 'glossary';

			xbox.hidden = false;

			var shown = function () {
				var list = root.classList.contains('fsn-searching') ? results.children : root.querySelectorAll('.fsn-row');

				return [].slice.call(list);
			};

			var plain = function (el, sel) {
				var n = el ? el.querySelector(sel) : null;

				return n ? n.textContent.replace(/\s+/g, ' ').trim() : '';
			};

			var collect = function () {
				var heads = [].map.call(root.querySelectorAll('.fsn-table thead th'), function (th) { return th.textContent.trim(); });
				var fields = ['term'];

				['meaning', 'definition', 'related'].forEach(function (f) {
					if (root.querySelector('.fsn-' + (f === 'definition' ? 'def' : f === 'related' ? 'rel' : 'meaning'))) {
						fields.push(f);
					}
				});

				var data = shown().map(function (row) {
					var def = row.querySelector('.fsn-def');
					var full = def ? def.querySelector('.fsn-f') : null;

					return {
						term: plain(row, '.fsn-term'),
						meaning: plain(row, '.fsn-meaning'),
						definition: def ? (full || def).textContent.replace(/\s+/g, ' ').trim() : '',
						related: [].map.call(row.querySelectorAll('.fsn-ri'), function (r) { return r.textContent.trim(); })
					};
				});

				return { heads: heads, fields: fields, data: data };
			};

			var csvCell = function (v) {
				v = String(v);

				// A spreadsheet would run a cell that starts like a formula, so mark it as text.
				if (/^[=@+\-\t\r]/.test(v) && !/^[+-]?\d[\d.,]*$/.test(v)) {
					v = "'" + v;
				}

				return '"' + v.replace(/"/g, '""') + '"';
			};

			var save = function (name, type, content) {
				var blob = new Blob([content], { type: type });
				var url = URL.createObjectURL(blob);
				var a = doc.createElement('a');

				a.href = url;
				a.download = name;
				doc.body.appendChild(a);
				a.click();
				doc.body.removeChild(a);
				window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
			};

			var closeMenu = function (back) {
				xmenu.hidden = true;
				xbtn.setAttribute('aria-expanded', 'false');

				if (back) {
					xbtn.focus();
				}
			};

			xbtn.addEventListener('click', function () {
				var open = xmenu.hidden;

				if (open) {
					var n = shown().length;
					var searching = root.classList.contains('fsn-searching');

					xnote.textContent = (root.getAttribute(searching ? 'data-fsn-x-some' : 'data-fsn-x-all') || '{n}').replace('{n}', number(n));
				}

				xmenu.hidden = !open;
				xbtn.setAttribute('aria-expanded', open ? 'true' : 'false');
			});

			xmenu.addEventListener('click', function (ev) {
				var b = ev.target.closest('[data-fsn-x]');

				if (!b) {
					return;
				}

				var kind = b.getAttribute('data-fsn-x');
				var c = collect();

				if (kind === 'csv') {
					var lines = [c.heads.map(csvCell).join(',')];

					c.data.forEach(function (d) {
						lines.push(c.fields.map(function (f) { return csvCell(f === 'related' ? d.related.join('; ') : d[f]); }).join(','));
					});

					save(file + '.csv', 'text/csv;charset=utf-8', '\uFEFF' + lines.join('\r\n') + '\r\n');
				} else if (kind === 'json') {
					save(file + '.json', 'application/json;charset=utf-8', JSON.stringify(c.data.map(function (d) {
						var o = {};

						c.fields.forEach(function (f) { o[f] = d[f]; });

						return o;
					}), null, 2) + '\n');
				} else {
					closeMenu(false);
					window.print();
				}

				root.dispatchEvent(new CustomEvent('fishionary:export', { bubbles: true, detail: { format: kind, count: c.data.length } }));
			});

			xbox.addEventListener('keydown', function (ev) {
				if (ev.key === 'Escape' && !xmenu.hidden) {
					ev.stopPropagation();
					closeMenu(true);
				}
			});

			xbox.addEventListener('focusout', function (ev) {
				if (!xmenu.hidden && ev.relatedTarget && !xbox.contains(ev.relatedTarget)) {
					closeMenu(false);
				}
			});

			doc.addEventListener('click', function (ev) {
				if (!xmenu.hidden && !xbox.contains(ev.target)) {
					closeMenu(false);
				}
			});
		}

		// View: the visitor's own look, colour mode and letter position, when the admin allows it.
		var vbox = root.querySelector('.fsn-view');

		if (vbox) {
			var LOOKS = ['corporate', 'classic', 'simple', 'elegant', 'cleanchaos', 'appropriatechaos', 'civic', 'friendly', 'chaotic'];
			// Old names still load a look: chaotic (0.1.0 to 0.5.x) and chaos both mean Clean Chaos.
			var ALIAS = { chaotic: 'cleanchaos', chaos: 'cleanchaos' };
			var canon = function (k, v) { return k === 'look' && typeof v === 'string' && ALIAS[v] ? ALIAS[v] : v; };
			var KEY = 'fishionary:view';
			var vbtn = vbox.querySelector('.fsn-vbtn');
			var vmenu = vbox.querySelector('.fsn-vmenu');
			var remember = root.getAttribute('data-fsn-remember') !== '0';
			var defaults = { look: 'corporate', mode: 'auto', pos: 'top', stripes: 'off' };
			var view = {};

			try {
				var d = JSON.parse(root.getAttribute('data-fsn-view') || '{}');

				['look', 'mode', 'pos', 'stripes'].forEach(function (k) {
					if (typeof d[k] === 'string') {
						defaults[k] = canon(k, d[k]);
					}
				});
			} catch (e) { /* keep the built-in defaults */ }

			var offered = function (k, v) {
				if (typeof v !== 'string' || !/^[a-z]+$/.test(v)) {
					return false;
				}

				if (k === 'stripes') {
					return (v === 'on' || v === 'off') && !!vmenu.querySelector('input[data-fsn-v="stripes"]');
				}

				return !!vmenu.querySelector(k === 'look' ? 'option[value="' + v + '"]' : 'input[data-fsn-v="' + k + '"][value="' + v + '"]') || v === defaults[k];
			};

			var readStore = function () {
				try {
					var o = JSON.parse(window.localStorage.getItem(KEY) || '{}');

					return o && typeof o === 'object' ? o : {};
				} catch (e) {
					return {};
				}
			};

			var writeStore = function (k, v) {
				if (!remember) {
					return;
				}

				try {
					var o = readStore();

					if (v === null) {
						delete o[k];
					} else {
						o[k] = v;
					}

					window.localStorage.setItem(KEY, JSON.stringify(o));
				} catch (e) { /* storage blocked: the choice still applies to this page */ }
			};

			var place = function (pos) {
				var nav = root.querySelector('.fsn-letters');
				var body = root.querySelector('.fsn-body');
				var main = root.querySelector('.fsn-main');

				if (!nav || !body || !main || !bar) {
					return;
				}

				root.classList.remove('fsn--rail-left', 'fsn--rail-right');
				nav.classList.remove('fsn-rail');

				if (pos === 'left') {
					body.insertBefore(nav, main);
				} else if (pos === 'right') {
					body.appendChild(nav);
				} else {
					bar.appendChild(nav);
				}

				if (pos !== 'top') {
					nav.classList.add('fsn-rail');
					root.classList.add('fsn--rail-' + pos);
				}
			};

			var apply = function () {
				LOOKS.forEach(function (l) { root.classList.remove('fsn--' + l); });
				root.classList.add('fsn--' + view.look);

				// Clean Chaos also keeps its old class so any CSS written for fsn--chaotic still applies.
				if (view.look === 'cleanchaos') {
					root.classList.add('fsn--chaotic');
				}

				if (view.mode === 'auto') {
					root.removeAttribute('data-fsn-mode');
				} else {
					root.setAttribute('data-fsn-mode', view.mode);
				}

				place(view.pos);
				root.classList.toggle('fsn--striped', view.stripes === 'on');

				var chk = vmenu.querySelector('input[data-fsn-v="stripes"]');

				if (chk) {
					chk.checked = view.stripes === 'on';
				}

				var sel = vmenu.querySelector('select[data-fsn-v="look"]');

				if (sel) {
					sel.value = view.look;
				}

				['mode', 'pos'].forEach(function (k) {
					var r = vmenu.querySelector('input[data-fsn-v="' + k + '"][value="' + view[k] + '"]');

					if (r) {
						r.checked = true;
					}
				});

				setBar();
			};

			var load = function () {
				var saved = remember ? readStore() : {};

				['look', 'mode', 'pos', 'stripes'].forEach(function (k) {
					var sv = canon(k, saved[k]);

					view[k] = offered(k, sv) ? sv : defaults[k];
				});
			};

			var announce = function () {
				root.dispatchEvent(new CustomEvent('fishionary:view', { bubbles: true, detail: { look: view.look, mode: view.mode, pos: view.pos, stripes: view.stripes } }));
			};

			vbox.hidden = false;
			load();
			apply();

			var closeView = function (back) {
				vmenu.hidden = true;
				vbtn.setAttribute('aria-expanded', 'false');

				if (back) {
					vbtn.focus();
				}
			};

			vbtn.addEventListener('click', function () {
				var open = vmenu.hidden;

				vmenu.hidden = !open;
				vbtn.setAttribute('aria-expanded', open ? 'true' : 'false');
			});

			vmenu.addEventListener('change', function (ev) {
				var k = ev.target.getAttribute('data-fsn-v');
				var val = k === 'stripes' ? (ev.target.checked ? 'on' : 'off') : canon(k, ev.target.value);

				if (!k || !offered(k, val)) {
					return;
				}

				view[k] = val;
				writeStore(k, view[k] === defaults[k] ? null : view[k]);
				apply();
				announce();
			});

			vmenu.addEventListener('click', function (ev) {
				if (!ev.target.closest('[data-fsn-v-reset]')) {
					return;
				}

				['look', 'mode', 'pos', 'stripes'].forEach(function (k) {
					view[k] = defaults[k];
					writeStore(k, null);
				});
				apply();
				announce();
			});

			vbox.addEventListener('keydown', function (ev) {
				if (ev.key === 'Escape' && !vmenu.hidden) {
					ev.stopPropagation();
					closeView(true);
				}
			});

			vbox.addEventListener('focusout', function (ev) {
				if (!vmenu.hidden && ev.relatedTarget && !vbox.contains(ev.relatedTarget)) {
					closeView(false);
				}
			});

			doc.addEventListener('click', function (ev) {
				if (!vmenu.hidden && !vbox.contains(ev.target)) {
					closeView(false);
				}
			});

			// Another glossary on this page, or another tab, changed the shared choice.
			var follow = function () {
				if (remember) {
					load();
					apply();
				}
			};

			doc.addEventListener('fishionary:view', function (ev) {
				if (ev.target !== root) {
					follow();
				}
			});

			window.addEventListener('storage', function (ev) {
				if (ev.key === KEY) {
					follow();
				}
			});
		}

		if (input) {
			input.addEventListener('input', function () {
				window.clearTimeout(timer);
				timer = window.setTimeout(run, 100);
			});

			input.addEventListener('keydown', function (ev) {
				if (ev.key === 'Escape' && input.value) {
					input.value = '';
					run();
				}
			});
		}

		root.addEventListener('click', function (ev) {
			var more = ev.target.closest('.fsn-more');

			if (more) {
				var cell = more.closest('[data-fsn-cut]');
				var open = !cell.classList.contains('fsn-open');

				auto = auto.filter(function (c) { return c !== cell; });
				setOpen(cell, open);

				return;
			}

			var letter = ev.target.closest('.fsn-letters a');

			if (letter && input && input.value) {
				// Clear the search first so the group is on the page when the browser follows the link.
				input.value = '';
				run();

				return;
			}

			var link = ev.target.closest('.fsn-rel a');

			if (link && link.hash.length > 1 && !ev.ctrlKey && !ev.metaKey && !ev.shiftKey && ev.button === 0) {
				var target = doc.getElementById(decodeURIComponent(link.hash.slice(1)));

				if (target && root.contains(target)) {
					ev.preventDefault();

					if (window.history && history.pushState) {
						history.pushState(null, '', link.hash);
					}

					jump(target);
				}
			}
		});

		window.addEventListener('hashchange', fromHash);
		window.addEventListener('resize', setBar);

		if (window.ResizeObserver && bar) {
			new ResizeObserver(setBar).observe(bar);
		}

		setBar();

		if (location.hash) {
			fromHash();
		}
	}

	function start() {
		[].forEach.call(doc.querySelectorAll('[data-fsn]'), init);
	}

	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
