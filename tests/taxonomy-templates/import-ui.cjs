// Exercise the real import controller without a browser, WordPress, or external dependencies.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const script = fs.readFileSync(require('node:path').join(__dirname, '../../assets/js/taxonomy-templates.js'), 'utf8');
let checks = 0;
function fixture(autoStart = false) {
  const nodes = new Map();
  const timers = [];
  const requests = [];
  const panel = {
    attributes: {'data-taxonomy': 'countries', 'data-auto-start': autoStart ? '1' : '0'},
    classes: new Set(),
    find(selector) { if (!nodes.has(selector)) nodes.set(selector, makeNode()); return nodes.get(selector); },
    attr(key) { return this.attributes[key]; },
    addClass(value) { value.split(' ').forEach(item => this.classes.add(item)); return this; },
    removeClass(value) { value.split(' ').forEach(item => this.classes.delete(item)); return this; },
  };
  function makeNode() {
    return {
      props: {}, attrs: {}, value: null, textValue: '', events: {},
      prop(name, value) { this.props[name] = value; return this; },
      attr(name, value) { this.attrs[name] = value; return this; },
      val(value) { this.value = value; return this; },
      text(value) { this.textValue = value; return this; },
      on(event, handler) { this.events[event] = handler; return this; },
    };
  }
  function $(value) {
    if (typeof value === 'function') { value(); return; }
    if (value === '.taxonomies-template-form') return {each() {}};
    if (value === '.taxonomies-template-import') return {each(callback) { callback.call(panel); }};
    if (value === panel) return panel;
    throw new Error('Unexpected selector');
  }
  $.ajax = config => {
    const request = {config, done(callback) { this.success = callback; return this; }, fail(callback) { this.failure = callback; return this; }};
    requests.push(request);
    return request;
  };
  vm.runInNewContext(script, {jQuery: $, window: {setTimeout(callback) { timers.push(callback); }}, taxonomiesTemplateImport: {ajaxUrl: '/admin-ajax.php', nonce: 'fixture-nonce', error: 'Reload, then resume', running: 'Importing terms', paused: 'Import paused', complete: 'Import complete'}});
  return {nodes, panel, timers, requests, click() { panel.find('.taxonomies-template-resume').events.click(); }};
}
function check(value, message) { assert.ok(value, message); checks++; }
let state = fixture();
check(state.requests.length === 0, 'A paused import does not start automatically');
state.click(); state.click();
check(state.requests.length === 1, 'Repeated resume clicks do not overlap requests');
check(state.nodes.get('.taxonomies-template-resume').props.hidden === true && state.nodes.get('.taxonomies-template-import-state').textValue === 'Importing terms', 'Running state hides Resume');
const request = state.requests[0];
check(request.config.data.nonce === 'fixture-nonce' && request.config.data.taxonomy === 'countries' && request.config.timeout === 30000, 'Requests carry their nonce and taxonomy and have a finite timeout');
request.success({success: true, data: {processed: 50, total: 249, created: 50, existing: 0, complete: false, error: '', message: '50 of 249'}});
check(state.nodes.get('progress').value === 50 && state.nodes.get('progress').attrs.max === 249, 'Progress reflects the server checkpoint and total');
check(state.timers.length === 1, 'A successful partial batch schedules the next request');
state.timers.shift()();
state.requests[1].success({success: true, data: {processed: 249, total: 249, complete: true, error: '', message: 'Import complete'}});
check(state.timers.length === 0 && state.nodes.get('.taxonomies-template-resume').props.hidden === true, 'Completion stops requests and hides Resume');
check(state.nodes.get('.taxonomies-template-view-result').props.hidden === false && state.nodes.get('.taxonomies-template-import-again').props.hidden === false && state.nodes.get('.taxonomies-template-import-state').textValue === 'Import complete', 'Completion shows View Terms and a secondary import action');
state = fixture(true);
check(state.requests.length === 1, 'Newly queued imports start automatically');
state.requests[0].success({success: true, data: {processed: 2, total: 249, complete: false, error: '<b>Failed term</b>', message: '2 of 249'}});
check(state.panel.classes.has('has-import-error') && state.nodes.get('.taxonomies-template-import-message').textValue === '<b>Failed term</b>', 'Server errors are displayed as text rather than HTML');
check(state.nodes.get('.taxonomies-template-import-state').textValue === 'Import paused' && state.nodes.get('.taxonomies-template-resume').props.hidden === false, 'Interrupted state clearly offers Resume');
check(state.nodes.get('.taxonomies-template-resume').props.disabled === false && state.timers.length === 0, 'Partial failures pause and permit retry');
state.click();
check(state.requests.length === 2 && !state.panel.classes.has('has-import-error'), 'Resume retries after a failure');
state.requests[1].failure({responseJSON: {success: false, data: {code: 'import_busy', message: 'Busy'}}});
check(state.timers.length === 1, 'An overlapping server request is retried without losing progress');
state.timers.shift()();
state.requests[2].failure({});
check(state.nodes.get('.taxonomies-template-import-message').textValue === 'Reload, then resume' && state.nodes.get('.taxonomies-template-resume').props.disabled === false, 'Network failures leave a usable resume action');
state = fixture(true);
state.requests[0].failure({responseJSON: {success: false, data: {code: 'forbidden', message: 'Permission denied'}}});
check(state.timers.length === 0 && state.nodes.get('.taxonomies-template-import-message').textValue === 'Permission denied', 'Permission errors are shown and do not retry automatically');
function setupFixture(existing = false) {
  const nodes = new Map();
  function node(attrs = {}, value = '') {
    return {attrs, value, props: {}, events: {}, textValue: '',
      attr(name) { return this.attrs[name]; },
      prop(name, next) { if (arguments.length === 1) return this.props[name]; this.props[name] = next; return this; },
      val() { return this.value; },
      text(next) { this.textValue = next; return this; },
      on(name, callback) { this.events[name] = callback; return this; },
    };
  }
  const rows = Array.from({length: 10}, (_, index) => node({'data-position': index + 1}));
  const form = {attr(name) { return name === 'data-existing' ? (existing ? '1' : '0') : 'Countries'; },
    find(selector) {
      if (selector === '.taxonomies-template-sample li') return {each(callback) { rows.forEach(row => callback.call(row)); }};
      if (!nodes.has(selector)) nodes.set(selector, node());
      return nodes.get(selector);
    },
  };
  const limit = node({max: 249}, '249');
  const include = node(); include.props.checked = true;
  nodes.set('.taxonomies-template-term-limit', limit);
  nodes.set('.taxonomies-template-include-checkbox', include);
  function $(item) {
    if (typeof item === 'function') { item(); return; }
    if (item === '.taxonomies-template-form') return {each(callback) { callback.call(form); }};
    if (item === '.taxonomies-template-import') return {each() {}};
    return item;
  }
  const config = {createOnly: 'Create taxonomy', createTerm: 'Create %1$s and import %2$d term', createTerms: 'Create %1$s and import %2$d terms', importTerm: 'Import %d term', importTerms: 'Import %d terms', preview: 'Showing %1$d of %2$d selected terms.'};
  vm.runInNewContext(script, {jQuery: $, taxonomiesTemplateImport: config});
  return {nodes, rows, limit, include, input(value) { limit.value = value; limit.events['input change'](); }, toggle(value) { include.props.checked = value; include.events.change(); }};
}
let setup = setupFixture();
check(setup.nodes.get('.taxonomies-template-submit').textValue === 'Create Countries and import 249 terms', 'Default creation button states the full import count');
setup.input('1');
check(setup.nodes.get('.taxonomies-template-submit').textValue === 'Create Countries and import 1 term' && setup.rows.filter(row => !row.props.hidden).length === 1, 'Minimum selection updates the singular action and preview');
setup.input('53');
check(setup.nodes.get('.taxonomies-template-preview-count').textValue === 'Showing 10 of 53 selected terms.' && setup.rows.every(row => !row.props.hidden), 'Larger selections keep previews bounded to ten');
for (const value of ['0', '-1', '250', '1.5', '1e2', '']) {
  setup.input(value);
  check(setup.nodes.get('.taxonomies-template-submit').props.disabled === true, 'Invalid input blocks the primary action: ' + value);
}
setup.toggle(false);
check(setup.nodes.get('.taxonomies-template-submit').textValue === 'Create taxonomy' && setup.limit.props.disabled === true && setup.nodes.get('.taxonomies-template-submit').props.disabled === false, 'Taxonomy-only mode removes term-count requirements');
setup.toggle(true); setup.input('249');
check(setup.limit.props.disabled === false && setup.nodes.get('.taxonomies-template-submit').props.disabled === false, 'Switching back restores the term selection');
setup = setupFixture(true); setup.input('1');
check(setup.nodes.get('.taxonomies-template-submit').textValue === 'Import 1 term', 'Existing taxonomies have a focused import action');
console.log(`PASS: ${checks} import/setup UI checks.`);
