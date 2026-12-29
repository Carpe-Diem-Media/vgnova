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

    def check_path(self, elements, *ids):
        self.assertEqual(elements[ids[0]]["parent"], 0)
        for parent, child in zip(ids, ids[1:]):
            self.assertIn(child, elements[parent]["children"])
            self.assertEqual(elements[child]["parent"], parent)

    def test_topic_lists(self):
        bindings = load("topic-cards.json")
        self.assertEqual(set(bindings), {"1859", "2541"})
        for template, binding in bindings.items():
            elements = {item["id"]: item for item in binding["append"]}
            for prefix, kind, visibility in (
                ("vgdc", "mto-course", "course_visibility"),
                ("vgdp", "product", "product_visibility"),
            ):
                with self.subTest(template=template, kind=kind):
                    section = elements[prefix + "01"]
                    loop = elements[prefix + "05"]
                    link = elements[prefix + "06"]
                    self.check_condition(section, "{query_results_count:" + loop["id"] + "}", ">", "0")
                    self.check_path(elements, *(prefix + n for n in ("01", "02", "04", "05", "06")))
                    self.check_path(elements, prefix + "01", prefix + "02", prefix + "03")
                    self.assertEqual(link["settings"]["text"], "{post_title}")
                    self.assertEqual(link["settings"]["link"], {"type": "meta", "useDynamicData": "{post_url}"})
                    self.assertTrue(loop["settings"]["hasLoop"])
                    query = loop["settings"]["query"]
                    self.assertEqual(query["post_type"], [kind])
                    self.assertEqual(query["post_status"], ["publish"])
                    self.assertIs(query["has_password"], False)
                    self.assertTrue(query["disable_query_merge"])
                    self.assertEqual(query["posts_per_page"], 6)
                    self.assertEqual(query["orderby"], ["date", "ID"])
                    self.assertEqual(query["order"], ["DESC", "DESC"])
                    self.assertEqual(query.get("tax_query_relation", "AND"), "AND")
                    rules = {rule["taxonomy"]: rule for rule in query["tax_query_advanced"]}
                    for tax, field, operator, terms in (
                        ("content_topic", "term_id", "IN", "{term_id}"),
                        ("content_category", "term_id", "NOT IN", "46"),
                        (visibility, "slug", "NOT IN", "exclude-from-catalog,outofstock"),
                    ):
                        rule = rules[tax]
                        self.assertEqual((rule["field"], rule["operator"], rule["terms"]), (field, operator, terms))
                        if field == "term_id":
                            self.assertTrue(rule["include_children"])
                    if kind == "product":
                        product_type = rules["product_type"]
                        self.assertEqual(product_type["field"], "slug")
                        self.assertEqual(product_type["operator"], "NOT IN")
                        self.assertEqual(set(product_type["terms"].split(",")), {"mto_course", "mto_course_recurring"})
                        self.assertIn({"key": "_masteriyo_course_id", "compare": "NOT EXISTS"}, query["meta_query"])

    def test_subtopic_trail(self):
        trail = load("topic-trail.json")
        archive = load("../foundation/topic.json")
        intro = next(item for item in archive if item["id"] == trail["parent"])
        self.assertIn("c-vgarchive__intro", intro["settings"]["_cssClasses"].split())
        self.assertNotIn(trail["id"], [item["id"] for item in archive + load("topic-cards.json")["2541"]["append"]])
        self.assertEqual(trail["name"], "breadcrumbs")
        self.assertEqual(trail["settings"]["homeLabel"], "Tuis")
        self.assertNotIn("homeURL", trail["settings"])
        self.check_condition(trail, "{term_parent:plain}", "empty_not", "")

    def test_people_and_their_topics(self):
        people = load("topic-people.json")
        self.assertEqual(set(people), {"1859", "2541", "1734"})
        self.assertEqual(people["1859"]["append"], people["2541"]["append"])
        cards = {item["id"]: item for item in people["1859"]["append"]}
        self.check_path(cards, "vgpe01", "vgpe02", "vgpe03")
        self.check_path(cards, "vgpe01", "vgpe02", "vgpe04", "vgpe05", "vgpe06")
        self.check_condition(cards["vgpe01"], "{query_results_count:vgpe05}", ">", "0")
        self.assertTrue(cards["vgpe05"]["settings"]["hasLoop"])
        query = cards["vgpe05"]["settings"]["query"]
        self.assertEqual(query["post_type"], ["person"])
        self.assertEqual(query["post_status"], ["publish"])
        self.assertIs(query["has_password"], False)
        self.assertTrue(query["disable_query_merge"])
        self.assertEqual(query.get("tax_query_relation", "AND"), "AND")
        rules = {rule["taxonomy"]: rule for rule in query["tax_query_advanced"]}
        topic = rules["content_topic"]
        self.assertEqual((topic["field"], topic["terms"], topic["operator"]), ("term_id", "{term_id}", "IN"))
        self.assertTrue(topic["include_children"])
        self.assertEqual(cards["vgpe06"]["settings"]["link"], {"type": "meta", "useDynamicData": "{post_url}"})
        profile = {item["id"]: item for item in people["1734"]["append"]}
        self.check_path(profile, "vgpr01", "vgpr02", "vgpr04")
        self.check_condition(profile["vgpr01"], "{post_terms_content_topic:plain}", "empty_not", "")
        self.assertEqual(profile["vgpr04"]["settings"]["text"], "{post_terms_content_topic}")

    def test_return_links(self):
        bindings = load("return-links.json")
        self.assertEqual(set(bindings), {"1733", "124"})
        for template, binding in bindings.items():
            with self.subTest(template=template):
                elements = {item["id"]: item for item in binding["append"]}
                self.check_path(elements, "vgdl01", "vgdl02", "vgdl03")
                self.check_path(elements, "vgdl01", "vgdl02", "vgdl04")
                self.check_condition(elements["vgdl01"], "{post_terms_content_topic:plain}", "empty_not", "")
                self.assertEqual(elements["vgdl04"]["settings"]["text"], "{post_terms_content_topic}")


if __name__ == "__main__":
    unittest.main()
