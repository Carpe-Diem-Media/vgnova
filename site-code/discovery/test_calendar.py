"""Check the source-controlled Bricks discovery settings without loading WordPress."""
import json
import unittest
from pathlib import Path

HERE = Path(__file__).resolve().parent


def load(path):
    return json.loads((HERE / path).read_text(encoding="utf-8"))


class DiscoveryTests(unittest.TestCase):
    def test_calendar(self):
        patch = load("calendar.json")
        self.assertEqual(patch["template"], 2565)
        self.assertEqual(patch["settings"]["evarrw"], {
            "text": "Meer oor die geleentheid",
            "link": {"type": "external", "url": "{post_url}"},
            "_cssClasses": "c-vgcalendar__link",
            "_attributes": [{"id": "evname", "name": "aria-label",
                             "value": "Meer oor die geleentheid: {post_title}"}],
        })
        controls = {e["id"]: e for e in patch["append"]}
        self.assertIn(".c-vgcalendar__link { scroll-margin-block: var(--space-xs); }",
                      controls["evtool"]["settings"]["_cssCustom"])
        self.assertEqual(controls["evtool"]["children"], ["evfilt", "evkind", "evarea", "evsort", "evback"])
        self.assertEqual(patch["parents"]["evfilt"], "evtool")
        for key in ("evkind", "evarea", "evsort", "evback"):
            self.assertEqual(controls[key]["settings"]["filterQueryId"], "evloop")
        self.assertEqual(controls["evkind"]["settings"]["filterTaxonomy"], "event_category")
        active = controls["evactv"]
        self.assertEqual(active["name"], "filter-active-filters")
        self.assertEqual(active["parent"], "evhead")
        self.assertEqual(patch["children"]["evhead"][-2:], [active["id"], "evstat"])
        summary = controls["evstat"]
        self.assertEqual(summary["name"], "query-results-summary")
        self.assertEqual(summary["parent"], "evhead")
        self.assertEqual(summary["settings"]["queryId"], "evloop")
        self.assertEqual(summary["settings"]["statsFormat"], "%total% geleenthede")
        self.assertEqual(active["settings"]["filterQueryId"], "evloop")
        self.assertEqual(active["settings"]["excludeIds"], "evsort")
        town = controls["evarea"]["settings"]
        self.assertEqual(town["filterSource"], "taxonomy")
        self.assertEqual(town["filterTaxonomy"], "event_town")
        self.assertEqual(town["filterNiceName"], "vg_dorp")
        self.assertTrue(town["filterHideEmpty"])
        self.assertNotIn("customFieldKey", town)
        self.assertEqual(controls["evback"]["settings"]["filterButtonType"], "reset")
        query = patch["settings"]["evloop"]["query"]
        self.assertEqual(query["post_status"], ["publish"])
        self.assertFalse(query["has_password"])
        self.assertNotIn("event_voelgoed_owned", json.dumps(patch))
        self.assertEqual(query["meta_key"], "event_date_time")
        self.assertEqual(controls["evsort"]["settings"]["sortOptions"][0]["optionMetaKey"], query["meta_key"])

    def test_event_town_editor(self):
        taxonomy = load("../acf-json/taxonomy_event_town.json")
        self.assertEqual(taxonomy["taxonomy"], "event_town")
        self.assertEqual(taxonomy["object_type"], ["tc_events"])
        self.assertEqual(taxonomy["meta_box"], "disabled")
        self.assertTrue(taxonomy["show_ui"])
        self.assertEqual(taxonomy["capabilities"]["manage_terms"], "manage_categories")
        for key in ("hierarchical", "publicly_queryable", "show_in_quick_edit", "show_in_rest"):
            self.assertFalse(taxonomy[key])
        group = load("../acf-json/group_vg_event_town.json")
        self.assertEqual(group["location"], [[{"param": "post_type", "operator": "==", "value": "tc_events"}]])
        [field] = group["fields"]
        self.assertEqual(field["type"], "taxonomy")
        self.assertEqual(field["taxonomy"], taxonomy["taxonomy"])
        self.assertEqual(field["field_type"], "select")
        self.assertNotEqual(field["name"], "event_location")
        for key in ("allow_null", "load_terms", "save_terms", "add_term"):
            self.assertTrue(field[key])
        for key in ("multiple", "required"):
            self.assertFalse(field[key])


if __name__ == "__main__":
    unittest.main()
