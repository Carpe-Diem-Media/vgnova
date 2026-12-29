#!/usr/bin/env python3
"""Read-only VGN-87 staging acceptance. Run: python3 site-code/runtime-tests/vgn87-unified-editor-acceptance.py"""
import json
import subprocess
import sys
import urllib.error
import urllib.request
import urllib.parse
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
// Exercise the same full submission path as ACF without saving a post.
$base = [
    'field_vg_broadcast_state'=>'archived', 'field_vg_broadcast_start_at'=>'',
    'field_vg_broadcast_end_at'=>'', 'field_vg_broadcast_replay_url'=>'',
    'field_vg_broadcast_live_url'=>'', 'field_vg_broadcast_live_provider'=>'',
    'field_vg_broadcast_series'=>341, 'field_vg_broadcast_season'=>446,
    'field_vg_broadcast_channel'=>[440], 'field_vg_broadcast_type'=>[342],
    'field_vg_broadcast_episode_number'=>1, 'field_vg_broadcast_hosts'=>[],
    'field_vg_broadcast_guests'=>[], 'field_vg_broadcast_related_content'=>[],
    'field_vg_broadcast_podcast_origin'=>'',
];
// Luisterlys 609 is the documented continuous podcast example.
$luisterlys = get_term_by('slug', 'luisterlys', 'broadcast_series');
$luisterlys_origin = get_field('broadcast_podcast_origin', 609, false);
$luisterlys_source = $luisterlys_origin === 'derived'
    ? ['field_vg_broadcast_podcast_source'=>get_field('broadcast_podcast_source', 609, false)]
    : [];
