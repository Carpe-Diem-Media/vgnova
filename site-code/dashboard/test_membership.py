import json
import unittest
from pathlib import Path


RECIPE = Path(__file__).with_name('membership.json')


class MembershipRecipeTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.recipe = json.loads(RECIPE.read_text())
        cls.elements = {element['id']: element for element in cls.recipe['append']}

    def test_existing_recipe_and_tree(self):
        self.assertEqual(self.recipe['page'], 1156)
        self.assertEqual(self.recipe['beforeSha256'], 'f3358e5d5c76ffb2ddf88d8a32a4c0184d21c8e12ae91ac6bf0e87221f803cda')
        children = self.recipe['children']['vgs102']
        self.assertEqual([x for x in children if x in {'vgs103', 'vgs104', 'vmbrow', 'vmbhub', 'vgs105', 'vmbnav'}], ['vgs103', 'vgs104', 'vmbrow', 'vmbhub', 'vgs105', 'vmbnav'])
        self.assertEqual(len(self.elements), len(self.recipe['append']))
        for element in self.elements.values():
            for child in element['children']:
                self.assertEqual(self.elements[child]['parent'], element['id'])


    def test_one_programme_label(self):
        labels = [e for e in self.recipe['append'] if e['id'].startswith('vpg')]
        expected = {
            'vriendinneklub': ['Jou program: Vriendinneklub'],
            'voelgoednetwerk': ['Jou program: Voelgoednetwerk'],
            'combined': ['Jou programme: Vriendinneklub en Voelgoednetwerk'],
            '': [],
            'unknown': [],
        }
        for label in labels:
            self.assertEqual(label['parent'], 'vgs102')
            self.assertEqual(self.recipe['children']['vgs102'].count(label['id']), 1)
            self.assertEqual(label['name'], 'text-basic')
            self.assertEqual(set(label['settings']), {'tag', 'text', '_conditions'})
            self.assertEqual(label['settings']['tag'], 'p')
            groups = label['settings']['_conditions']
            self.assertEqual([len(group) for group in groups], [1])
            condition = groups[0][0]
            self.assertEqual(condition['key'], 'dynamic_data')
            self.assertEqual(condition['dynamic_data'], '{vg_dashboard_programme}')
            self.assertEqual(condition['compare'], '==')
        for programme, visible in expected.items():
            self.assertEqual([e['settings']['text'] for e in labels
                              if e['settings']['_conditions'][0][0]['value'] == programme], visible)

    def test_benefits_remain_on_the_provider_hub(self):
        self.assertNotIn('vgmp_current_user_perks', RECIPE.read_text())
        hub = self.elements['vmbhub']['settings']
        self.assertEqual(hub['link']['url'], '{vg_dashboard_member_area_url}')
        self.assertEqual(len(hub['_conditions']), 1)
        self.assertEqual([(c['dynamic_data'], c['compare'], c['value']) for c in hub['_conditions'][0]],
                         [('{vg_dashboard_member_area_visible}', '==', '1'),
                          ('{vg_dashboard_member_area_url}', '!=', '')])


if __name__ == '__main__':
    unittest.main()
