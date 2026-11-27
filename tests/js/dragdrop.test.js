'use strict';

// Run with: node --test tests/js/
// Loads the drag and drop classes of amd/src/local with stubs for the Moodle core classes they extend.

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const ROOT = path.join(__dirname, '../..');
const plain = (value) => JSON.parse(JSON.stringify(value));

/**
 * Load an ES module of the plugin, replacing its imports with the given stubs.
 *
 * @param {string} file Path below amd/src/local.
 * @param {object} imports Stubs by module name.
 * @return {Function} The default export.
 */
const load = (file, imports) => {
    const source = fs.readFileSync(path.join(ROOT, 'amd/src/local', file), 'utf8')
        .replace(/\r\n/g, '\n')
        .replace(/^import\s+(\w+)\s+from\s+['"]([^'"]+)['"];?/gm, (match, name, module) => {
            assert.ok(imports[module], `missing stub for ${module}`);
            return `const ${name} = __imports['${module}'];`;
        })
        .replace('export default class', '__exports.default = class');
    const sandbox = {__imports: imports, __exports: {}};
    vm.runInNewContext(source, sandbox);
    return sandbox.__exports.default;
};

const fakeElement = () => {
    const classes = new Set();
    return {
        classes,
        dataset: {},
        classList: {add: (name) => classes.add(name), remove: (name) => classes.delete(name)},
    };
};

/** Stub of the core components: stores the descriptor and records the calls that reach the core. */
class CoreComponent {
    constructor(descriptor = {}) {
        Object.assign(this, descriptor);
        this.classes = {DROPUP: 'dropup', DROPDOWN: 'dropdown', DROPZONE: 'dropzone'};
        this.selectors = {CM: 'cm', SECTION_ITEM: 'item'};
        this.coreDrops = [];
        this.create(descriptor);
    }

    create() {}

    configState() {}

    configDragDrop() {}

    getElement(selector, id) {
        return (this.elements || {})[id];
    }

    validateDropData() {
        return 'core';
    }

    drop(dropdata) {
        this.coreDrops.push(dropdata.type);
    }
}

class CoreExporter {
    section(state, info) {
        return {id: info.id};
    }

    cm(state, info) {
        return {id: info.id};
    }
}

class CoreMutations {
    constructor() {
        this.calls = [];
    }

    sectionLock(stateManager, ids, lock) {
        this.calls.push(['lock', ids, lock]);
    }

    _callEditWebservice(action, courseId, ids, target) {
        this.calls.push([action, courseId, ids, target]);
        return Promise.resolve('updates');
    }
}

const Exporter = load('courseeditor/exporter.js', {'core_courseformat/local/courseeditor/exporter': CoreExporter});
const Header = load('content/section/header.js', {
    'core_courseformat/local/content/section/header': CoreComponent,
    'format_ocmooc/local/courseeditor/exporter': Exporter,
});
const Section = load('content/section.js', {
    'core_courseformat/local/content/section': CoreComponent,
    'format_ocmooc/local/content/section/header': Header,
});
const Chapter = load('content/chapter.js', {'format_ocmooc/local/content/section': Section});
const Lection = load('content/lection.js', {'format_ocmooc/local/content/section': Section});
const CmItem = load('content/section/cmitem.js', {'core_courseformat/local/content/section/cmitem': CoreComponent});
const SectionTitle = load('courseindex/sectiontitle.js', {
    'core_courseformat/local/courseindex/sectiontitle': CoreComponent,
    'format_ocmooc/local/courseeditor/exporter': Exporter,
});
const IndexSection = load('courseindex/section.js', {
    'core_courseformat/local/courseindex/section': CoreComponent,
    'format_ocmooc/local/courseindex/sectiontitle': SectionTitle,
});
const Mutations = load('courseeditor/mutations.js', {'core_courseformat/local/courseeditor/mutations': CoreMutations});

/**
 * Create a component with a recording reactive instance.
 *
 * @param {Function} Class Component class.
 * @param {object} props Descriptor values.
 * @return {object}
 */
const build = (Class, props = {}) => {
    const dispatched = [];
    const component = new Class({
        id: 10,
        element: fakeElement(),
        course: {sectionlist: [1]},
        section: {id: 10, number: 3, parent: 0, cmlist: []},
        elements: {},
        reactive: {sectionReturn: 0, dispatch: (...args) => dispatched.push(plain(args)), state: {}},
        ...props,
    });
    component.dispatched = dispatched;
    return component;
};

const chapter = (props) => build(Chapter, props);
const lection = (props) => build(Lection, {section: {id: 10, number: 3, parent: 2, cmlist: [4, 7]}, ...props});

