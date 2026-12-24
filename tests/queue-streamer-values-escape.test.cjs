'use strict';

// node --test tests/queue-streamer-values-escape.test.cjs
// Renders the real queue card template, table headers and page functions of view/index.php
// with stored values that contain markup characters. They must come out as text.
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8').replace(/\r\n/g, '\n');
const pageSource = read('view/index.php');
const template = read('view/encodeProgressTemplate.html');
const tableSource = read('view/js/encoderDataTable.js');

const MARKUP = '"><b class="injected" title=\'x\'>&';
const SITE = 'https://site.invalid/' + MARKUP + '/';

// --- Minimal HTML parser and jQuery subset: only what the tested code uses. ---
const VOID = new Set(['input', 'img', 'br']);
const encodeText = value => value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const encodeAttr = value => value.replace(/&/g, '&amp;').replace(/"/g, '&quot;');
const decode = value => value.replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&amp;/g, '&');

const element = (tag, attrs = {}) => ({ tag, attrs, children: [], parent: null });
function add(parent, node) {
    if (node.parent) node.parent.children.splice(node.parent.children.indexOf(node), 1);
    node.parent = parent;
    parent.children.push(node);
}
function parse(html) {
    const root = element('#root');
    let current = root;
    const token = /<\/([a-z][\w-]*)\s*>|<([a-z][\w-]*)((?:\s+[^\s=>\/"']+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?)*)[^>]*?(\/?)>|[^<]+|</gi;
    for (const match of String(html).matchAll(token)) {
        if (match[1]) {
            let open = current;
            while (open && open.tag !== match[1].toLowerCase()) open = open.parent;
            if (open) current = open.parent;
        } else if (match[2]) {
            const node = element(match[2].toLowerCase());
            for (const attr of match[3].matchAll(/([^\s=]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?/g)) {
                node.attrs[attr[1]] = decode(attr[2] ?? attr[3] ?? attr[4] ?? '');
            }
            add(current, node);
            if (!VOID.has(node.tag) && !match[4]) current = node;
        } else {
            add(current, { text: decode(match[0]) });
        }
    }
    return root.children.slice();
}
const inner = node => node.children.map(outer).join('');
function outer(node) {
    if ('text' in node) return encodeText(node.text);
    const attrs = Object.entries(node.attrs).map(([name, value]) => ` ${name}="${encodeAttr(value)}"`).join('');
    return `<${node.tag}${attrs}>` + (VOID.has(node.tag) ? '' : inner(node) + `</${node.tag}>`);
}
const textOf = node => 'text' in node ? node.text : node.children.map(textOf).join('');
const descendants = node => (node.children || []).flatMap(child => 'text' in child ? [] : [child, ...descendants(child)]);
const classes = node => (node.attrs.class || '').split(/\s+/).filter(Boolean);
const matches = (node, simple) => simple[0] === '.' ? classes(node).includes(simple.slice(1))
    : simple[0] === '#' ? node.attrs.id === simple.slice(1) : node.tag === simple;
const select = (roots, selector) => selector.trim().split(/\s+/).reduce(
    (nodes, simple) => [...new Set(nodes.flatMap(descendants))].filter(node => matches(node, simple)), roots);

function createDollar(document) {
    class Collection {
        constructor(nodes) { this.nodes = nodes; this.length = nodes.length; }
        find(selector) { return new Collection(select(this.nodes, selector)); }
        each(callback) { this.nodes.forEach((node, index) => callback.call(node, index, node)); return this; }
        empty() { return this.each((_, node) => { node.children = []; }); }
        text(value) {
            if (!arguments.length) return this.nodes.map(textOf).join('');
            return this.each((_, node) => { node.children = []; add(node, { text: String(value) }); });
        }
        html(value) {
            if (!arguments.length) return inner(this.nodes[0]);
            return this.each((_, node) => { node.children = []; parse(value).forEach(child => add(node, child)); });
        }
        attr(name, value) {
            if (arguments.length === 1) return this.nodes[0]?.attrs[name];
            return this.each((_, node) => {
                if (value === null) delete node.attrs[name]; else node.attrs[name] = String(value);
            });
        }
        prop(name) { assert.equal(name, 'outerHTML'); return outer(this.nodes[0]); }
        addClass(names) { return this.each((_, node) => { node.attrs.class = [...classes(node), names].join(' '); }); }
        removeClass(names) {
            return this.each((_, node) => {
                node.attrs.class = names ? classes(node).filter(name => !names.split(' ').includes(name)).join(' ') : '';
            });
        }
        append(value) {
            const nodes = value instanceof Collection ? value.nodes : parse(value);
            nodes.forEach(node => add(this.nodes[0], node));
            return this;
        }
        appendTo(target) { $(target).append(this); return this; }
        insertAfter(target) {
            const sibling = $(target).nodes[0];
            this.nodes.forEach(node => add(sibling.parent, node));
            return this;
        }
        show() { return this; }
        hide() { return this; }
        remove() { return this.each((_, node) => { node.parent.children.splice(node.parent.children.indexOf(node), 1); }); }
    }
    function $(value) {
        if (value instanceof Collection) return value;
        if (typeof value !== 'string') return new Collection([value]);
        return new Collection(value.trim()[0] === '<' ? parse(value) : select([document], value));
    }
    $.extend = Object.assign;
    return $;
}

// --- Real code taken from view/index.php; PHP tags only print translations, so they are dropped. ---
const withoutPHP = code => code.replace(/<\?php[\s\S]*?\?>/g, '');
function pageBlock(start, end) {
    const from = pageSource.indexOf(start);
    assert.notEqual(from, -1, `view/index.php has ${start}`);
    const to = pageSource.indexOf(end, from);
    assert.notEqual(to, -1, `view/index.php has ${end}`);
    return pageSource.slice(from, to + end.length);
}
const phpAsString = code => code.replace(/<\?php echo json_encode[\s\S]*?\?>/g, '"label"');

function loadPage(html = '<div id="encoding"></div><ul id="files"></ul>') {
    const document = element('#document');
    parse(html).forEach(node => add(document, node));
    const $ = createDollar(document);
    const page = {
        $, console, createQueueTemplate: template, checkProgressRemoveTimeout: [], clearTimeout,
        localEncoderImportLink: () => '', localEncoderURL: '',
        getLocation: href => ({ hostname: URL.canParse(href) ? new URL(href).hostname : '' }),
        // Same substitution as arrayToTemplate() in the Streamer's view/js/script.js.
        arrayToTemplate(items, html) {
            for (const key in items) html = html.replace(new RegExp('{' + key + '}', 'g'), items[key]);
            return html.replace(new RegExp('{[^\\}]}', 'g'), '');
        }
    };
    vm.createContext(page);
    vm.runInContext(withoutPHP(pageBlock('function checkFiles()', 'function setDownloadProgress(')
        .replace(/function setDownloadProgress\($/, '')), page);
    vm.runInContext(withoutPHP(pageBlock('function updateQueueItemVisual(', 'function setEncodingProgress(')
        .replace(/function setEncodingProgress\($/, '')), page);
    vm.runInContext(withoutPHP(pageBlock('function createQueueItem(', 'function removeQueueItem(')
        .replace(/function removeQueueItem\($/, '')), page);
    return { $, page, document };
}

const job = extra => ({
    id: 7, streamer_site: 'https://site.invalid/', streamer_priority: 1,
    title: 'Example', name: 'MP4', status: 'queue', status_obs: '', ...extra
});

test('the queue card shows a normal site as a link with the same text', () => {
    const { $, page } = loadPage();
    page.createQueueItem(job());
    const link = $('#encodeProgress7').find('.queue-item-site');
    assert.equal(link.length, 1);
    assert.equal(link.attr('href'), 'https://site.invalid/');
    assert.equal(link.text(), 'https://site.invalid/');
    assert.equal($('.progress-type').text(), 'Example');
    assert.equal($('.progress-completed').text(), 'MP4');
});

test('the queue card shows markup characters in job values as text', () => {
    const { $, page } = loadPage();
    page.createQueueItem(job({ id: 6 }));
    page.createQueueItem(job({ streamer_site: SITE, title: MARKUP, name: MARKUP, status_obs: MARKUP }), { id: 6 });
    const card = $('#encodeProgress7');
    assert.equal($('.injected').length, 0);
    assert.equal(card.find('.queue-item-site').attr('href'), SITE);
    assert.equal(card.find('.queue-item-site').text(), SITE);
    assert.equal(card.find('.progress-type').text(), MARKUP);
    assert.equal(card.find('.progress-completed').text(), MARKUP);
    assert.equal(card.find('.queue-item-stage-text').text(), MARKUP);
});

test('template placeholders and replacement patterns in a site stay literal', () => {
    const { $, page } = loadPage();
    const site = "https://site.invalid/{name}/$'/";
    page.createQueueItem(job({ streamer_site: site, name: MARKUP }));
    assert.equal($('.injected').length, 0);
    assert.equal($('.queue-item-site').length, 1);
    assert.equal($('.queue-item-site').attr('href'), site);
    assert.equal($('.queue-item-site').text(), site);
});

test('replacement patterns in titles and format names keep one complete queue card', () => {
    for (const value of ["Concert $'24", 'Budget $`2026`']) {
        for (const field of ['title', 'name']) {
            const { $, page } = loadPage();
            const row = job({ [field]: value });
            page.createQueueItem(row);
            assert.equal($('.queue-item').length, 1);
            assert.equal($('.queue-item-site').length, 1);
            assert.equal($('.progress-type').text(), row.title);
            assert.equal($('.progress-completed').length, 1);
            assert.equal($('.progress-completed').text(), row.name);
            assert.equal($('#downloadProgress7').length, 1);
        }
    }
});

test('the queue card links only http and https sites', () => {
    for (const site of ['other://site.invalid/', '', null]) {
        const { $, page } = loadPage();
        page.createQueueItem(job({ streamer_site: site }));
        assert.equal($('.queue-item-site').attr('href'), undefined);
        assert.equal($('.queue-item-site').text(), site || '');
    }
});

test('the Queue Log title keeps its links and refuses other schemes', () => {
    const { $, page } = loadPage();
    const formatter = phpAsString(pageBlock('"title": function(column, row) {', "prop('outerHTML');\n                            }"));
    const title = vm.runInContext(`({${formatter}})`, page).title;
    const render = row => {
        const html = title({}, { id: 7, priority: 1, title: MARKUP, return_vars: '{"videos_id":5}', ...row });
        return $('<div/>').html(html);
    };
    assert.equal(render({ streamer: 'https://site.invalid/' }).find('.log-title').attr('href'), 'https://site.invalid/video/5');
    assert.equal(render({ streamer: 'https://site.invalid/', title: 'original_v_1.mp4' }).find('.log-title').attr('href'),
        'https://site.invalid/videos/original_v_1.mp4');
    // A forced Streamer URL can reach the queue without a trailing slash.
    for (const site of ['https://site.invalid', 'http://site.invalid:8080/sub']) {
        assert.equal(render({ streamer: site }).find('.log-title').attr('href'), site + '/video/5');
        assert.equal(render({ streamer: site, title: 'original_v_1.mp4' }).find('.log-title').attr('href'),
            site + '/videos/original_v_1.mp4');
    }
    const cell = render({ streamer: SITE });
    assert.equal(cell.find('.injected').length, 0);
    assert.equal(cell.find('.log-title').text(), MARKUP);
    for (const name of [MARKUP, 'original_v_1.mp4']) {
        assert.equal(render({ streamer: 'other://site.invalid/', title: name }).find('.log-title').attr('href'), undefined);
    }
});

test('the admin Streamers table shows the site and user as text', () => {
    const header = withoutPHP(pageBlock('<table id="gridStreamer"', '</table>'));
    const { $, page } = loadPage(header);
    let columns;
    page.avideoDataTable = (selector, options) => { columns = options.columns; };
    vm.runInContext(tableSource, page);
    const call = pageBlock('encoderDataTable("#gridStreamer", {', '}).on("draw.dt"').replace(/\.on\("draw\.dt"$/, ';');
    vm.runInContext(withoutPHP(call), page);
    // DataTables writes the display value of a cell as HTML.
    const cell = (name, row) => {
        const column = columns.find(item => item.name === name);
        return $('<div/>').html(column.render ? column.render(row[name], 'display', row) : row[name]);
    };
    const row = { id: 3, siteURL: SITE, user: MARKUP, priority: 1, isAdmin: 0 };
    for (const name of ['siteURL', 'user']) {
        assert.equal(cell(name, row).find('.injected').length, 0, name);
        assert.equal(cell(name, row).text(), row[name]);
    }
    const normal = { ...row, siteURL: 'https://site.invalid/?a=1&b=2', user: 'alice' };
    assert.equal(cell('siteURL', normal).text(), normal.siteURL);
    assert.equal(cell('user', normal).text(), normal.user);
});

test('the Bulk Encode list shows file names as text', () => {
    const { $, page } = loadPage('<input id="path"/><ul id="files"></ul>');
    $.ajax = options => options.success([{ id: 0, path: '/media/a.mp4', name: MARKUP + '.mp4' }, { id: 1, path: '/media/b.mp4', name: 'b & c.mp4' }]);
    page.$ = Object.assign(value => {
        const found = $(value);
        if (value === '#path') found.val = () => '/media';
        return found;
    }, $);
    page.checkFiles();
    assert.equal($('.injected').length, 0);
    assert.ok($('#li0').text().endsWith(MARKUP + '.mp4'));
    assert.ok($('#li1').text().endsWith('b & c.mp4'));
});

test('the status request reads the site from the page without changing the editor URL', () => {
    const { page } = loadPage();
    page.webSiteRootURL = 'http://site.invalid/art&design/studio"s/';
    const init = pageBlock('var streamerURL = ', ';');
    const upgrade = pageBlock('streamerURL = streamerURL.replace(', ';');
    vm.runInContext(init + upgrade, page);
    assert.equal(page.streamerURL, 'https://site.invalid/art&design/studio"s/');
    assert.equal(page.webSiteRootURL, 'http://site.invalid/art&design/studio"s/');
});

test('the Edit action preserves the session site and encodes the returned video id', () => {
    const { page } = loadPage();
    const opened = [];
    let click;
    let row;
    const button = { off: () => button, on: (event, handler) => { click = handler; } };
    page.grid = { find: () => button };
    page.avideoModalIframe = url => opened.push(url);
    page.$ = () => ({ DataTable: () => ({ row: () => ({ data: () => row }) }), closest: () => null });
    const code = pageBlock('grid.find(".command-editFile")', '\n                        });');
    vm.runInContext(code, page);
    for (const site of ['https://site.invalid/', "https://second.invalid/art&design/studio's/"]) {
        page.webSiteRootURL = site;
        for (const id of [5, MARKUP]) {
            row = { return_vars: JSON.stringify({ videos_id: id }) };
            click();
            const url = opened.pop();
            assert.equal(url, site + 'view/managerVideosLight.php?avideoIframe=1&videos_id=' + encodeURIComponent(id));
            assert.doesNotMatch(url, /["<>]/);
            assert.equal(new URL(url).searchParams.get('videos_id'), String(id));
        }
    }
});

test('reloading User Groups keeps the label, tooltip and checkbox together', () => {
    const { $, page, document } = loadPage('<div id="userGroupsList"><div class="row"></div></div>');
    page.document = document;
    page.webSiteRootURL = 'https://studio.invalid/';
    page.modal = { showPleaseWait() {}, hidePleaseWait() {} };
    const name = 'Audio <Mix> & "Video"';
    page.$ = value => value === document ? { ready() {} } : $(value);
    page.$.ajax = options => options.success({ rows: [{ id: 6, group_name: name }] });
    const source = read('view/streamerResources/userGroups.php');
    const script = [...source.matchAll(/<script>([\s\S]*?)<\/script>/g)].find(match => match[1].includes('function loadUserGroups('));
    vm.runInContext(withoutPHP(script[1]), page);
    page.loadUserGroups();
    assert.equal($('#userGroupsList label').text().trim(), name);
    assert.equal($('#userGroupsList label').attr('title'), name);
    assert.equal($('.usergroups_id').attr('value'), '6');
    assert.equal($('#userGroupsList i').length, 1);
});

test('the User Groups actions keep a site address with quotes', () => {
    const { page } = loadPage();
    const site = "https://site.invalid/art&design/studio's/";
    const opened = [];
    const requested = [];
    Object.assign(page, { webSiteRootURL: site, document: {}, setTimeout: () => 1, avideoModalIframe: url => opened.push(url) });
    page.modal = { showPleaseWait() {}, hidePleaseWait() {} };
    page.$ = () => ({ ready() {} });
    page.$.ajax = options => requested.push(options.url);
    // Same output as PHP: the address is printed where the page prints it.
    const source = read('view/streamerResources/userGroups.php').replace(/<\?php echo \$streamerURL; \?>/g, () => site);
    const scripts = [...source.matchAll(/<script>([\s\S]*?)<\/script>/g)];
    assert.equal(scripts.length, 2);
    for (const script of scripts) vm.runInContext(withoutPHP(script[1]), page);
    page.addNewUserGroup();
    page.loadUserGroups();
    assert.deepEqual(opened, [site + 'usersGroups']);
    assert.deepEqual(requested, [site + 'objects/usersGroups.json.php']);
});
