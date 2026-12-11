#!/usr/bin/env python3
"""issue_form_test.py <repo root>: the issue form the Report tab opens and the note the Report tab writes into it agree: the
field a user is told to put the report file in is one that takes files. Written: 2026-12-11.
GitHub's form schema (https://docs.github.com/en/communities/using-templates-to-encourage-useful-issues-and-pull-requests/syntax-for-githubs-form-schema):
"Contributors can also attach files in textarea fields", and for a textarea's render key: "When this key is provided, the
text area will not expand for file attachments or Markdown editing." """
import re, sys
root = sys.argv[1]; fails = 0
def check(name, cond, detail=""):
    global fails
    print(("PASS " if cond else "FAIL ") + name + (f"  [{detail}]" if detail and not cond else "")); fails += not cond
form = open(f"{root}/.github/ISSUE_TEMPLATE/hardware-report.yml").read()
js = open(f"{root}/src/usr/local/emhttp/plugins/synology-hardware/js/synohw-report.js").read()
# the form's fields: a plain list of "- type:" items with id, label, description and render on a line each
fields = []
for block in re.split(r"(?m)^  - type: ", form.split("\nbody:\n", 1)[1])[1:]:
    def g(k, block=block):
        m = re.search(rf"(?m)^ +{k}: (.*)$", block); return m[1].strip() if m else None
    fields.append({"type": block.split("\n", 1)[0].strip(), "id": g("id"), "label": g("label"), "description": g("description") or "", "render": g("render")})
def takes_files(f): return f["type"] == "textarea" and f["render"] is None
by_id = {f["id"]: f for f in fields if f["id"]}; by_label = {f["label"]: f for f in fields if f["label"]}
check("issue form: the report itself goes into the field with id body, which is shown as text", "body" in by_id and by_id["body"]["render"] == "text" and "&body=" in js, str(by_id.get("body")))
m = re.search(r"var note = (.*);\n", js); note = m[1] if m else ""          # what the Report tab writes when the report is too long for a link
named = re.search(r'"([^"]+)" field', note)
target = by_label.get(named[1]) if named else by_id.get("body")            # no field named: "here" is the field the note is written into
check("issue form: the field the too-long note sends the report file to exists and takes attached files (a textarea without render)",
      bool(note) and target is not None and takes_files(target), f"note: {note[:200]} -> field: {target}")
told = [f for f in fields if re.search(r"\b(attach|drag)", f["description"])]
check("issue form: every field whose description asks for a file takes attached files", bool(told) and all(takes_files(f) for f in told), str([(f["id"], f["render"]) for f in told]))
print("RESULT:", "ALL PASS" if not fails else f"{fails} FAILED"); sys.exit(1 if fails else 0)
