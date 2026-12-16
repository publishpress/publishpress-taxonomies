// Run the actual merge renderer and selection handlers without WordPress or npm dependencies.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const script = fs.readFileSync(process.argv[2] || path.join(__dirname, '../../assets/js/admin.js'), 'utf8');
function section(start, end) {
    const first = script.indexOf(start);
    const last = script.indexOf(end, first);
    assert(first >= 0 && last > first, 'Locate the production merge code');
    return script.slice(first, last);
}
const renderer = section('    function showMergeSuggestions(data)', "    $(document).on('click', '#close-suggestions'");
const handlers = section("      $(document).on('click', '#apply-suggestions'", '      // Handle confirmation from merge warning modal');
let checks = 0;
function check(value, message) { assert(value, message); checks++; }

function fixture(type, overrides = {}) {
    const all = [];
    const events = new Map();
    class Element {
        constructor(tag, attributes = {}, text = null) {
            this.tag = tag;
            this.attributes = attributes;
            this.textValue = text;
            this.children = [];
            this.parentNode = null;
            this.values = {};
            this.properties = {};
            this.value = '';
        }
        appendChild(child) {
            if (child.tag === '#fragment') {
                [...child.children].forEach(item => this.appendChild(item));
                child.children = [];
            } else {
                if (child.parentNode) child.parentNode.children = child.parentNode.children.filter(item => item !== child);
                this.children.push(child);
                child.parentNode = this;
            }
            return child;
        }
    }
    function element(tag, attrs = {}) { const node = new Element(tag, attrs); all.push(node); return node; }
    function descendants(node) { return node.children.flatMap(child => [child, ...descendants(child)]); }
    function text(node) { return node.textValue === null ? node.children.map(text).join('') : node.textValue; }
    const root = element('main');
    const progress = element('div', {id: 'merge-progress'});
    root.appendChild(progress);
    const oldTerms = element('input', {id: 'mergeterm_old'});
    const newTerm = element('input', {id: 'mergeterm_new'});
    const identities = element('input', {name: 'renameterm_new_identities'});
    const mergeType = element('input', {name: 'mergeterm_type'});
    mergeType.value = type;
    mergeType.properties.checked = true;
    [oldTerms, newTerm, identities, mergeType].forEach(node => root.appendChild(node));
    const document = {
        createTextNode: value => new Element('#text', {}, String(value)),
        createDocumentFragment: () => new Element('#fragment'),
    };
    function matches(node, selector) {
        const checked = selector.endsWith(':checked');
        selector = selector.replace(/:checked$/, '');
        if (checked && !node.properties.checked) return false;
        if (selector.startsWith('#')) return node.attributes.id === selector.slice(1);
        if (selector.startsWith('.')) return (node.attributes.class || '').split(' ').includes(selector.slice(1));
        const named = /^input\[name="([^"]+)"\]$/.exec(selector);
        return named ? node.tag === 'input' && node.attributes.name === named[1] : node.tag === selector;
    }
    class Query {
        constructor(nodes) { this.nodes = nodes; nodes.forEach((node, index) => { this[index] = node; }); }
        append(...children) {
            children.forEach(child => {
                assert(typeof child !== 'string', 'Never parse dynamic strings with jQuery append');
                this.nodes.forEach(parent => (child instanceof Query ? child.nodes : [child]).forEach(node => parent.appendChild(node)));
            });
            return this;
        }
        text(value) {
            if (!arguments.length) return this.nodes.map(text).join('');
            this.nodes.forEach(node => { node.children = []; node.textValue = String(value); });
            return this;
        }
        empty() { this.nodes.forEach(node => { node.children = []; node.textValue = null; }); return this; }
        attr(key, value) { if (arguments.length === 1) return this[0]?.attributes[key]; this.nodes.forEach(node => { node.attributes[key] = value; }); return this; }
        data(key, value) { if (arguments.length === 1) return this[0]?.values[key]; this.nodes.forEach(node => { node.values[key] = value; }); return this; }
        prop(key, value) { if (arguments.length === 1) return this[0]?.properties[key]; this.nodes.forEach(node => { node.properties[key] = value; }); return this; }
        val(value) { if (!arguments.length) return this[0]?.value; this.nodes.forEach(node => { node.value = value; }); return this; }
        on(event, selector, callback) { events.set(selector, callback); return this; }
        each(callback) { this.nodes.forEach((node, index) => callback.call(node, index, node)); return this; }
        hasClass(name) { return (this[0]?.attributes.class || '').split(' ').includes(name); }
        addClass(name) { this.nodes.forEach(node => { node.attributes.class = (node.attributes.class || '') + ' ' + name; }); return this; }
        removeClass(name) { this.nodes.forEach(node => { node.attributes.class = (node.attributes.class || '').split(' ').filter(value => value !== name).join(' '); }); return this; }
        remove() { this.nodes.forEach(node => { if (node.parentNode) node.parentNode.children = node.parentNode.children.filter(child => child !== node); }); return this; }
        html() { assert.fail('Merge suggestion data must never reach an HTML parser'); }
    }
    function $(value) {
        if (value === document) return new Query([]);
        if (value instanceof Element) return new Query([value]);
        if (value.startsWith('<')) {
            // Only the renderer's fixed element templates are permitted here.
            const match = /^<([a-z0-9]+)((?: [a-z-]+="[^"<>]*")*)>$/.exec(value);
            assert(match, 'Only static element templates are parsed');
            const attrs = {};
            for (const attr of match[2].matchAll(/ ([a-z-]+)="([^"]*)"/g)) {
                assert(['id', 'class', 'type', 'href'].includes(attr[1]), 'No data or event attributes in element templates');
                attrs[attr[1]] = attr[2];
            }
            return new Query([element(match[1], attrs)]);
        }
        return new Query(descendants(root).filter(node => matches(node, value)));
    }
    const labels = {
        suggested_terms_title: 'Suggested Terms', no_merge_suggestions: 'No suggestions',
        select_all_label: 'Select all', deselect_all_label: 'Deselect all',
        see_more_suggestions: 'See more', apply_selected: 'Apply Selected', close_suggestions: 'Close',
        duplicates_text: 'duplicates', terms_to_merge_text: 'Terms to merge:', new_term_text: 'New term:', reasons_text: 'Reasons:',
        ...overrides,
    };
    const context = { $, document, st_admin_localize: labels, alert: message => assert.fail(message) };
    vm.runInNewContext(renderer + '\n' + handlers, context);
    return {
        render: suggestions => context.showMergeSuggestions({type, suggestions}),
        click: (selector, node) => events.get(selector).call(node, {preventDefault() {}}),
        $, all, root, progress, oldTerms, newTerm, identities, text,
        inputs: () => descendants(progress).filter(node => matches(node, '.merge-suggestion')),
    };
}

