<?php
namespace Voelgoed\PlatformCore\Taxonomy {
 class ContentTopicRoles {
  function get_primary_topic(int $id): object|null { return $GLOBALS['primary']; }
  function get_direct_topics(int $id): array|\WP_Error { return $GLOBALS['topics_by_post'][$id] ?? $GLOBALS['topics']; }
 }
}
namespace {
 class WP_Error {}
 class WP_Term { function __construct(public int $term_id, public string $slug, public int $parent = 0, public string $taxonomy = 'content_topic') {} }
 class WP_Post { function __construct(public int $ID, public string $post_password = '') {} }
 function add_filter(...$args) { $GLOBALS['hooks'][$args[0]] = $args[1]; }
 function is_wp_error($v) { return $v instanceof WP_Error; }
 function is_tax($t) { return $GLOBALS['archive']; }
 function is_singular($t) { return !$GLOBALS['archive']; }
 function get_queried_object() { return $GLOBALS['queried']; }
 function get_queried_object_id() { return $GLOBALS['queried_id'] ?? 1; }
 function get_the_ID() { return 999; }
 function get_term($id, $taxonomy) { return $GLOBALS['terms'][$id] ?? new WP_Error; }
 function wp_get_post_terms($id, $tax, $args) { return $GLOBALS['legacy']; }
 function get_field($field, $id) { return $GLOBALS['fields'][$field] ?? 0; }
 function absint($v) { return abs((int)$v); }
 function get_post_status($id) { return $GLOBALS['status']; }
 function get_post_type($id) { return in_array($id, [1, 2, 3, 999], true) ? 'post' : ($GLOBALS['types_by_post'][$id] ?? ($id ? $GLOBALS['type'] : false)); }
 function get_post($id) { return $GLOBALS['targets_by_post'][$id] ?? $GLOBALS['target']; }
 require dirname(__DIR__) . '/2-vg-article-dynamic-tags.php';
 $self = new WP_Term(1, 'self'); $child = new WP_Term(2, 'child', 1); $faith = new WP_Term(3, 'geloof');
 foreach (['terms'=>[1=>$self,2=>$child,3=>$faith], 'primary'=>null, 'topics'=>[], 'archive'=>false, 'queried'=>$child, 'legacy'=>[$faith], 'fields'=>['featured_self'=>10,'featured_geloof'=>20], 'status'=>'publish', 'type'=>'product', 'target'=>new WP_Post(10)] as $key => $value) { $GLOBALS[$key] = $value; }
 $check = function($name,$expected) { $actual=vg_article_get_featured_content_post_id(1); if ($actual !== $expected) { fwrite(STDERR,"FAIL $name: expected $expected got $actual\n"); exit(1); } echo "PASS $name\n"; };
 $GLOBALS['primary']=$child; $GLOBALS['topics']=[$child,$faith]; $check('primary child wins',10);
 $GLOBALS['primary']=null; $GLOBALS['topics']=[$self,$child]; $check('single root',10);
 $GLOBALS['topics']=[$child,$faith]; $check('ambiguous roots',0);
 $GLOBALS['primary']=new WP_Error; $check('invalid primary',0);
 $GLOBALS['primary']=null; $GLOBALS['topics']=new WP_Error; $check('taxonomy failure',0);
 $GLOBALS['topics']=[]; $check('known empty legacy',20);
 $GLOBALS['topics']=[$child]; $check('canonical beats legacy',10);
 $unmapped = new WP_Term(4, 'unmapped'); $cycle = new WP_Term(5, 'cycle', 6); $cycle2 = new WP_Term(6, 'cycle2', 5); $missing = new WP_Term(7, 'missing', 99);
 $GLOBALS['terms'] += [4=>$unmapped,5=>$cycle,6=>$cycle2,7=>$missing];
 $GLOBALS['primary']=$unmapped; $check('unmapped primary',0);
 $GLOBALS['primary']=null; $GLOBALS['topics']=[$child,$unmapped]; $check('partly unmapped',0);
 $GLOBALS['topics']=[$cycle]; $check('cyclic ancestry',0);
 $GLOBALS['topics']=[$missing]; $check('ancestry error',0);
 $GLOBALS['topics']=[$child]; $GLOBALS['type']='tc_events';
 if (vg_article_get_featured_object_type_label(1) !== 'Event' || vg_article_get_featured_object_cta_label(1) !== 'Registreer nou') throw new \RuntimeException('Featured event labels incorrect');
 $GLOBALS['fields']['featured_self']=0;
 if (vg_article_get_featured_object_type_label(1) !== '' || vg_article_get_featured_object_cta_label(1) !== '') throw new \RuntimeException('Empty featured labels incorrect');
 $GLOBALS['fields']['featured_self']=10; $GLOBALS['type']='product';
 $GLOBALS['archive']=true; $GLOBALS['topics']=[$faith]; $check('archive ignores loop item topics',10);
 if (($GLOBALS['hooks']['body_class'])(['existing']) !== ['existing']) throw new \RuntimeException('Archive body classes changed');
 if (vg_article_resolve_dynamic_tag('vg_featured_content_id', new WP_Post(999)) !== '10') throw new \RuntimeException('Archive loop leaked into dynamic tag');
 $query = ($GLOBALS['hooks']['bricks/query/prepare_query_vars_from_settings'])(['query'=>['vg_featured_content'=>1]], 'x');
 if ($query['query']['post__in'] !== ['10']) throw new \RuntimeException('Archive query selected wrong promotion');
 $GLOBALS['fields']['featured_self'] = 0;
 $hidden = ($GLOBALS['hooks']['bricks/frontend/render_element'])('slot', (object)['settings'=>['_cssGlobalClasses'=>['2ov4lg']]]);
 if ($hidden !== '') throw new \RuntimeException('Empty archive slot remains visible');
 $GLOBALS['fields']['featured_self'] = 10;
 $GLOBALS['target']=new WP_Post(10,'secret'); $check('password target',0);
 $GLOBALS['target']=new WP_Post(10); $GLOBALS['status']='private'; $check('private target',0);
 $GLOBALS['status']='publish'; $GLOBALS['type']='post'; $check('ineligible type',0);
 $GLOBALS['type']='product'; $GLOBALS['target']=null; $check('missing target',0);

