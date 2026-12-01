import zipfile, os, sys

version = open('VERSION').read().strip()
base = 'fotozlecenia'
out = 'releases/fotozlecenia-%s.zip' % version
os.makedirs('releases', exist_ok=True)
if os.path.exists(out):
    os.remove(out)

files = []
for f in ['fotozlecenia.php', 'README.md', 'CHANGELOG.md', 'VERSION']:
    if os.path.isfile(f):
        files.append(f)
for d in ['includes', 'admin', 'aplikacja']:  # 2.8.0: aplikacja na telefon (HTML, CSS, JS, ikony)
    for root, _, fs in os.walk(d):
        for fn in fs:
            files.append(os.path.join(root, fn))

with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    for f in files:
        arc = base + '/' + f.replace(os.sep, '/')
        z.write(f, arc)

with zipfile.ZipFile(out) as z:
    # orig_filename, nie namelist(): na Windowsie zipfile przy odczycie zamienia `\` na `/` — kontrola byłaby ślepa.
    names = [i.orig_filename for i in z.infolist()]
    bad = [n for n in names if '\\' in n]
    print('out:', out)
    print('entries:', len(names), 'backslash:', len(bad))
    for n in names:
        print('  ', n)
