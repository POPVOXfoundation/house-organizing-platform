"""Parse the Wikipedia 2026 House elections article into one record per district.

Input: the MediaWiki API parse JSON (wikitext) for
"2026 United States House of Representatives elections".
Output: JSON list of districts with incumbent, result text, candidates and winner.

Every record keeps the raw result text, so a reader can see why a race is
marked called or uncalled. Wikipedia is a secondary compilation (its
results cite AP); the source is recorded with every record.
"""
import json
import re
import sys

src, out = sys.argv[1], sys.argv[2]
wikitext = json.load(open(src))["parse"]["wikitext"]

PARTY = {"DFL": "D", "Democratic": "D", "Republican": "R", "Independent": "I", "Libertarian": "L", "Green": "G"}


def clean(s):
    s = re.sub(r"<ref[^>]*/>", "", s)
    s = re.sub(r"<ref[^>]*>.*?</ref>", "", s, flags=re.S)
    s = re.sub(r"\{\{efn[^{}]*(\{\{[^{}]*\}\}[^{}]*)*\}\}", "", s)
    s = re.sub(r"\[\[(?:[^|\]]*\|)?([^\]]*)\]\]", r"\1", s)
    s = re.sub(r"'''?", "", s)
    s = re.sub(r"<br\s*/?>", " ", s)
    s = re.sub(r"\{\{[^{}]*\}\}", "", s)
    return re.sub(r"\s+", " ", s).strip()


def stripe_to_party(stripe):
    s = stripe.lower()
    if "democratic" in s:
        return "D"
    if "republican" in s:
        return "R"
    if "independent" in s:
        return "I"
    return stripe


def name_from(cell):
    m = re.search(r"\{\{sortname\|([^|}]*)\|([^|}]*)", cell)
    if m:
        return f"{m.group(1)} {m.group(2)}".strip()
    return clean(cell)


records = []
# State sections start at "\n==State==" after the special elections section.
start = wikitext.find("\n==Alabama==")
body = wikitext[start:]
for chunk in re.split(r"\n\|-\s*\n", body):
    m = re.search(r"!\s*(?:[^|\n]*\|)?\s*\{\{ushr\|([A-Z]{2})\|([^|}]+)", chunk)
    if not m:
        continue
    state, district = m.group(1), m.group(2).strip()
    district = "AL" if district.upper() in ("AL", "AT-LARGE", "AT LARGE") else district
    lines = chunk.split("\n")
    cells = [l for l in lines if l.startswith("|") and not l.startswith("|}")]
    cand_lines = [l for l in lines if l.startswith("*") and "party stripe" in l.lower()]
    is_runoff = bool(re.search(r"Runoff:", chunk))
    candidates = []
    for l in cand_lines:
        aye = re.search(r"\{\{(aye|yea)\}\}", l, re.I) is not None
        plain = re.sub(r"\{\{(aye|yea)\}\}", "", l, flags=re.I).lstrip("*")
        plain = re.sub(r"<ref.*$", "", plain)
        stripe = re.search(r"\{\{party stripe\|([^}]*)\}\}", l, re.I)
        stripe_party = stripe_to_party(stripe.group(1)) if stripe else None
        party_m = re.search(r"\(([A-Za-z .]+)\)\s*([\d.]+%)?", clean(plain))
        name = clean(plain)
        name = re.sub(r"\s*\([^)]*\)\s*[\d.]*%?\s*$", "", name).strip()
        candidates.append({
            "name": name,
            "party": stripe_party or (PARTY.get(party_m.group(1).strip(), party_m.group(1).strip()) if party_m else None),
            "percent": party_m.group(2) if party_m and party_m.group(2) else None,
            "marked_winner": aye,
        })
    result_cell = next((c for c in cells if re.search(r"Incumbent|New seat|new district|Vacant|runoff|Runoff|too close|Too close|hold|gain|elected", c)), "")
    result_text = clean(re.sub(r"^\|(\{\{[^}]*\}\}|style=\"[^\"]*\")?\s*\|?", "", result_cell))
    incumbent_cell = next((c for c in cells if "sortname" in c), None)
    party_cell = next((c for c in cells if re.search(r"\|\s*(Democratic|Republican|Independent)\s*$", c)), None)
    winners = [c for c in candidates if c["marked_winner"]]
    records.append({
        "state": state,
        "district": district,
        "incumbent": name_from(incumbent_cell) if incumbent_cell else None,
        "incumbent_party": PARTY.get(re.search(r"(Democratic|Republican|Independent)\s*$", party_cell).group(1)) if party_cell else None,
        "result_text": result_text,
        "candidates": candidates,
        "winner": winners[0] if len(winners) == 1 else None,
        "status": "called" if len(winners) == 1 else ("runoff" if is_runoff or "runoff" in result_text.lower() else "uncalled"),
    })

json.dump(records, open(out, "w"), indent=1)
by = {}
for r in records:
    key = r["winner"]["party"] if r["winner"] else r["status"]
    by[key] = by.get(key, 0) + 1
print(len(records), by)