const payloads = [
    'WFPROOF " autofocus onfocus="alert(document.domain)" data-wfproof="marker" x=',
    '" onmouseover="alert(1)//',
    '<img src=x onerror="alert(1)">',
    '</strong><svg onload="alert(1)">',
    '&quot; onfocus=&quot;alert(1)',
    'Cats & Dogs "quoted" \'apostrophes\' 日本語',
    '[1,2]', '{"name":"term"}', '123', '00123',
];
for (const payload of payloads) {
    let state = fixture('different_name');
    state.render([{term1: payload, term2: payload, suggested_name: payload, reasons: payload}]);
    const checkbox = state.inputs()[0];
    for (const key of ['term1', 'term2', 'suggested']) check(checkbox.values[key] === payload, key + ' retains the exact original value');
    check(state.text(state.progress).includes(payload), 'Names and reasons remain literal text');
    check(!state.all.some(node => ['script', 'img', 'svg'].includes(node.tag)), 'Payloads cannot create elements');
    check(!state.all.some(node => Object.keys(node.attributes).some(key => /^on|^autofocus$/.test(key))), 'Payloads cannot create executable attributes');
    checkbox.properties.checked = true;
    state.click('#apply-suggestions');
    check(state.oldTerms.value === payload + ', ' + payload && state.newTerm.value === payload, 'Different-name Apply Selected preserves merge identities');
    check(state.identities.value === '[]', 'Changing the destination clears stale autocomplete identities');
    check(state.$('#taxopress-merge-suggestions').nodes.length === 0, 'Apply Selected closes suggestions');

    state = fixture('same_name');
    state.render([{name: payload, terms: payload, count: payload}]);
    state.oldTerms.value = 'Existing term';
    state.inputs()[0].properties.checked = true;
    state.click('#apply-suggestions');
    check(state.oldTerms.value === 'Existing term, ' + payload, 'Same-name Apply Selected keeps the exact original value');
    check(!state.all.some(node => ['script', 'img', 'svg'].includes(node.tag)), 'Same-name display and count cannot create elements');
}
const labels = Object.fromEntries(['suggested_terms_title', 'select_all_label', 'deselect_all_label', 'see_more_suggestions', 'apply_selected', 'close_suggestions', 'terms_to_merge_text', 'new_term_text', 'reasons_text'].map(key => [key, payloads[2]]));
let state = fixture('different_name', labels);
state.render(Array.from({length: 12}, (_, index) => ({term1: 'Term ' + index, term2: 'Other ' + index, suggested_name: 'Merged ' + index, reasons: 'Shared words'})));
check(state.inputs().length === 12, 'All suggestions render, including those after the initial limit');
check(state.$('#taxopress-hidden-suggestions').nodes[0].children.length === 2, 'Suggestions after the first ten retain the show-more wrapper');
const selectAll = state.$('.ai-select-all')[0];
state.click('.taxopress-select-all-suggestions .ai-select-all', selectAll);
check(state.inputs().every(node => node.properties.checked), 'Select all includes hidden suggestions');
check(state.text(selectAll) === payloads[2], 'Deselect label is text, not parsed HTML');
state.click('.taxopress-select-all-suggestions .ai-select-all', selectAll);
check(state.inputs().every(node => !node.properties.checked), 'Deselect all clears every suggestion');
check(!state.all.some(node => node.tag === 'img'), 'All localized labels use text/attribute setters');
state.render([]);
check(state.inputs().length === 0 && state.$('.taxopress-no-suggestions').nodes.length === 1, 'Empty results replace the old list');
check(state.$('#apply-suggestions').nodes.length === 1 && state.$('#close-suggestions').nodes.length === 1, 'Empty results retain the action controls');
console.log(checks + ' merge suggestion security and behavior checks passed.');
