import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = path => JSON.parse(readFileSync(new URL(path, import.meta.url), 'utf8'));
const template = read('./template.json');
const group = read('../../acf-json/group_vg_event_landing.json');
const query = id => {
  const { settings } = template.elements.find(element => element.id === id);
  assert.equal(settings.hasLoop, true);
  return settings.query;
};

const tickets = query('5db98d');
assert.deepEqual(tickets.post_type, ['product']);
assert.deepEqual(tickets.post_status, ['publish']);
assert.equal(tickets.meta_query_relation ?? 'AND', 'AND');
assert.deepEqual(tickets.meta_query.map(({ key, compare, value }) => [key, compare, value]), [
  ['_event_name', '=', '{post_id}'],
  ['_tc_is_ticket', '=', 'yes'],
]);

const testimonials = group.fields.find(field => field.name === 'event_landing_testimonials');
assert.equal(testimonials.type, 'relationship');
assert.deepEqual(testimonials.post_type, ['testimonial']);
assert.equal(query('e1d476').objectType, 'acf_' + testimonials.name);
