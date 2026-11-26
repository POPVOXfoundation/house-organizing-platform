"""Build the demo's seed files from downloaded public sources.

Run from the data/ folder:  python3 -I scripts/build_seed.py

Inputs (data/sources/raw/, not committed; see data/sources/manifest.json):
  popvox-members.json            POPVOX members API (CongressLink), current Members
  legislators-current.json       unitedstates/congress-legislators, current legislators
  legislators-social-media.json  unitedstates/congress-legislators, official social accounts
  committees-current.json        unitedstates/congress-legislators, committees and subcommittees
  hman-119-pg463.htm             GPO House Manual, 119th Congress, Rule X
  parsed-2026.json               2026 House results parsed from Wikipedia (scripts/parse_wiki_results.py)

Outputs (data/seed/, committed):
  members-119.json, committees-119.json, committee-seats-119.json,
  rule-x-jurisdiction-119.json, election-2026.json
"""
import hashlib
import html
import json
import os
import re
import unicodedata
from datetime import datetime, timezone

RAW = "sources/raw"
SEED = "seed"
os.makedirs(SEED, exist_ok=True)


def load(name):
    with open(os.path.join(RAW, name), encoding="utf-8") as f:
        return json.load(f)


def write(name, data):
    with open(os.path.join(SEED, name), "w", encoding="utf-8") as f:
        json.dump(data, f, indent=1, ensure_ascii=False)
        f.write("\n")


def norm(s):
    s = unicodedata.normalize("NFKD", s or "").encode("ascii", "ignore").decode().lower()
    s = re.sub(r"\b(jr|sr|ii|iii|iv)\b\.?", "", s)
    return re.sub(r"[^a-z ]", "", s).split()


# ---------------------------------------------------------------- Members
popvox = load("popvox-members.json")
legislators = {l["id"]["bioguide"]: l for l in load("legislators-current.json")}
social = {s["id"]["bioguide"]: s["social"] for s in load("legislators-social-media.json")}

members = []
for m in popvox["data"]:
    role = m.get("current_role") or {}
    if role.get("title") not in ("Representative", "Delegate", "Resident Commissioner") or not role.get("is_active"):
        continue
    bio = m["bioguide_id"]
    leg = legislators.get(bio, {})
    house_terms = [t for t in leg.get("terms", []) if t["type"] == "rep"]
    members.append({
        "bioguide_id": bio,
        "name": m["full_name"],
        "first_name": m["first_name"],
        "last_name": m["last_name"],
        "party": (role.get("party") or m.get("party") or {}).get("abbreviation"),
        "state": role["jurisdiction"]["state"],
        "district": role["jurisdiction"].get("district") or "AL",
        "title": role["title"],
        "photo_url": m.get("avatar_url"),
        "first_house_term_start": house_terms[0]["start"] if house_terms else None,
        "current_term_start": house_terms[-1]["start"] if house_terms else role.get("start_date"),
        "house_terms": len(house_terms),
        "official_url": house_terms[-1].get("url") if house_terms else None,
        "social": social.get(bio, {}),
        "sources": ["popvox-members"] + (["congress-legislators"] if leg else []),
    })
# Fill gaps: current Representatives in congress-legislators that the POPVOX
# feed does not list (for example, recent special-election winners).
have = {m["bioguide_id"] for m in members}
TITLES = {"AS": "Delegate", "DC": "Delegate", "GU": "Delegate", "MP": "Delegate", "VI": "Delegate", "PR": "Resident Commissioner"}
PARTY_ABBR = {"Democrat": "D", "Republican": "R", "Independent": "I"}
for bio, leg in legislators.items():
    t = leg["terms"][-1]
    if t["type"] != "rep" or bio in have:
        continue
    house_terms = [x for x in leg["terms"] if x["type"] == "rep"]
    members.append({
        "bioguide_id": bio,
        "name": leg["name"].get("official_full") or f"{leg['name']['first']} {leg['name']['last']}",
        "first_name": leg["name"]["first"], "last_name": leg["name"]["last"],
        "party": PARTY_ABBR.get(t.get("party"), t.get("party")),
        "state": t["state"], "district": "AL" if t.get("district") in (0, None) else str(t["district"]),
        "title": TITLES.get(t["state"], "Representative"),
        "photo_url": f"https://unitedstates.github.io/images/congress/450x550/{bio}.jpg",
        "first_house_term_start": house_terms[0]["start"], "current_term_start": house_terms[-1]["start"],
        "house_terms": len(house_terms),
        "official_url": t.get("url"), "social": social.get(bio, {}),
        "sources": ["congress-legislators"],
        "source_note": "Not in the POPVOX members feed as of retrieval.",
    })
members.sort(key=lambda x: (x["state"], str(x["district"]).zfill(2)))
write("members-119.json", members)