// Chapter.

test('a chapter accepts other chapters and lections, but no activities', () => {
    const target = chapter();

    assert.equal(target.validateDropData({type: 'chapter', id: 20}), true);
    assert.equal(target.validateDropData({type: 'lection', id: 21}), true);
    assert.equal(target.validateDropData({type: 'cm', id: 22}), false);
    assert.equal(target.validateDropData({type: 'other', id: 23}), false);
});

test('a chapter does not accept itself or the general section', () => {
    const target = chapter();

    assert.equal(target.validateDropData({type: 'chapter', id: 10}), false);
    assert.equal(target.validateDropData({type: 'chapter', id: 1}), false);
    assert.equal(chapter({id: 1}).validateDropData({type: 'chapter', id: 20}), false);
});

test('nothing is dropped on section zero or in the single section view', () => {
    assert.equal(chapter({section: {id: 1, number: 0, parent: 0}}).validateDropData({type: 'chapter', id: 20}), false);
    const single = chapter({reactive: {sectionReturn: 2, dispatch() {}}});
    assert.equal(single.validateDropData({type: 'chapter', id: 20}), false);
});

test('dropping on a chapter moves chapters and lections, activities are left to the lections', () => {
    const target = chapter();

    target.drop({type: 'chapter', id: 7});
    target.drop({type: 'lection', id: 8});
    target.drop({type: 'cm', id: 9});

    assert.deepEqual(target.dispatched, [['chapterMove', [7], 10], ['lectionMove2Chapter', [8], 10]]);
    assert.deepEqual(target.coreDrops, ['chapter', 'lection']);
});

test('the drop zone of a chapter depends on the position of the dragged chapter', () => {
    const above = chapter();
    above.showDropZone({type: 'chapter', number: 1});
    assert.deepEqual([...above.element.classes], ['dropdown']);

    const below = chapter();
    below.showDropZone({type: 'chapter', number: 5});
    assert.deepEqual([...below.element.classes], ['dropup']);

    const forLection = chapter();
    forLection.showDropZone({type: 'lection', number: 9});
    assert.deepEqual([...forLection.element.classes], ['dropdown']);
});

// Lection.

test('a lection accepts other lections and activities, but no chapters', () => {
    const target = lection();

    assert.equal(target.validateDropData({type: 'lection', id: 20}), true);
    assert.equal(target.validateDropData({type: 'cm', id: 22}), true);
    assert.equal(target.validateDropData({type: 'chapter', id: 23}), false);
    assert.equal(target.validateDropData({type: 'lection', id: 10}), false);
});

test('dropping on a lection moves lections and activities', () => {
    const target = lection();

    target.drop({type: 'lection', id: 8});
    target.drop({type: 'cm', id: 9});

    assert.deepEqual(target.dispatched, [['lectionMove', [8], 10], ['cmMove', [9], 10, 0]]);
    assert.deepEqual(target.coreDrops, ['lection']);
});

test('the drop zone of a lection depends on the parent and position of the dragged lection', () => {
    const otherChapter = lection();
    otherChapter.showDropZone({type: 'lection', number: 8, parent: 1});
    assert.deepEqual([...otherChapter.element.classes], ['dropdown']);

    const sameChapterAfter = lection();
    sameChapterAfter.showDropZone({type: 'lection', number: 2, parent: 2});
    assert.deepEqual([...sameChapterAfter.element.classes], ['dropdown']);

    const sameChapterBefore = lection();
    sameChapterBefore.showDropZone({type: 'lection', number: 6, parent: 2});
    assert.deepEqual([...sameChapterBefore.element.classes], ['dropup']);
});

test('an activity that is dragged marks the last activity of the lection', () => {
    const last = fakeElement();
    const target = lection({elements: {7: last}});

    target.showDropZone({type: 'cm', id: 50});

    assert.deepEqual([...last.classes], ['dropdown']);
});

// Section header.

const header = (type, cm, props = {}) => build(Header, {
    type,
    cm,
    element: {dataset: {number: 3}, ...fakeElement()},
    section: {id: 10, number: 3, cmlist: [5, 6]},
    ...props,
});

test('a chapter header accepts chapters and lections, a lection header only lections', () => {
    assert.equal(header('chapter', false).validateDropData({type: 'chapter', id: 20}), true);
    assert.equal(header('chapter', false).validateDropData({type: 'lection', id: 20}), true);
    assert.equal(header('lection', true).validateDropData({type: 'lection', id: 20}), true);
    assert.equal(header('lection', true).validateDropData({type: 'chapter', id: 20}), false);
});

