import copy
import json
import unittest
from pathlib import Path


RECIPE = Path(__file__).with_name('hub-return.json')


class HubReturnRecipeTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.recipe = json.loads(RECIPE.read_text(encoding='utf-8'))

    def test_targets_and_native_links(self):
        pages = self.recipe['pages']
        self.assertEqual([(p['page'], p['container'], p['after'], p['vgmp_programme']) for p in pages],
                         [(990, 'vgmh02', 'vgmh05', 'all'),
                          (991, 'vgvk02', 'vgvk05', 'auto'),
                          (992, 'vgnw02', 'vgnw05', 'auto')])
        self.assertEqual(len({p['element']['id'] for p in pages}), 3)
        for page in pages:
            self.assertEqual(page['vg_query_type'], 'vgmp_current_user_perks')
            element = page['element']
            self.assertEqual((element['name'], element['parent'], element['children']),
                             ('text-link', page['container'], []))
            settings = element['settings']
            self.assertEqual(set(settings), {'text', 'link', '_conditions'})
            self.assertEqual(settings['text'], 'Terug na my lidmaatskap')
            self.assertEqual(settings['link'], {'type': 'internal', 'postId': '1156'})
            groups = settings['_conditions']
            self.assertEqual(len(groups), 1)
            self.assertEqual(len(groups[0]), 1)
            condition = groups[0][0]
            self.assertEqual({k: condition[k] for k in ('key', 'compare', 'value')},
                             {'key': 'user_logged_in', 'compare': '==', 'value': '1'})

    def test_incremental_insertion_preserves_editor_content_and_loop(self):
        for page in self.recipe['pages']:
            children = ['editor-before', page['after'], 'editor-after']
            loop = {'id': page['after'], 'settings': {'query': {'vg_query_type': page['vg_query_type'],
                                                       'vgmp_programme': page['vgmp_programme']}}}
            before = copy.deepcopy(loop)
            children.insert(children.index(page['after']) + 1, page['element']['id'])
            self.assertEqual(children, ['editor-before', page['after'], page['element']['id'], 'editor-after'])
            self.assertEqual(loop, before)

    def test_application_requires_conflict_checks_and_preservation(self):
        application = self.recipe['application']
        self.assertIn('existing return to page 1156', application['preflight'])
        self.assertIn('Stop on any mismatch', application['preflight'])
        self.assertIn('current container', application['method'])
        self.assertIn('privacy controls', application['method'])
        self.assertIn('separate runtime authorization', application['scope'])


if __name__ == '__main__':
    unittest.main()
