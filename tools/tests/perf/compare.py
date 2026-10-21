"""Bandingkan dua hasil pengukuran kecepatan (tools/tests/perf/hasil/*.json) jenis yang sama.

    python tools/tests/perf/compare.py <sebelum.json> <sesudah.json>
"""
import json
import statistics as st
import sys

a, b = (json.load(open(p, encoding='utf-8')) for p in sys.argv[1:3])
assert a['mode'] == b['mode'], 'jenis hasil berbeda (live vs app)'


def delta(x, y, unit=' ms'):
    if x is None or y is None:
        return f'{x} → {y}'
    d = y - x
    pct = f' ({d / x * 100:+.0f}%)' if x else ''
    return f'{x}{unit} → {y}{unit}  {d:+g}{unit}{pct}'


print(f"Sebelum: {a['waktu']}\nSesudah: {b['waktu']}\n")
if a['mode'] == 'live':
    print('== Jaringan (median)')
    for path in a['jaringan']:
        x, y = a['jaringan'][path], b['jaringan'].get(path, {})
        print(f"{path[:40]:40} TTFB {delta(x['ttfb'], y.get('ttfb'))} | ukuran {delta(x['kb'], y.get('kb'), ' KB')}")
    print('\n== Browser (median)')
    for prof in a['browser']:
        for kind in a['browser'][prof]:
            x, y = a['browser'][prof][kind], b['browser'][prof][kind]
            print(f"{prof:7} {kind:10} LCP {delta(x['lcp'], y['lcp'])} | load {delta(x['load'], y['load'])} | transfer {delta(x['kb'], y['kb'], ' KB')} | CLS {x['cls']} → {y['cls']}")
else:
    ka = {(h['role'], h['url']): h for h in a['halaman']}
    kb = {(h['role'], h['url']): h for h in b['halaman']}
    both = [k for k in ka if k in kb]
    print(f'{len(both)} halaman ada di kedua pengukuran\n')
    for key, label, unit in (('server_ms', 'Server', ' ms'), ('query', 'Query', ''), ('html_br_kb', 'HTML Brotli', ' KB'),
                             ('hp_lcp', 'HP-4G LCP', ' ms'), ('hp_load', 'HP-4G load', ' ms'), ('cls', 'CLS', '')):
        x = st.median(ka[k][key] for k in both)
        y = st.median(kb[k][key] for k in both)
        print(f'{label:12} median {delta(round(x, 3), round(y, 3), unit)}   | terburuk {max(ka[k][key] for k in both)} → {max(kb[k][key] for k in both)}')
    print('\n== Per role (median server ms / HP-4G LCP ms)')
    for role in dict.fromkeys(r for r, _ in both):
        ks = [k for k in both if k[0] == role]
        print(f"{role:10} server {delta(st.median(ka[k]['server_ms'] for k in ks), st.median(kb[k]['server_ms'] for k in ks))} | "
              f"LCP {delta(st.median(ka[k]['hp_lcp'] for k in ks), st.median(kb[k]['hp_lcp'] for k in ks))}")
    print('\n== Perubahan terbesar per halaman (HP-4G LCP)')
    for k in sorted(both, key=lambda k: -abs(kb[k]['hp_lcp'] - ka[k]['hp_lcp']))[:6]:
        print(f"{k[0]:10} {k[1][:34]:34} {delta(ka[k]['hp_lcp'], kb[k]['hp_lcp'])}")
