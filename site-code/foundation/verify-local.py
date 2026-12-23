"""Read-only comparison against the registered LocalWP instance."""
import filecmp
import json
import subprocess
from pathlib import Path

HERE = Path(__file__).resolve().parent
CONTENT = Path.home() / "Local Sites/voelgoed-novamira/app/public/wp-content"


failures = []


def check(condition, message):
    if not condition:
        failures.append(message)
    return bool(condition)


documents = json.loads((HERE / "documents.json").read_text())
ids = [int(key) for key in documents]
query = """
if (home_url() !== 'http://localhost:10039') { exit(1); }
foreach (%s as $id) {
    $rows[$id] = [
        get_post_meta($id, '_bricks_page_content_2', true),
        get_post_meta($id, '_bricks_template_settings', true),
        get_post_meta($id, '_bricks_template_type', true)
    ];
}
echo wp_json_encode($rows);
""" % json.dumps(ids)
rows = json.loads(subprocess.check_output(["wp-nova", "eval", query]))
for key, spec in documents.items():
    elements, settings, kind = rows[key]
    if key == "124":
        # Bricks stored the previous installation's absolute placeholder path.
        for element in elements:
            svg = (element["settings"] or {}).get("icon", {}).get("svg", {})
            if svg.get("isPlaceholder") and svg.get("path", "").endswith(
                "/wp-content/themes/bricks/assets/images/placeholder-svg.svg"
            ):
                svg["path"] = "{WP_CONTENT_DIR}/themes/bricks/assets/images/placeholder-svg.svg"
    check(elements == json.loads((HERE / spec["elements"]).read_text()), f"Bricks {key} content differs")
    check((settings, kind) == (spec["settings"], spec["templateType"]), f"Bricks {key} settings differ")
if not failures:
    print(f"PASS {len(rows)} Bricks documents")

source = HERE.parent / "acf-json"
active = CONTENT / "themes/bricks-child/acf-json"
files = {p.name for p in source.glob("*.json")}
acf_ok = check(files and files == {p.name for p in active.glob("*.json")}, "ACF inventory differs")
for name in files:
    acf_ok &= check((active / name).is_file() and filecmp.cmp(source / name, active / name, shallow=False), f"ACF {name} differs")
if acf_ok:
    print(f"PASS {len(files)} ACF definitions")

for number, name in [(16, "broadcast"), (12, "programme"), (13, "readers-choice"), (14, "competition")]:
    path, = (CONTENT / "fluent-snippet-storage").glob(f"{number}-*.php")
    body = path.read_text().split("<Internal Doc End> ?>\n", 1)[1]
    expected = (HERE.parent / "fluent-snippets" / f"vg-{name}.php").read_text()
    if check(body.rstrip("\n") == expected.rstrip("\n"), f"Snippet {number} differs"):
        print(f"PASS snippet {number} ({name})")

if failures:
    raise SystemExit("\n".join(failures))
