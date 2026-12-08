'use strict';
const { readFileSync } = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = readFileSync('plugin/cargo-utm/assets/ui/app.js', 'utf8');
const start = source.indexOf('  function channelFields(');
const end = source.indexOf('\n  }', start) + 4;
const title = { textContent: '' };
const elements = {
  'field-preset': { value: 'partner_site' },
  'field-utm_source': { value: 'yandex', closest: () => ({ querySelector: () => title }) },
  'field-utm_medium': { value: 'cpc' }, 'field-roistat_value': { value: '123' },
};
const ctx = { $: id => elements[id], state: { data: { presets: {
  partner_site: { source: '', medium: 'referral' }, yandex: { source: 'yandex', medium: 'cpc' },
} } } };
vm.createContext(ctx); vm.runInContext(source.slice(start, end), ctx);
ctx.channelFields(true);
assert.equal(elements['field-utm_source'].value, '');
assert.equal(elements['field-utm_medium'].value, 'referral');
assert.match(title.textContent, /Название сайта партнёра/);
elements['field-utm_source'].value = 'partner.ru'; ctx.channelFields();
assert.equal(elements['field-utm_source'].value, 'partner.ru', 'Restoring a draft must preserve the partner');
elements['field-preset'].value = 'yandex'; ctx.channelFields(true);
assert.equal(elements['field-utm_source'].value, 'yandex');
assert.equal(elements['field-utm_medium'].value, 'cpc');
assert.equal(elements['field-utm_source'].placeholder, '');
elements['field-preset'].value = ''; elements['field-utm_source'].value = 'custom'; ctx.channelFields(true);
assert.equal(elements['field-utm_source'].value, 'custom');
console.log('PASS: partner channel defaults, source label, draft preservation and channel switching');

const dynamicStart = source.indexOf('  function dynamicFields(');
const dynamicEnd = source.indexOf('\n  }', dynamicStart) + 4;
const labels = {};
for (const name of ['use_dynamic_utm', 'utm_source', 'utm_medium', 'utm_content', 'utm_term']) {
  labels[name] = {};
  elements['field-' + name] = { value: 'manual', closest: () => labels[name] };
}
const hint = { lines: [], replaceChildren() { this.lines = []; }, append(line) { this.lines.push(line); } };
elements['dynamic-utm-hint'] = hint;
ctx.node = (_tag, text) => text;
ctx.state.data.presets.yandex.dynamic_utm = { utm_campaign: '{campaign_id}', utm_content: '{ad_id}' };
vm.runInContext(source.slice(dynamicStart, dynamicEnd), ctx);
const toggle = elements['field-use_dynamic_utm'];
elements['field-preset'].value = 'yandex';
ctx.dynamicFields(true);
assert.equal(toggle.checked, true);
assert.equal(labels.utm_content.hidden, true);
assert.match(hint.lines[0], /ID кампании/);
toggle.checked = false;
ctx.dynamicFields();
assert.equal(hint.hidden, true);
assert.equal(labels.utm_content.hidden, false);
assert.equal(elements['field-utm_content'].value, 'manual');
elements['field-preset'].value = 'partner_site';
ctx.dynamicFields(true);
assert.equal(toggle.disabled, true);
assert.equal(labels.use_dynamic_utm.hidden, true);
console.log('PASS: dynamic defaults, platform help and retained manual input');
