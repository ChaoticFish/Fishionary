"""Generate a 1,000-row test glossary (not shipped). Usage: python3 gen_1000.py out.csv"""
import csv, random, sys
random.seed(42)
words = "system network access control data record review plan service report policy risk audit asset secure backup restore server client request response token certificate identity privilege baseline incident recovery continuity signal channel gateway protocol packet module component interface standard process library archive session policy threshold monitor inventory operate".split()
used, rows = set(), []
rows.append(['Acronym', 'Meaning', 'Definition', 'Related terms'])
letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'
while len(rows) < 1001:
    n = random.choice([2, 3, 3, 4, 4, 5])
    a = ''.join(random.choice(letters) for _ in range(n))
    if a in used:
        continue
    used.add(a)
    meaning = ' '.join(w.capitalize() for w in random.sample(words, random.choice([2, 3, 3, 4])))
    long = random.random() < 0.25
    sents = random.choice([1, 2]) if not long else random.choice([5, 6, 7])
    d = ' '.join((' '.join(random.sample(words, random.randint(6, 12))).capitalize() + '.') for _ in range(sents))
    rows.append([a, meaning, d, ''])
accs = [r[0] for r in rows[1:]]
for r in rows[1:]:
    k = random.choice([0, 0, 1, 2, 3])
    r[3] = '; '.join(random.sample(accs, k)) if k else ''
with open(sys.argv[1], 'w', newline='', encoding='utf-8') as f:
    csv.writer(f).writerows(rows)