# ------------------------------------------------------------- Committees
committees = []
for c in load("committees-current.json"):
    if c["type"] != "house":
        continue
    committees.append({
        "id": c["thomas_id"], "parent_id": None, "name": c["name"].replace("House ", "", 1),
        "kind": "select" if "Select" in c["name"] else "standing", "url": c.get("url"),
    })
    for s in c.get("subcommittees", []):
        committees.append({
            "id": c["thomas_id"] + s["thomas_id"], "parent_id": c["thomas_id"],
            "name": "Subcommittee on " + s["name"], "kind": "subcommittee", "url": None,
        })
write("committees-119.json", committees)
known = {c["id"] for c in committees}

# --------------------------------------------------------- Committee seats
seats = []
for m in popvox["data"]:
    role = m.get("current_role") or {}
    if not role.get("is_active") or role.get("title") not in ("Representative", "Delegate", "Resident Commissioner"):
        continue
    for c in m.get("committees") or []:
        if not c.get("is_current") or c.get("congress") != 119 or not c["code"].lower().startswith(("hs", "hl")):
            continue
        code = c["code"].upper()
        cid = code[:4] if code.endswith("00") else code
        seats.append({
            "committee_id": cid, "bioguide_id": m["bioguide_id"],
            "party": (role.get("party") or {}).get("abbreviation"),
            "rank": c.get("rank"), "position": c.get("role"), "known_committee": cid in known,
        })
gap = {m["bioguide_id"] for m in members if m["sources"] == ["congress-legislators"]}
for code, roster in load("committee-membership-current.json").items():
    if not code.startswith(("HS", "HL")):
        continue
    for r in roster:
        if r.get("bioguide") in gap:
            party = next(m["party"] for m in members if m["bioguide_id"] == r["bioguide"])
            seats.append({"committee_id": code, "bioguide_id": r["bioguide"], "party": party, "rank": r.get("rank"),
                          "position": r.get("title") or "Member", "known_committee": code in known})
write("committee-seats-119.json", seats)

# ------------------------------------------------------- Rule X, clause 1
NAME_TO_ID = {
    "Agriculture": "HSAG", "Appropriations": "HSAP", "Armed Services": "HSAS", "the Budget": "HSBU",
    "Education and Workforce": "HSED", "Energy and Commerce": "HSIF", "Ethics": "HSSO",
    "Financial Services": "HSBA", "Foreign Affairs": "HSFA", "Homeland Security": "HSHM",
    "House Administration": "HSHA", "the Judiciary": "HSJU", "Natural Resources": "HSII",
    "Oversight and Government Reform": "HSGO", "Rules": "HSRU", "Science, Space, and Technology": "HSSY",
    "Small Business": "HSSM", "Transportation and Infrastructure": "HSPW", "Veterans' Affairs": "HSVR",
    "Ways and Means": "HSWM",
}
text = open(os.path.join(RAW, "hman-119-pg463.htm"), encoding="utf-8", errors="ignore").read()
text = html.unescape(re.sub(r"<[^>]+>", "", text))
text = re.sub(r"\[\[Page \d+\]\]", "", text)
start = text.find("  (a) Committee on Agriculture.")
end = text.find("General oversight responsibilities", start)
paragraphs = [p for p in re.split(r"\n\s*\n", text[start:end]) if p.strip()]

entries, current = [], None
for p in paragraphs:
    head = re.match(r"^  \(([a-z])\) Committee on (.+)\.\s*$", p.strip("\n"))
    flat = re.sub(r"\s+", " ", p).strip()
    if head:
        current = {"letter": head.group(1), "name": head.group(2)}
        continue
    if current is None or flat.startswith("Sec. "):
        continue
    cid = NAME_TO_ID[current["name"]]
    # A page break can print the end of an item just before the item's own
    # number, in the same paragraph. Reattach that fragment to the item.
    parts = re.split(r"\n(?=\s{4,}\(\d+\)\s)", p)
    prefix = None
    if parts and not re.match(r"^\s{4,}\(\d+\)", parts[0]):
        first = re.sub(r"\s+", " ", parts[0]).strip()
        if len(parts) > 1 and not parts[0].startswith(" ") and first[:1].islower():
            prefix, parts = first, parts[1:]
    for part in parts:
        item = re.match(r"^\s{4,}\((\d+)\)\s+(.*)", part, re.S)
        sub = re.match(r"^\s{8,}\(([A-Z])\)\s+(.*)", part, re.S)
        body_flat = re.sub(r"\s+", " ", part).strip()
        if item:
            body = re.sub(r"\s+", " ", item.group(2)).strip()
            if prefix:
                body, prefix = f"{body} {prefix}", None
            entries.append({
                "id": f"{cid}-{item.group(1)}",
                "committee_id": cid,
                "citation": f"House Rule X, clause 1({current['letter']})({item.group(1)})",
                "text": body,
            })
        elif sub and entries and entries[-1]["committee_id"] == cid:
            entries[-1]["text"] += f" ({sub.group(1)}) " + re.sub(r"\s+", " ", sub.group(2)).strip()
        elif not part.startswith(" ") and body_flat.startswith("The committee shall"):
            entries.append({
                "id": f"{cid}-note",
                "committee_id": cid,
                "citation": f"House Rule X, clause 1({current['letter']})",
                "text": body_flat,
            })
