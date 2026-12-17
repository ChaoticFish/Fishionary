#!/usr/bin/env python3
"""Build Fishionary: check versions and CSS order, minify, stamp the install check, write the zips.

Usage: python3 build.py
Needs: node with terser and csso (TOOLS env var = folder holding node_modules, default ../tools).
Writes dist/mod_fishionary-<version>.zip (install), dist/mod_fishionary-<version>-source.zip and dist/fishionary-demo.html.
The update XML is made in the update-server chat from the install zip; this script prints the SHA-256 to hand over.
"""
import hashlib, os, re, shutil, subprocess, sys, tempfile, zipfile

ROOT = os.path.dirname(os.path.abspath(__file__))
TOOLS = os.environ.get('TOOLS', os.path.join(ROOT, '..', 'tools'))
STAMP = (2026, 12, 16, 0, 0, 0)
NAME = 'mod_fishionary'
CSS_FILES = ['media/css/fishionary.css', 'media/css/fishionary-looks.css']

INSTALL = ['mod_fishionary.xml', 'script.php', 'LICENSE.txt', 'README.md', 'services', 'src', 'tmpl', 'language', 'media']
VERSION_FILES = ['services/provider.php', 'src/Dispatcher/Dispatcher.php', 'src/Helper/FishionaryHelper.php', 'tmpl/default.php', 'script.php', 'media/js/fishionary.js', 'media/css/fishionary.css', 'media/css/fishionary-looks.css', 'src/Source/SourceInterface.php', 'src/Source/FileSource.php']


def read(rel):
    with open(os.path.join(ROOT, rel), encoding='utf-8') as f:
        return f.read()


def fail(msg):
    sys.exit('BUILD STOPPED: ' + msg)


def version_check():
    ver = re.search(r'<version>([^<]+)</version>', read('mod_fishionary.xml')).group(1)
    problems = []
    if re.search(r'"version":\s*"([^"]+)"', read('media/joomla.asset.json')).group(1) != ver:
        problems.append('media/joomla.asset.json')
    for rel in VERSION_FILES:
        m = re.search(r'@version\s+(\S+)', read(rel))
        if not m or m.group(1) != ver:
            problems.append(rel)
    if not re.search(r'^###\s+' + re.escape(ver) + r'\b', read('README.md'), re.M):
        problems.append('README.md (no changelog entry for %s)' % ver)
    if problems:
        fail('version %s is not set in: %s' % (ver, ', '.join(problems)))
    return ver


def css_order_check():
    css = ''
    for rel in CSS_FILES:
        css += re.sub(r'/\*.*?\*/', '', read(rel), flags=re.S)
    bad = []
    for sel, body in re.findall(r'([^{}]+)\{([^{}]*)\}', css):
        sel = sel.strip()
        if sel.startswith('@keyframes') or sel.startswith('from') or sel.startswith('to'):
            continue
        props = re.findall(r'(?:^|;)\s*([\w-]+)\s*:', body)
        if props != sorted(props):
            bad.append('%s -> %s' % (sel, ', '.join(props)))
    if bad:
        fail('CSS properties are not in alphabetical order:\n  ' + '\n  '.join(bad))


def minify():
    node = shutil.which('node') or fail('node not found')
    csso = os.path.join(TOOLS, 'node_modules', '.bin', 'csso')
    terser = os.path.join(TOOLS, 'node_modules', '.bin', 'terser')
    for tool in (csso, terser):
        if not os.path.exists(tool):
            fail('missing ' + tool + ' (npm install terser csso in the tools folder)')
    for rel in CSS_FILES:
        subprocess.check_call([csso, os.path.join(ROOT, rel), '--output', os.path.join(ROOT, rel.replace('.css', '.min.css'))])
    subprocess.check_call([terser, os.path.join(ROOT, 'media/js/fishionary.js'), '-c', '-m', '--comments', '/^!/', '-o', os.path.join(ROOT, 'media/js/fishionary.min.js')])


def files_under(rel):
    full = os.path.join(ROOT, rel)
    if os.path.isfile(full):
        return [rel]
    out = []
    for d, dirs, names in os.walk(full):
        dirs[:] = sorted(x for x in dirs if x != '__pycache__')
        for n in sorted(names):
            out.append(os.path.relpath(os.path.join(d, n), ROOT).replace(os.sep, '/'))
    return out


def sha(data):
    return hashlib.sha256(data.replace(b'\r\n', b'\n')).hexdigest()


def write_zip(path, items):
    """items: list of (name, bytes). Fixed timestamps so the same source gives the same zip."""
    with zipfile.ZipFile(path, 'w', zipfile.ZIP_DEFLATED) as z:
        for name, data in sorted(items):
            info = zipfile.ZipInfo(name, date_time=STAMP)
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o644 << 16
            z.writestr(info, data)


def main():
    ver = version_check()
    css_order_check()
    minify()

    install = []
    for rel in INSTALL:
        install += files_under(rel)
    install = [r for r in install if not r.endswith('.pyc')]

    blobs = {r: open(os.path.join(ROOT, r), 'rb').read() for r in install}
    expected = ''.join("\n\t\t\t\t\t'%s' => '%s'," % (r, sha(b)) for r, b in sorted(blobs.items()) if r != 'script.php')
    script = blobs['script.php'].decode('utf-8')
    if 'array(/*EXPECTED*/)' not in script:
        fail('script.php has no /*EXPECTED*/ placeholder')
    blobs['script.php'] = script.replace('array(/*EXPECTED*/)', 'array(' + expected + "\n\t\t\t\t)").encode('utf-8')

    dist = os.path.join(ROOT, 'dist')
    os.makedirs(dist, exist_ok=True)
    inst = os.path.join(dist, '%s-%s.zip' % (NAME, ver))
    write_zip(inst, list(blobs.items()))

    src_items = []
    for rel in sorted(os.listdir(ROOT)):
        if rel in ('dist', '__pycache__', '.git'):
            continue
        for f in files_under(rel):
            if f.endswith('.pyc'):
                continue
            src_items.append((NAME + '/' + f, open(os.path.join(ROOT, f), 'rb').read()))
    src = os.path.join(dist, '%s-%s-source.zip' % (NAME, ver))
    write_zip(src, src_items)

    subprocess.check_call(['php', os.path.join(ROOT, 'demo', 'make_demo.php'), os.path.join(dist, 'fishionary-demo.html')])

    data = open(inst, 'rb').read()
    print('Fishionary %s' % ver)
    print('  install zip : %s  %.1f KB' % (os.path.basename(inst), len(data) / 1024))
    print('  SHA-256     : %s' % hashlib.sha256(data).hexdigest())
    print('  source zip  : %s  %.1f KB' % (os.path.basename(src), os.path.getsize(src) / 1024))
    print('  requires    : Joomla 5 or 6, PHP 8.2+')
    print('  css min     : %d -> %d bytes, js min: %d -> %d bytes' % (
        len(read('media/css/fishionary.css')), len(read('media/css/fishionary.min.css')),
        len(read('media/js/fishionary.js')), len(read('media/js/fishionary.min.js'))))


if __name__ == '__main__':
    main()
