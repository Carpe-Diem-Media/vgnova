"""Check the source-controlled Bricks discovery settings without loading WordPress."""
import json
import unittest
from pathlib import Path

HERE = Path(__file__).resolve().parent


def load(path):
    return json.loads((HERE / path).read_text(encoding="utf-8"))


class DiscoveryTests(unittest.TestCase):
    def check_condition(self, section, tag, comparison, value):
        [[condition]] = section["settings"]["_conditions"]
        self.assertEqual(condition["key"], "dynamic_data")
        self.assertEqual(condition["dynamic_data"], tag)
        self.assertEqual(condition["compare"], comparison)
        self.assertEqual(condition["value"], value)

    def test_search_discovery(self):
        patch = load("search.json")
        self.assertEqual(patch["page"], 2599)
        query = patch["settings"]["vsloop"]["query"]
        types = ["post", "tc_events", "mto-course", "uitsending", "person", "product"]
        self.assertEqual(query["post_type"], types)
        self.assertEqual(query["post_status"], ["publish"])
        self.assertIs(query["has_password"], False)
        self.assertEqual(query["orderby"], ["date", "ID"])
        self.assertEqual(query["posts_per_page"], 6)
        sort = patch["settings"]["vsordr"]
        self.assertIn("Presiese titel", sort["placeholder"])
        self.assertEqual([(o["optionSource"], o["optionOrder"]) for o in sort["sortOptions"]],
                         [("date", "DESC"), ("date", "ASC"), ("title", "ASC"), ("title", "DESC")])
        filters = patch["settings"]["vskind"]["customLabelMapping"]
        self.assertEqual([option["optionMetaValue"] for option in filters], types)
        clauses = {item["taxonomy"]: item for item in query["tax_query_advanced"]}
        for key in ("product_visibility", "course_visibility"):
            self.assertEqual(set(clauses[key]["terms"].split(",")),
                             {"exclude-from-search", "exclude-from-catalog", "outofstock"})
        self.assertEqual(clauses["product_type"]["terms"], "mto_course,mto_course_recurring")
        self.assertEqual(clauses["content_category"]["terms"], "46")
        self.assertTrue(clauses["content_category"]["include_children"])
        self.assertTrue(all(item["operator"] == "NOT IN" for item in clauses.values()))
        self.assertEqual(query["meta_query"], [{"key": "_masteriyo_course_id", "compare": "NOT EXISTS"}])
        elements = {item["id"]: item for item in patch["append"]}
        for item in elements.values():
            parent = item["parent"]
            children = elements[parent]["children"] if parent in elements else patch["children"][parent]
            self.assertEqual(children.count(item["id"]), 1)
        self.check_condition(elements["vsmet4"], "{post_type}", "==", "person")
        self.check_condition(elements["vsmet5"], "{post_type}", "==", "product")
        topics = elements["vstrow"]["settings"]["query"]
        self.assertTrue(topics["disable_query_merge"])
        self.assertEqual(topics["include"], [349, 363, 370, 377, 388, 396, 404])
        self.assertEqual(elements["vstlnk"]["settings"]["link"]["url"], "{term_url}")

    def test_search_active_filters(self):
        patch = load("search.json")
        self.assertEqual(patch["children"]["vsresu"], ["vsinfo", "vsactv", "vsgrid", "vspage"])
        active = next(e for e in patch["append"] if e["id"] == "vsactv")
        self.assertEqual(active["name"], "filter-active-filters")
        self.assertEqual(active["parent"], "vsresu")
        settings = active["settings"]
        self.assertEqual(settings["filterQueryId"], "vsloop")
        self.assertEqual(settings["excludeIds"], "vsordr")
        self.assertIn("data-vg-active", [attr["name"] for attr in settings["_attributes"]])

    def test_search_subtopics_and_contributor(self):
        patch = load("search.json")
        self.assertEqual(patch["removeSettings"], {"vstpcs": ["filterTermTopLevel"]})
        self.assertIs(patch["settings"]["vstpcs"]["filterHierarchical"], True)
        self.assertEqual(patch["children"]["vsctrl"], ["vsflhd", "vstype", "vstopc", "vspgrp"])
        picker = next(e["settings"] for e in patch["append"] if e["id"] == "vspick")
        self.assertEqual(picker["filterQueryId"], "vsloop")
        self.assertEqual(picker["filterNiceName"], "vg_persoon")
        self.assertEqual(picker["wpPostField"], "post_id")
        self.assertTrue(picker["filterHideCount"])


if __name__ == "__main__":
    unittest.main()
