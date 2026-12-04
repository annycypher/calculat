# -*- coding: utf-8 -*-
"""Извлечение полей форм финансовых калькуляторов (для кейсов пула 3c)."""
import io, re, json, sys
sys.stdout.reconfigure(encoding='utf-8')

BASE = r'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\calculators\finance'
SLUGS = ['credit','deposit','compound-interest','ndfl','vat','tax-freelancer',
         'sick-leave','vacation-pay','salary-delay','penalty','average-earnings',
         'alimony','ip-insurance','maternity','dosrochnoe']

out = {}
for s in SLUGS:
    with io.open(BASE + '\\' + s + '\\index.html', encoding='utf-8', errors='replace') as f:
        c = f.read()
    ids = re.findall(r'<([a-z0-9]+)[^>]*id="([^"]+)"[^>]*>', c)
    fields = []
    for tag, id_ in ids:
        if tag in ('input','select','textarea'):
            m = re.search(r'<' + tag + r'[^>]*id="' + re.escape(id_) + r'"[^>]*>', c)
            snippet = m.group(0) if m else ''
            placeholder = re.search(r'placeholder="([^"]*)"', snippet)
            labelm = re.search(r'<label[^>]*for="' + re.escape(id_) + r'"[^>]*>(.*?)</label>', c, re.S)
            val = re.search(r'value="([^"]*)"', snippet)
            fields.append({
                'id': id_,
                'tag': tag,
                'label': labelm.group(1).strip() if labelm else '',
                'placeholder': placeholder.group(1) if placeholder else '',
                'default': val.group(1) if val else '',
            })
    out[s] = fields

with io.open(r'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_tmp_fields.json', 'w', encoding='utf-8') as f:
    json.dump(out, f, ensure_ascii=False, indent=1)
for s, fields in out.items():
    print('===', s)
    for fl in fields:
        print('   %s | %s | %s | %s' % (fl['id'], fl['tag'], fl['label'], fl['placeholder']))