 // One FCM option drives both article contexts and the topic archive throughout its lifecycle.
 $GLOBALS['status'] = 'publish'; $GLOBALS['target'] = new WP_Post(10);
 $GLOBALS['primary'] = null;
 $GLOBALS['topics_by_post'] = [1 => [$child], 2 => [$self], 3 => [$faith]];
 $GLOBALS['types_by_post'] = [10 => 'product', 11 => 'tc_events', 20 => 'mto-course'];
 $GLOBALS['targets_by_post'] = [10 => new WP_Post(10), 11 => new WP_Post(11), 20 => new WP_Post(20)];
 $GLOBALS['fields'] = ['featured_self' => 10, 'featured_geloof' => 20];
 $assert_surface = function ($archive, $id, $expected, $type, $cta) use ($self) {
  $GLOBALS['archive'] = $archive;
  $GLOBALS['queried_id'] = $id;
  $GLOBALS['queried'] = $archive ? $self : new WP_Post($id);
  $context = $archive ? 'topic hub' : "article $id";
  $tag = fn($name) => vg_article_resolve_dynamic_tag($name, new WP_Post(999));
  $query = ($GLOBALS['hooks']['bricks/query/prepare_query_vars_from_settings'])(['query' => ['vg_featured_content' => 1]], 'x');
  if ($tag('vg_featured_content_id') !== (string) $expected || $tag('vg_featured_object_type_label') !== $type || $tag('vg_featured_object_cta_label') !== $cta || $query['query']['post__in'] !== [(string) $expected]) {
   throw new \RuntimeException("$context has incorrect featured destination or labels");
  }
  foreach (['2ov4lg', 'z6jxrh'] as $class) {
   $rendered = ($GLOBALS['hooks']['bricks/frontend/render_element'])('slot', (object)['settings' => ['_cssGlobalClasses' => [$class]]]);
   if ($rendered !== ($expected ? 'slot' : '')) throw new \RuntimeException("$context has incorrect slot visibility");
  }
 };
 foreach ([[10, 'Product', 'Koop nou'], [11, 'Event', 'Registreer nou'], [0, '', '']] as [$selection, $type, $cta]) {
  $GLOBALS['fields']['featured_self'] = $selection;
  foreach ([1, 2] as $article) $assert_surface(false, $article, $selection, $type, $cta);
  $assert_surface(true, 1, $selection, $type, $cta);
  $assert_surface(false, 3, 20, 'Course', 'Skryf in');
 }
 echo "PASS shared FCM selection replacement and withdrawal across articles and topic hub\n";
}
