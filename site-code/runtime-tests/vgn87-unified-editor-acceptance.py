#!/usr/bin/env python3
"""Read-only VGN-87 staging acceptance. Run: python3 site-code/runtime-tests/vgn87-unified-editor-acceptance.py"""
import json
import subprocess
import sys
import urllib.error
import urllib.request
from html.parser import HTMLParser

BASE = 'http://localhost:10039'
PHP = r'''
$taxonomies = ['broadcast_series','broadcast_type','broadcast_channel','broadcast_season','uitsending_type','uitsending_series'];
$out = ['taxonomies'=>[], 'episodes'=>[], 'fields'=>[], 'seasons'=>[], 'numbered'=>[], 'templates'=>[]];
foreach ($taxonomies as $name) {
    $tax = get_taxonomy($name);
    $out['taxonomies'][$name] = $tax ? ['object_type'=>$tax->object_type, 'quick_edit'=>$tax->show_in_quick_edit, 'terms'=>get_terms(['taxonomy'=>$name,'hide_empty'=>false,'fields'=>'slugs'])] : null;
}
foreach ([602,604,605,607,609] as $id) {
    $post = get_post($id);
    $row = ['status'=>$post->post_status, 'type'=>$post->post_type, 'url'=>get_permalink($id), 'terms'=>[]];
    foreach (['broadcast_series','broadcast_type','broadcast_channel','broadcast_season'] as $name) {
        $row['terms'][$name] = taxonomy_exists($name) ? wp_get_object_terms($id,$name,['fields'=>'slugs']) : [];
    }
    $out['episodes'][$id] = $row;
}
foreach (['field_vg_broadcast_series','field_vg_broadcast_season','field_vg_broadcast_episode_number','field_vg_broadcast_season_number','field_vg_season_series','field_vg_season_number'] as $key) {
    $field = function_exists('acf_get_field') ? acf_get_field($key) : false;
    $out['fields'][$key] = $field ? ['name'=>$field['name'], 'type'=>$field['type'], 'taxonomy'=>$field['taxonomy'] ?? null, 'required'=>$field['required']] : null;
}
if (taxonomy_exists('broadcast_season')) {
    foreach (get_terms(['taxonomy'=>'broadcast_season','hide_empty'=>false]) as $term) {
        $out['seasons'][] = ['id'=>$term->term_id, 'series'=>get_field('season_series', $term, false), 'number'=>get_field('season_number', $term)];
    }
}
foreach ([2618,2620,2622] as $id) {
    $out['numbered'][$id] = ['episode'=>get_field('broadcast_episode_number', $id), 'series'=>taxonomy_exists('broadcast_series') ? wp_get_object_terms($id,'broadcast_series',['fields'=>'ids']) : [], 'season'=>taxonomy_exists('broadcast_season') ? wp_get_object_terms($id,'broadcast_season',['fields'=>'ids']) : []];
}
$_POST['post_ID'] = 2620;
$_POST['acf'] = ['field_vg_broadcast_series' => 341, 'field_vg_broadcast_podcast_origin' => 'derived'];
foreach (['season' => [446,448,''], 'podcast_source' => [2618,2620]] as $name => $values) {
    $key = 'field_vg_broadcast_' . $name;
    foreach ($values as $value) {
        acf_reset_validation_errors();
        $out['validation'][$name][] = acf_validate_value($value, acf_get_field($key), "acf[$key]");
    }
}
$out['components'] = wp_json_encode(get_option('bricks_components'), JSON_UNESCAPED_SLASHES);
foreach ([614,1090,1127,2899,612,77,1096,2541,1859] as $id) {
    $post = get_post($id);
    $out['templates'][$id] = $post ? ['status'=>$post->post_status, 'data'=>wp_json_encode(get_post_meta($id), JSON_UNESCAPED_SLASHES)] : null;
}
echo wp_json_encode($out);
'''

class Links(HTMLParser):
    def __init__(self):
        super().__init__()
        self.urls = set()
    def handle_starttag(self, tag, attrs):
        if tag == 'a':
            href = dict(attrs).get('href')
            if href:
                self.urls.add(href.rstrip('/'))