test('a header accepts activities only for lections, and not the first activity of the lection itself', () => {
    assert.equal(header('lection', true).validateDropData({type: 'cm', id: 9}), true);
    assert.equal(header('lection', true).validateDropData({type: 'cm', id: 5}), false);
    assert.equal(header('chapter', false).validateDropData({type: 'cm', id: 9}), false);
});

test('the header of section zero accepts nothing', () => {
    const target = header('lection', true, {section: {id: 1, number: 0, cmlist: []}});

    assert.equal(target.validateDropData({type: 'lection', id: 20}), false);
});

test('dropping on a header dispatches the move that fits the types', () => {
    const chapterHeader = header('chapter', false);
    chapterHeader.drop({type: 'chapter', id: 1});
    chapterHeader.drop({type: 'lection', id: 2});
    assert.deepEqual(chapterHeader.dispatched, [['chapterMove', [1], 10], ['lectionMove2Chapter', [2], 10]]);

    const lectionHeader = header('lection', true);
    lectionHeader.drop({type: 'lection', id: 3});
    lectionHeader.drop({type: 'cm', id: 4});
    assert.deepEqual(lectionHeader.dispatched, [['lectionMove', [3], 10], ['cmMove', [4], 10, 5]]);

    const emptyLection = header('lection', true, {section: {id: 10, number: 3, cmlist: []}});
    emptyLection.drop({type: 'cm', id: 4});
    assert.deepEqual(emptyLection.dispatched, [['cmMove', [4], 10, 0]]);

    const ignored = header('lection', true);
    ignored.drop({});
    assert.deepEqual(ignored.dispatched, []);
});

test('the header describes the dragged section for the course editor', () => {
    const state = {section: new Map([[10, {id: 10, name: 'Intro', number: 3, parent: 0}]])};
    const target = header('chapter', false, {reactive: {state, dispatch() {}}});

    assert.deepEqual(plain(target._getDraggableData()), {type: 'chapter', id: 10, name: 'Intro', number: 3, parent: 0});
});

test('the drop zone of a header only reacts to chapters and lections', () => {
    const target = header('chapter', false);

    target.showDropZone({type: 'cm'});
    assert.deepEqual([...target.element.classes], []);

    target.showDropZone({type: 'lection'});
    assert.deepEqual([...target.element.classes], ['dropzone']);

    target.hideDropZone();
    assert.deepEqual([...target.element.classes], []);
});

// Activity item.

test('an activity accepts only other activities', () => {
    const target = build(CmItem, {id: 30, section: {id: 10}});

    assert.equal(target.validateDropData({type: 'cm', id: 1}), true);
    assert.equal(target.validateDropData({type: 'lection', id: 1}), false);
    assert.equal(target.validateDropData(undefined), false);
});

test('dropping on an activity moves the dropped activity behind it', () => {
    const target = build(CmItem, {id: 30, section: {id: 10}});

    target.drop({type: 'cm', id: 1});
    target.drop({});

    assert.deepEqual(target.dispatched, [['cmMove', [1], 10, 30]]);
});

// Course index.

const indexSection = (type, props = {}) => {
    const target = build(IndexSection, props);
    target.setType(type);
    return target;
};

test('the course index sections know whether they take activities', () => {
    const chapterItem = indexSection('chapter');
    const lectionItem = indexSection('lection');

    assert.deepEqual(plain([chapterItem.types, chapterItem.cm]), [['chapter', 'lection'], false]);
    assert.deepEqual(plain([lectionItem.types, lectionItem.cm]), [['lection'], true]);
});

test('the course index accepts the same drops as the course content', () => {
    const chapterItem = indexSection('chapter');
    const lectionItem = indexSection('lection');

    assert.equal(chapterItem.validateDropData({type: 'lection', id: 20}), true);
    assert.equal(chapterItem.validateDropData({type: 'cm', id: 20}), false);
    assert.equal(chapterItem.validateDropData({type: 'chapter', id: 10}), false);
    assert.equal(lectionItem.validateDropData({type: 'cm', id: 20}), true);
    assert.equal(lectionItem.validateDropData({type: 'chapter', id: 20}), false);
    assert.equal(lectionItem.validateDropData({type: 'lection', id: 1}), false);
});

