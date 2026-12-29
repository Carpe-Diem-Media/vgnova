"""Check the three Bricks patches without applying them to WordPress."""
import json
from pathlib import Path
import unittest


class PortalRecipe(unittest.TestCase):
    pages = json.loads(Path(__file__).with_name("member-portal.json").read_text())

    def test_preserve_account_navigation_and_heading(self):
        self.assertEqual(set(self.pages), {"990", "991", "992"})
        for page, prefix, back in (("990", "vgmh", "vgrm00"), ("991", "vgvk", "vgrv00"), ("992", "vgnw", "vgrn00")):
            patch = self.pages[page]
            self.assertEqual(patch["before"], [prefix + n for n in ("03", "04", "05")] + [back])
            self.assertEqual(patch["remove"], [prefix + "05", prefix + "06"])
            parents = {patch["container"]: patch["after"]}
            for node in patch["insert"]:
                self.assertNotIn(node["id"], parents)
                parents[node["id"]] = node["children"]
                self.assertIn(node["id"], parents[node["parent"]])
            roots = [n["id"] for n in patch["insert"] if n["parent"] == patch["container"]]
            self.assertEqual(patch["after"], patch["before"][:2] + roots + [back])

    def test_provider_controls_results_and_actions(self):
        for page, patch in self.pages.items():
            settings = [node["settings"] for node in patch["insert"]]
            loops = [s["query"] for s in settings if s.get("hasLoop")]
            self.assertEqual([q["vg_query_type"] for q in loops], ["vgmp_portal_navigation", "vgmp_premium_content"])
            self.assertTrue(all(q["post_type"] == ["vgmp_empty"] for q in loops))
            mode = "all" if page == "990" else "auto"
            self.assertEqual([s["shortcode"] for s in settings if "shortcode" in s],
                             [f'[vgmp_member_hub programme="{mode}" available_only="true" show_header="false" limit="50"]'])


if __name__ == "__main__":
    unittest.main()
