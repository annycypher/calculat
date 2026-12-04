# -*- coding: utf-8 -*-
"""Извлекает input кейса из _golden/cases.json по slug и id кейса."""
import io, json, sys

slug = sys.argv[1]
case_id = sys.argv[2]
cases = json.load(io.open(r'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_golden\cases.json', encoding='utf-8'))
for case in cases['calculators'][slug]['cases']:
    if case['id'] == case_id:
        with io.open(r'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_tmp_live_in.json', 'w', encoding='utf-8') as f:
            json.dump(case['input'], f, ensure_ascii=False)
        print('ok', case_id)
        sys.exit(0)
print('CASE NOT FOUND', case_id)
sys.exit(1)