test('dropping in the course index dispatches the move that fits the types', () => {
    const chapterItem = indexSection('chapter');
    chapterItem.drop({type: 'chapter', id: 1});
    chapterItem.drop({type: 'lection', id: 2});
    chapterItem.drop({type: 'cm', id: 3});
    assert.deepEqual(chapterItem.dispatched, [
        ['chapterMove', [1], 10],
        ['lectionMove2Chapter', [2], 10],
        ['cmMove', [3], 10, 0],
    ]);

    const lectionItem = indexSection('lection');
    lectionItem.drop({type: 'lection', id: 4});
    assert.deepEqual(lectionItem.dispatched, [['lectionMove', [4], 10]]);
});

test('an activity dropped on a lection in the course index is handled by the core', () => {
    const lectionItem = indexSection('lection');

    lectionItem.drop({type: 'cm', id: 3});

    assert.deepEqual(lectionItem.dispatched, []);
    assert.deepEqual(lectionItem.coreDrops, ['cm']);
});

test('the title in the course index accepts activities only for lections', () => {
    assert.equal(build(SectionTitle, {type: 'lection', cm: true}).validateDropData({type: 'cm'}), true);
    assert.equal(build(SectionTitle, {type: 'chapter', cm: false}).validateDropData({type: 'cm'}), false);
    assert.equal(build(SectionTitle, {type: 'chapter', cm: false}).validateDropData({type: 'lection'}), 'core');
});

test('the title in the course index describes the dragged section', () => {
    const state = {section: new Map([[10, {id: 10, name: 'Intro', number: 3, parent: 2}]])};
    const title = build(SectionTitle, {type: 'lection', cm: true, reactive: {state, dispatch() {}}});

    assert.deepEqual(plain(title._getDraggableData()), {type: 'lection', id: 10, name: 'Intro', number: 3, parent: 2});
});

// Exporter.

test('the exporter describes sections for dragging and ignores unknown ones', () => {
    const state = {section: new Map([[5, {id: 5, name: 'Intro', number: 2, parent: 1}]])};
    const exporter = new Exporter();

    assert.deepEqual(plain(exporter.lectionDraggableData(state, 5)), {type: 'lection', id: 5, name: 'Intro', number: 2, parent: 1});
    assert.deepEqual(plain(exporter.chapterDraggableData(state, 5)).type, 'chapter');
    assert.equal(exporter.chapterDraggableData(state, 99), null);
});

test('the exporter adds the children of a section and the drag data of an activity', () => {
    const exporter = new Exporter();
    const tree = {id: 1, children: [{id: 2, children: [{id: 3}]}, {id: 4}]};

    const section = plain(exporter.section({}, tree));
    assert.deepEqual(section.children.map((child) => child.id), [2, 4]);
    assert.deepEqual(section.children[0].children.map((child) => child.id), [3]);
    assert.deepEqual(section.children[1].children, []);

    assert.deepEqual(plain(exporter.cm({}, {id: 8, sectionid: 3, name: 'Page'}).draggabledata),
        {type: 'cm', id: 8, sectionid: 3, name: 'Page'});
});

// Mutations.

const flush = () => new Promise((resolve) => setImmediate(resolve));

test('every move mutation calls the matching action of the server', async() => {
    const processed = [];
    const stateManager = {get: () => ({id: 42}), processUpdates: (updates) => processed.push(updates)};
    const mutations = new Mutations();

    await mutations.lectionMove(stateManager, [1], 5);
    await mutations.lectionMove2Chapter(stateManager, [2], 6);
    await mutations.chapterMove(stateManager, [3], 7);
    await flush();

    assert.deepEqual(mutations.calls.filter((call) => call[0] !== 'lock'), [
        ['lection_move', 42, [1], 5],
        ['lection_move_to_chapter', 42, [2], 6],
        ['chapter_move', 42, [3], 7],
    ]);
    assert.equal(mutations.calls.filter((call) => call[0] === 'lock').length, 6);
    assert.deepEqual(processed, ['updates', 'updates', 'updates']);
});

test('a move without a target is refused', async() => {
    const mutations = new Mutations();

    await assert.rejects(mutations.sectionMove({get: () => ({id: 1})}, [1], 0, 'chapter_move'), /requires targetSectionId/);
});

test('the actions used by the mutations and by the drop code exist', () => {
    const php = fs.readFileSync(path.join(ROOT, 'classes/courseformat/stateactions.php'), 'utf8');

    for (const action of ['lection_move', 'lection_move_to_chapter', 'chapter_move', 'section_move']) {
        assert.match(php, new RegExp(`public function ${action}\\(`), `${action} is missing in stateactions.php`);
    }
    for (const mutation of ['lectionMove', 'lectionMove2Chapter', 'chapterMove', 'sectionMove']) {
        assert.equal(typeof Mutations.prototype[mutation], 'function', `${mutation} is missing in mutations.js`);
    }
});