write("rule-x-jurisdiction-119.json", entries)

# ------------------------------------------------------- 2026 results
results = load("parsed-2026.json")
current_reps = [m for m in members]


NICK = {"jim": "james", "bill": "william", "bob": "robert", "rob": "robert", "chris": "christopher", "hal": "harold",
        "tom": "thomas", "nick": "nicholas", "pat": "patrick", "dan": "daniel", "don": "donald", "rich": "richard",
        "mike": "michael", "greg": "gregory", "brad": "bradley", "lou": "luis", "gil": "gilbert", "tim": "timothy",
        "herb": "herbert", "ted": "edward", "andy": "andrew", "joe": "joseph", "ben": "benjamin", "sam": "samuel"}


def match(name, state, district, result_text):
    n = norm(re.sub(r"\(.*$", "", name))
    if not n:
        return None
    in_state = [m for m in current_reps if m["state"] == state]
    last = [m for m in in_state if norm(m["last_name"])[-1:] == n[-1:] or n[-1] in norm(m["name"])]
    if len(last) == 1:
        return last[0]["bioguide_id"]
    first = NICK.get(n[0], n[0])
    narrowed = [m for m in last if norm(m["first_name"])[:1] and NICK.get(norm(m["first_name"])[0], norm(m["first_name"])[0])[:3] == first[:3]]
    if len(narrowed) == 1:
        return narrowed[0]["bioguide_id"]
    # "Incumbent re-elected": the winner is the Member who holds this seat.
    if "re-elected" in result_text.lower():
        seat = [m for m in in_state if str(m["district"]) == str(district)]
        if len(seat) == 1 and norm(seat[0]["last_name"])[-1:] == n[-1:]:
            return seat[0]["bioguide_id"]
    return None


def provisional_id(name, state):
    return "provisional:" + state.lower() + "-" + "-".join(norm(name))


# Former Members returning to the House already have Bioguide IDs.
historical = load("legislators-historical.json")


def match_former(name, state):
    n = norm(re.sub(r"\(.*$", "", name))
    hits = []
    for l in historical:
        reps = [t for t in l["terms"] if t["type"] == "rep" and t["state"] == state and t["start"] >= "1990"]
        if not reps:
            continue
        last = norm(l["name"]["last"])
        first = NICK.get(norm(l["name"]["first"])[0], norm(l["name"]["first"])[0]) if norm(l["name"]["first"]) else ""
        if last[-1:] == n[-1:] and first[:3] == NICK.get(n[0], n[0])[:3]:
            hits.append(l["id"]["bioguide"])
    return hits[0] if len(hits) == 1 else None


elect = []
for r in results:
    w = r["winner"]
    bio = match(w["name"], r["state"], r["district"], r["result_text"]) if w else None
    former = match_former(w["name"], r["state"]) if w and not bio else None
    elect.append({
        "state": r["state"], "district": r["district"], "status": r["status"],
        "incumbent": r["incumbent"], "incumbent_party": r["incumbent_party"], "result_text": r["result_text"],
        "winner": None if not w else {
            "name": re.sub(r"\s*\(.*$", "", w["name"]).strip(), "party": w["party"], "percent": w["percent"],
            "person_id": f"bioguide:{bio or former}" if (bio or former) else provisional_id(w["name"], r["state"]),
            "bioguide_id": bio or former, "returning": bio is not None, "former_member": former is not None,
        },
        "candidates": [{"name": c["name"], "party": c["party"], "percent": c["percent"]} for c in r["candidates"]],
    })
write("election-2026.json", elect)

# -------------------------------------------------------------- Manifest
manifest = json.load(open("sources/manifest.json")) if os.path.exists("sources/manifest.json") else {"sources": {}}
for name in sorted(os.listdir(RAW)):
    path = os.path.join(RAW, name)
    entry = manifest["sources"].setdefault(name, {})
    entry["sha256"] = hashlib.sha256(open(path, "rb").read()).hexdigest()
    entry["bytes"] = os.path.getsize(path)
manifest["built_at"] = datetime.now(timezone.utc).isoformat()
json.dump(manifest, open("sources/manifest.json", "w"), indent=1)

print("members", len(members), "| committees", len(committees), "| seats", len(seats),
      "| seats on unknown committees", sum(1 for s in seats if not s["known_committee"]),
      "| rule X entries", len(entries), "| 2026 districts", len(elect),
      "| returning", sum(1 for e in elect if e["winner"] and e["winner"]["returning"]),
      "| former Members returning", sum(1 for e in elect if e["winner"] and e["winner"]["former_member"]),
      "| new without Bioguide ID", sum(1 for e in elect if e["winner"] and not e["winner"]["bioguide_id"]))