def main():
    failures = []
    def check(condition, message):
        print(('PASS ' if condition else 'FAIL ') + message)
        if not condition:
            failures.append(message)
    try:
        result = subprocess.run(['wp-nova', 'eval', PHP], capture_output=True, text=True, check=True, timeout=45)
        data = json.loads(result.stdout)
    except (OSError, subprocess.SubprocessError, ValueError) as exc:
        print('ERROR: unable to inspect WordPress: ' + str(exc), file=sys.stderr)
        return 2
    check(data['validation']['season'] == [True, False, True], 'matching or absent season accepted, unrelated season rejected')
    check(data['validation']['podcast_source'] == [True, False], 'derived episode accepts original and rejects itself')
    check('uitsending_type' not in data['components'] and 'b08c8f' not in data['components'], 'legacy component bindings retired')
    tax = data['taxonomies']
    for name in ('broadcast_series', 'broadcast_type', 'broadcast_channel', 'broadcast_season'):
        check(tax[name] is not None and 'uitsending' in tax[name]['object_type'], name + ' is registered for uitsending')
        check(tax[name] is not None and not tax[name]['quick_edit'], name + ' cannot bypass ACF in Quick Edit')
    for name in ('uitsending_type', 'uitsending_series'):
        check(tax[name] is None, name + ' is retired')
    for name, terms in {'broadcast_series': {'twintig20','mentor-maandag','webinaar-woensdag','praatpod','luisterlys'}, 'broadcast_type': {'audio','video'}, 'broadcast_channel': {'live','podsendings'}}.items():
        check(tax[name] is not None and terms <= set(tax[name]['terms']), name + ' contains approved terms')
    fields = data['fields']
    for key, name, taxonomy in [('field_vg_broadcast_series','broadcast_series','broadcast_series'), ('field_vg_broadcast_season','broadcast_season','broadcast_season'), ('field_vg_season_series','season_series','broadcast_series')]:
        field = fields[key]
        check(field is not None and field['name'] == name and field['taxonomy'] == taxonomy, name + ' ACF taxonomy field')
    check(fields['field_vg_broadcast_season'] is not None and not fields['field_vg_broadcast_season']['required'], 'episode season is optional')
    check(fields['field_vg_broadcast_season_number'] is None, 'old episode season number field is retired')
    for key, name in [('field_vg_broadcast_episode_number','broadcast_episode_number'), ('field_vg_season_number','season_number')]:
        check(fields[key] is not None and fields[key]['name'] == name and fields[key]['type'] == 'number', name + ' number field exists')
    for season in data['seasons']:
        check(bool(season['series']) and bool(season['number']), 'season %s has a series and number' % season['id'])
    seasons = {int(item['id']): item for item in data['seasons']}
    for id, episode_number, season_number in [(2618, 1, 1), (2620, 1, 2), (2622, 2, 2)]:
        row = data['numbered'][str(id)]
        check(str(row['episode']) == str(episode_number), '%s retains episode number %s' % (id, episode_number))
        season = seasons.get(int(row['season'][0])) if len(row['season']) == 1 else None
        series = season['series'] if season else None
        series_ids = series if isinstance(series, list) else [series]
        check(season is not None and str(season['number']) == str(season_number) and len(row['series']) == 1 and str(row['series'][0]) in [str(value) for value in series_ids], '%s season %s belongs to its series' % (id, season_number))
    episodes = data['episodes']
    for id, channel, kind in [(602,'live','video'),(604,'live','video'),(607,'live','video'),(605,'podsendings','audio'),(609,'podsendings','audio')]:
        row = episodes[str(id)]
        check(row['status'] == 'publish' and row['type'] == 'uitsending', '%s is a published uitsending' % id)
        check(set(row['terms']['broadcast_channel']) == {channel}, '%s channel is %s only' % (id, channel))
        check(kind in row['terms']['broadcast_type'] and len(row['terms']['broadcast_series']) == 1, '%s has media type and series' % id)
    for id, template in data['templates'].items():
        if template and template['status'] == 'publish':
            check(not any(value in template['data'] for value in ('uitsending_series','uitsending_type','legacy-reeks','/formaat/podcast/')), 'active template %s has no legacy references' % id)
    check(not data['templates']['1096'] or data['templates']['1096']['status'] != 'publish', 'obsolete page 1096 is not published')
    def page(path):
        try:
            with urllib.request.urlopen(BASE + path, timeout=15) as response:
                parser = Links()
                parser.feed(response.read().decode('utf-8', errors='replace'))
                return parser.urls
        except (OSError, urllib.error.HTTPError) as exc:
            check(False, path + ' responds successfully: ' + str(exc))
            return set()
    for path, expected, excluded in [('/podsendings/', (605,609), (602,604,607)), ('/voelgoed-live/', (602,604,607), (605,609))]:
        links = page(path)
        for id in expected:
            check(episodes[str(id)]['url'].rstrip('/') in links, '%s links to episode %s' % (path,id))
        for id in excluded:
            check(episodes[str(id)]['url'].rstrip('/') not in links, '%s excludes episode %s' % (path,id))
    for slug, episode in [('praatpod', 605), ('luisterlys', 609)]:
        path = '/podsendings/' + slug + '/'
        check(episodes[str(episode)]['url'].rstrip('/') in page(path), path + ' lists its episode')
        with urllib.request.urlopen(BASE + path + 'feed/', timeout=15) as response:
            check(b'<rss' in response.read(), path + ' native term feed resolves')
    for path in ('/20-twintig/', '/voelgoed-live/reeks/20-twintig/'):
        with urllib.request.urlopen(BASE + path, timeout=15) as response:
            check(response.url == BASE + '/voelgoed-live/reeks/twintig20/', path + ' resolves to Twintig20')
    topic = page('/onderwerp/self/')
    check(all(episodes[str(i)]['url'].rstrip('/') in topic for i in (602,605,609)), 'shared Topic includes both channels')
    series_links = page('/voelgoed-live/reeks/twintig20/')
    for id in (605,609):
        check(episodes[str(id)]['url'].rstrip('/') not in series_links, 'twintig20 archive excludes podcast %s' % id)
    live_in_series = [id for id in (602,604,607) if 'twintig20' in episodes[str(id)]['terms']['broadcast_series']]
    check(bool(live_in_series), 'twintig20 has a representative published live episode')
    for id in live_in_series:
        check(episodes[str(id)]['url'].rstrip('/') in series_links, 'twintig20 archive links to episode %s' % id)
    print('%s failure(s)' % len(failures))
    return 1 if failures else 0

if __name__ == '__main__':
    sys.exit(main())