$cases = [
    'live'=>[],
    'continuous_luisterlys_podcast'=>['field_vg_broadcast_series'=>$luisterlys ? $luisterlys->term_id : 0, 'field_vg_broadcast_season'=>'', 'field_vg_broadcast_channel'=>[441], 'field_vg_broadcast_type'=>[343], 'field_vg_broadcast_podcast_origin'=>$luisterlys_origin] + $luisterlys_source,
    'independent'=>['field_vg_broadcast_series'=>444, 'field_vg_broadcast_season'=>448, 'field_vg_broadcast_channel'=>[441], 'field_vg_broadcast_type'=>[343], 'field_vg_broadcast_podcast_origin'=>'independent'],
    'same_episode'=>['field_vg_broadcast_channel'=>[440,441], 'field_vg_broadcast_type'=>[342,343], 'field_vg_broadcast_podcast_origin'=>'same_episode'],
    'derived'=>['field_vg_broadcast_series'=>444, 'field_vg_broadcast_season'=>449, 'field_vg_broadcast_channel'=>[441], 'field_vg_broadcast_type'=>[343], 'field_vg_broadcast_podcast_origin'=>'derived', 'field_vg_broadcast_podcast_source'=>2618],
    'shared_without_live'=>['field_vg_broadcast_series'=>444, 'field_vg_broadcast_season'=>448, 'field_vg_broadcast_channel'=>[441], 'field_vg_broadcast_type'=>[343], 'field_vg_broadcast_podcast_origin'=>'same_episode'],
    'missing_origin'=>['field_vg_broadcast_channel'=>[440,441], 'field_vg_broadcast_type'=>[342,343]],
    'missing_home_channel'=>['field_vg_broadcast_channel'=>[441], 'field_vg_broadcast_type'=>[343], 'field_vg_broadcast_podcast_origin'=>'independent'],
    'origin_without_podcast'=>['field_vg_broadcast_podcast_origin'=>'independent'],
    'podcast_without_audio'=>['field_vg_broadcast_channel'=>[440,441], 'field_vg_broadcast_podcast_origin'=>'same_episode'],
    'wrong_season'=>['field_vg_broadcast_season'=>448],
];
foreach ($cases as $name => $changes) {
    $_POST = ['post_ID'=>2620, 'post_type'=>'uitsending', 'acf'=>array_replace($base, $changes)];
    acf_reset_validation_errors();
    $out['submission'][$name] = acf_validate_save_post(false);
}
unset($_POST['acf']);
// Replace one fixture's season only in memory. No post or term is changed.
$wrong_season = static function ($terms, $object_ids, $taxonomies, $args) {
    if (in_array(2618, (array) $object_ids) && in_array('broadcast_season', (array) $taxonomies) && ($args['fields'] ?? '') === 'ids') return [446];
    return $terms;
};
add_filter('get_object_terms', $wrong_season, 10, 4);
foreach (['publish','future'] as $status) {
    $post = get_post(2618);
    $post_data = ['post_type'=>'uitsending', 'post_status'=>$status, 'post_title'=>$post->post_title, 'post_name'=>$post->post_name];
    $post_input = ['ID'=>2618, 'post_type'=>'uitsending', 'post_status'=>$status];
    $filtered = apply_filters('wp_insert_post_data', $post_data, $post_input, $post_input, true);
    $out['saved_guard'][$status] = $filtered['post_status'];
}
$out['saved_guard']['scheduled_publish'] = apply_filters('voelgoed/platform_core/future_post_can_publish', true, 2618, get_post(2618));
remove_filter('get_object_terms', $wrong_season, 10);
$out['valid_draft'] = apply_filters('wp_insert_post_data', $post_data, $post_input, $post_input, true)['post_status'];
// Only exercise the guard hooks. Never call the term mutation APIs.
class BroadcastGuardRefusal extends RuntimeException {}
add_filter('wp_die_handler', static fn() => static function ($message, $title, $args) {
    throw new BroadcastGuardRefusal($message, $args['response']);
}, PHP_INT_MAX);
foreach ([440,441,342,341,448,442] as $term_id) {
    $term = get_term($term_id);
    $out['delete_guard'][$term_id] = false;
    try {
        do_action('pre_delete_term', $term_id, $term->taxonomy);
    } catch (BroadcastGuardRefusal $error) {
        $out['delete_guard'][$term_id] = $error->getCode() === 409;
    }
}
$out['rename_guard'] = false;
try {
    apply_filters('wp_update_term_data', ['name'=>'Renamed', 'slug'=>'renamed'], 441, 'broadcast_channel', []);
} catch (BroadcastGuardRefusal $error) {
    $out['rename_guard'] = $error->getCode() === 409;
}
$out['components'] = wp_json_encode(get_option('bricks_components'), JSON_UNESCAPED_SLASHES);
foreach ([614,1090,1127,2899,612,77,1096,2541,1859] as $id) {
    $post = get_post($id);
    $out['templates'][$id] = $post ? ['status'=>$post->post_status, 'data'=>wp_json_encode(get_post_meta($id), JSON_UNESCAPED_SLASHES)] : null;
}
echo wp_json_encode($out);
'''

class SeriesPage(HTMLParser):
    def __init__(self):
        super().__init__()
        self.in_main = False
        self.events = []
        self.heading = None

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'main':
            self.in_main = True
        if self.in_main and tag == 'a' and 'c-vgx__link' in attrs.get('class', '').split():
            self.events.append(('link', attrs.get('href', '').rstrip('/')))
        if self.in_main and tag in ('h1', 'h2', 'h3', 'h4', 'h5', 'h6'):
            self.heading = ''

    def handle_data(self, data):
        if self.heading is not None:
            self.heading += data

    def handle_endtag(self, tag):
        if self.heading is not None and tag in ('h1', 'h2', 'h3', 'h4', 'h5', 'h6'):
            self.events.append(('heading', self.heading.strip()))
            self.heading = None
        if tag == 'main':
            self.in_main = False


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
    for name in ('live', 'continuous_luisterlys_podcast', 'independent', 'same_episode', 'derived'):
        check(data['submission'][name] is True, name + ' full ACF submission is accepted')
    for name in ('shared_without_live', 'missing_origin', 'missing_home_channel', 'origin_without_podcast', 'podcast_without_audio', 'wrong_season'):
        check(data['submission'][name] is False, name + ' full ACF submission is rejected')
    for status in ('publish', 'future'):
        check(data['saved_guard'][status] != status, 'invalid saved episode cannot enter ' + status)
    check(data['saved_guard']['scheduled_publish'] is False, 'invalid scheduled episode cannot publish on cron')
    check(data['valid_draft'] == 'future', 'corrected draft can be scheduled')
    for term in (440,441,342,341,448):
        check(data['delete_guard'][str(term)], f'fixed or assigned term {term} is protected')
    check(not data['delete_guard']['442'], 'unused series is still manageable')
    check(data['rename_guard'], 'channel rename is blocked')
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
    check(episodes['609']['terms']['broadcast_series'] == ['luisterlys'] and not episodes['609']['terms']['broadcast_season'], '609 is the continuous Luisterlys series example')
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
    for path, destination in [('/voelgoed-live/reeks/twintig20/', '/voelgoed-live'), ('/podsendings/praatpod/', '/podsendings')]:
        try:
            with urllib.request.urlopen(BASE + path, timeout=15) as response:
                parser = SeriesPage()
                parser.feed(response.read().decode('utf-8', errors='replace'))
            links = [i for i, event in enumerate(parser.events) if event == ('link', BASE + destination) or event == ('link', destination)]
            headings = [i for i, event in enumerate(parser.events) if event == ('heading', 'Vorige episodes')]
            check(bool(links) and bool(headings) and links[0] < headings[0], path + ' has its channel back link in main before episode history')
        except (OSError, urllib.error.HTTPError) as exc:
            check(False, path + ' back link could not be checked: ' + str(exc))
    for path in ('/20-twintig/', '/voelgoed-live/reeks/20-twintig/'):
        with urllib.request.urlopen(BASE + path, timeout=15) as response:
            check(response.url == BASE + '/voelgoed-live/reeks/twintig20/', path + ' resolves to Twintig20')
    with urllib.request.urlopen(BASE + '/20-twintig/?utm_source=acceptance&seisoen=446', timeout=15) as response:
        redirect = urllib.parse.urlsplit(response.url)
        query = urllib.parse.parse_qs(redirect.query)
        check(redirect.path == '/voelgoed-live/reeks/twintig20/' and query.get('utm_source') == ['acceptance'] and query.get('seisoen') == ['446'], 'legacy redirect preserves utm_source and seisoen')
    with urllib.request.urlopen(BASE + '/voelgoed-live/reeks/praatpod/?utm_source=check&seisoen=praatpod-s1', timeout=15) as response:
        redirect = urllib.parse.urlsplit(response.url)
        check(redirect.path == '/podsendings/praatpod/' and urllib.parse.parse_qs(redirect.query) == {'utm_source':['check'], 'seisoen':['praatpod-s1']}, 'podcast series redirect preserves campaign and filter')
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
