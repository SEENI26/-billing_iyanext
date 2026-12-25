#!/bin/sh
# Runs the backend tests in parallel and prints a short summary.
cd "$(dirname "$0")/../backend" || exit 1
out=$(mktemp)
php artisan test --parallel --recreate-databases "$@" > "$out" 2>&1
code=$?
python3 - "$out" <<'PY'
import sys,re,json
s=open(sys.argv[1],errors='replace').read()
try:
    d=json.loads(s[s.index('{'):s.rindex('}')+1])
    print({k:v for k,v in d.items() if not isinstance(v,(list,dict))})
    for k,v in d.items():
        if isinstance(v,list):
            for f in v:
                if isinstance(f,dict): print('\n--',k,f.get('test','').split('::')[-1],'\n',f.get('message','')[:700],'\n',[t.split('/backend/')[-1] for t in f.get('trace',[]) if '/vendor/' not in t][:4])
except ValueError:
    print(s[-5000:])
PY
rm -f "$out"
exit $code
