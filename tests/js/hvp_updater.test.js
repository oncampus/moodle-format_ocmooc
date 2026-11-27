'use strict';

// Run with: node --test tests/js/
// Loads amd/src/hvp_updater.js with fake jQuery, core/ajax, H5P and the browser globals.

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const SOURCE = fs.readFileSync(path.join(__dirname, '../../amd/src/hvp_updater.js'), 'utf8');
const EXTENSIONS = 'http://id.tincanapi.com/extension/ending-point';

// Objects created inside the sandbox have another prototype, so they are copied before they are compared.
const plain = (value) => JSON.parse(JSON.stringify(value));

/**
 * Load the module and run init() against the given H5P contents.
 *
 * @param {object} contents Value of H5PIntegration.contents, keyed by "cid-<id>".
 * @param {object} response Answer of the web service.
 * @return {object} Recorded web service calls, posted messages and an answer() helper.
 */
const setup = (contents, response = {sectionId: 7, percentage: 50}) => {
    const calls = [];
    const messages = [];
    const warnings = [];
    let listeners = [];

    const videoHandlers = [];
    const frameWindow = {H5P: {instances: [{video: {on: (name, callback) => videoHandlers.push(callback)}}]}};
    const $ = (target) => (target === '.h5p-iframe' ? [{contentWindow: frameWindow}] : {ready: (callback) => callback()});
    $.each = (collection, callback) => {
        Object.keys(collection).forEach((key) => {
            const index = Array.isArray(collection) ? Number(key) : key;
            callback.call(collection[key], index, collection[key]);
        });
    };
    const ajax = {
        call: (requests) => {
            calls.push(...plain(requests));
            return [{
                done(callback) {
                    callback(response);
                    return this;
                },
                fail() {
                    return this;
                },
            }];
        },
    };
    const sandbox = {
        window: {
            console: {warn: (...args) => warnings.push(args)},
            parent: {postMessage: (message) => messages.push(plain(message))},
        },
        console: {log() {}, warn: (...args) => warnings.push(args)},
        setTimeout: () => 0,
        H5P: {
            externalDispatcher: {
                on: (name, listener) => listeners.push(listener),
                off: (name, listener) => {
                    listeners = listeners.filter((item) => item !== listener);
                },
            },
        },
        define: (deps, factory) => {
            sandbox.factory = factory;
        },
    };
    if (contents !== undefined) {
        sandbox.H5PIntegration = {contents};
    }
    vm.runInNewContext(SOURCE, sandbox);
    sandbox.factory($, ajax).init();

    return {
        calls,
        messages,
        warnings,
        answer: (event) => listeners.slice().forEach((listener) => listener(event)),
        videoState: (state) => videoHandlers.forEach((callback) => callback({data: state})),
    };
};

/**
 * Build a fake H5P xAPI event.
 *
 * @param {object} options Event options.
 * @return {object}
 */
const xapi = ({verb, contentId, score = 0, maxScore = 1, subContentId, objectType = 'Activity', endingPoint}) => ({
    data: {
        statement: {
            object: {
                objectType,
                id: 'http://example.com/content' + (subContentId ? '?subContentId=' + subContentId : ''),
                definition: {extensions: {[EXTENSIONS]: endingPoint}},
            },
        },
    },
    getVerifiedStatementValue: () => contentId,
    getVerb: () => verb,
    getScore: () => score,
    getMaxScore: () => maxScore,
});

const content = (library, params) => ({library, jsonContent: JSON.stringify(params)});

test('question set reports each answered question with the number of questions', () => {
    const h5p = setup({'cid-5': content('H5P.QuestionSet 1.20', {
        questions: [{subContentId: 'q1'}, {metadata: {subContentId: 'q2'}}, {}],
    })});

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, maxScore: 2, subContentId: 'q2'}));

    assert.deepEqual(h5p.calls, [{
        methodname: 'format_ocmooc_setgrade_subcontent',
        args: {contentid: 5, subcontentid: 'q2', score: 1, maxscore: 2, totalinteractions: 2},
    }]);
});

test('question set ignores answers of unknown subcontent and answers without subcontent', () => {
    const h5p = setup({'cid-5': content('H5P.QuestionSet 1.20', {questions: [{subContentId: 'q1'}]})});

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, subContentId: 'other'}));
    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1}));

    assert.equal(h5p.calls.length, 0);
});

test('the progress of the lection is posted to the parent page, rounded', () => {
    const h5p = setup(
        {'cid-5': content('H5P.QuestionSet 1.20', {questions: [{subContentId: 'q1'}]})},
        {sectionId: 12, percentage: 66.6}
    );

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, subContentId: 'q1'}));

    assert.deepEqual(h5p.messages, [{
        progressDiv: 'oc-progress-12',
        textDiv: 'oc-progress-text-12',
        percentage: '67%',
    }]);
});

test('events that are not activities are ignored', () => {
    const h5p = setup({'cid-5': content('H5P.QuestionSet 1.20', {questions: [{subContentId: 'q1'}]})});

    h5p.answer(xapi({verb: 'answered', contentId: 5, subContentId: 'q1', objectType: 'Agent'}));

    assert.equal(h5p.calls.length, 0);
});

test('single choice set reports once when completed, as percentage', () => {
    const h5p = setup({'cid-5': content('H5P.SingleChoiceSet 1.11', {
        choices: [{subContentId: 'a'}, {subContentId: 'b'}, {subContentId: 'c'}, {subContentId: 'd'}],
    })});

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, subContentId: 'a'}));
    assert.equal(h5p.calls.length, 0);

    h5p.answer(xapi({verb: 'completed', contentId: 5, score: 3, maxScore: 4}));
    assert.deepEqual(h5p.calls, [{
        methodname: 'format_ocmooc_setgrade',
        args: {contentid: 5, score: 75, maxscore: 100},
    }]);
});

test('essay reports when scored, as percentage', () => {
    const h5p = setup({'cid-5': content('H5P.Essay 1.5', {behaviour: {percentagePassing: 50}})});

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 8, maxScore: 10}));
    assert.equal(h5p.calls.length, 0);

    h5p.answer(xapi({verb: 'scored', contentId: 5, score: 8, maxScore: 10}));
    assert.deepEqual(h5p.calls, [{
        methodname: 'format_ocmooc_setgrade',
        args: {contentid: 5, score: 80, maxscore: 100},
    }]);
});

test('branching scenario counts as fully done when completed', () => {
    const h5p = setup({'cid-5': content('H5P.BranchingScenario 1.8', {})});

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, maxScore: 5}));
    assert.equal(h5p.calls.length, 0);

    h5p.answer(xapi({verb: 'completed', contentId: 5, score: 1, maxScore: 5}));
    assert.deepEqual(h5p.calls, [{
        methodname: 'format_ocmooc_setgrade',
        args: {contentid: 5, score: 100, maxscore: 100},
    }]);
});

test('course presentation counts the scored tasks on its slides', () => {
    const h5p = setup({'cid-5': content('H5P.CoursePresentation 1.26', {
        presentation: {slides: [
            {elements: [{action: {library: 'H5P.MultiChoice 1.14', subContentId: 'm1', params: {}}}]},
            {elements: [
                {action: {library: 'H5P.TrueFalse 1.8', subContentId: 't1', params: {}}},
                {action: {library: 'H5P.AdvancedText 1.1', subContentId: 'x1', params: {}}},
                {action: {library: 'H5P.TrueFalse 1.8', params: {}}},
            ]},
        ]},
    })});

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, maxScore: 1, subContentId: 't1'}));

    assert.deepEqual(h5p.calls, [{
        methodname: 'format_ocmooc_setgrade_subcontent',
        args: {contentid: 5, subcontentid: 't1', score: 1, maxscore: 1, totalinteractions: 2},
    }]);
});

test('unscored course presentation is done when the last slide is reached, once', () => {
    const h5p = setup({'cid-5': content('H5P.CoursePresentation 1.26', {
        presentation: {slides: [
            {elements: [{action: {library: 'H5P.AdvancedText 1.1', subContentId: 'x1', params: {}}}]},
            {elements: []},
            {elements: []},
        ]},
    })});

    h5p.answer(xapi({verb: 'progressed', contentId: 5, endingPoint: 2}));
    assert.equal(h5p.calls.length, 0);

    h5p.answer(xapi({verb: 'progressed', contentId: 5, endingPoint: 3}));
    h5p.answer(xapi({verb: 'progressed', contentId: 5, endingPoint: 3}));
    assert.deepEqual(h5p.calls, [{
        methodname: 'format_ocmooc_setgrade',
        args: {contentid: 5, score: 100, maxscore: 100},
    }]);
});

test('unscored course presentation with one slide is done at once', () => {
    const h5p = setup({'cid-5': content('H5P.CoursePresentation 1.26', {
        presentation: {slides: [{elements: []}]},
    })});

    assert.deepEqual(h5p.calls, [{
        methodname: 'format_ocmooc_setgrade',
        args: {contentid: 5, score: 100, maxscore: 100},
    }]);
});

test('interactive video counts scored interactions and the summary, not text or images', () => {
    const h5p = setup({'cid-5': content('H5P.InteractiveVideo 1.26', {
        interactiveVideo: {
            assets: {interactions: [
                {action: {library: 'H5P.SingleChoiceSet 1.11', subContentId: 'iv1', params: {}}},
                {action: {library: 'H5P.Text 1.1', subContentId: 'iv2', params: {}}},
                {action: {library: 'H5P.Image 1.1', subContentId: 'iv3', params: {}}},
            ]},
            summary: {task: {subContentId: 's1', params: {summaries: [{summary: ['a']}]}}},
        },
    })});

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, maxScore: 1, subContentId: 'iv1'}));

    assert.equal(h5p.calls.length, 1);
    assert.equal(h5p.calls[0].args.totalinteractions, 2);
});

test('interactive video without a summary task does not stop the tracking', () => {
    assert.doesNotThrow(() => setup({'cid-5': content('H5P.InteractiveVideo 1.26', {
        interactiveVideo: {assets: {interactions: []}},
    })}));
});

test('other content types report the score as percentage', () => {
    const h5p = setup({'cid-5': content('H5P.MultiChoice 1.14', {})});

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 3, maxScore: 4}));

    assert.deepEqual(h5p.calls, [{
        methodname: 'format_ocmooc_setgrade',
        args: {contentid: 5, score: 75, maxscore: 100},
    }]);
});

test('broken content data does not stop the tracking of the other content', () => {
    const h5p = setup({
        'cid-1': {library: 'H5P.QuestionSet 1.20', jsonContent: '{not json'},
        'cid-x': content('H5P.QuestionSet 1.20', {}),
        'cid-5': content('H5P.Essay 1.5', {behaviour: {percentagePassing: 50}}),
    });

    h5p.answer(xapi({verb: 'scored', contentId: 5, score: 1, maxScore: 2}));

    assert.equal(h5p.calls.length, 1);
    assert.equal(h5p.warnings.length > 0, true);
});

test('missing H5P integration data is tolerated', () => {
    const h5p = setup(undefined);

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, maxScore: 2}));

    assert.equal(h5p.calls.length, 1);
});

test('interactive video without scored interactions is done when the video ends', () => {
    const h5p = setup({'cid-5': content('H5P.InteractiveVideo 1.26', {
        interactiveVideo: {assets: {interactions: [
            {action: {library: 'H5P.Text 1.1', subContentId: 'iv1', params: {}}},
        ]}},
    })});

    h5p.videoState(1);
    assert.equal(h5p.calls.length, 0);

    h5p.videoState(0);
    assert.deepEqual(h5p.calls, [{
        methodname: 'format_ocmooc_setgrade',
        args: {contentid: 5, score: 100, maxscore: 100},
    }]);
});

const course = (...elements) => content('H5P.CoursePresentation 1.26', {
    presentation: {slides: [{elements: elements.map((action) => ({action}))}]},
});

const SCORED_LIBRARIES = [
    'H5P.Blanks 1.14', 'H5P.DragQuestion 1.14', 'H5P.DragText 1.10', 'H5P.Essay 1.5', 'H5P.GuessTheAnswer 1.5',
    'H5P.ImageHotspotQuestion 1.8', 'H5P.MarkTheWords 1.11', 'H5P.MemoryGame 1.3', 'H5P.MultiChoice 1.16',
    'H5P.MultiMediaChoice 0.3', 'H5P.Questionnaire 1.3', 'H5P.TrueFalse 1.8', 'H5P.BranchingScenario 1.8',
];

for (const library of SCORED_LIBRARIES) {
    test(`${library.split(' ')[0]} on a course presentation slide counts as one scored task`, () => {
        const h5p = setup({'cid-5': course({library, subContentId: 'e1', params: {}})});

        h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, maxScore: 2, subContentId: 'e1'}));

        assert.deepEqual(h5p.calls, [{
            methodname: 'format_ocmooc_setgrade_subcontent',
            args: {contentid: 5, subcontentid: 'e1', score: 1, maxscore: 2, totalinteractions: 1},
        }]);
    });
}

test('a single choice set inside a presentation counts its complete choices', () => {
    const h5p = setup({'cid-5': course({
        library: 'H5P.SingleChoiceSet 1.11',
        subContentId: 'set',
        params: {choices: [
            {subContentId: 'c1', question: 'Q1', answers: ['a']},
            {subContentId: 'c2', question: 'Q2', answers: ['a']},
            {subContentId: 'c3', question: 'Q3'},
            {subContentId: 'c4', answers: ['a']},
        ]},
    })});

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, maxScore: 1, subContentId: 'c2'}));
    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, maxScore: 1, subContentId: 'c3'}));

    assert.equal(h5p.calls.length, 1);
    assert.equal(h5p.calls[0].args.subcontentid, 'c2');
    assert.equal(h5p.calls[0].args.totalinteractions, 2);
});

test('a summary inside a presentation counts the summaries that have content', () => {
    const h5p = setup({'cid-5': course({
        library: 'H5P.Summary 1.10',
        subContentId: 'sum',
        params: {summaries: [
            {summary: ['a', 'b'], subContentId: 's1'},
            {subContentId: 's2'},
            {summary: ['c'], subContentId: 's3'},
        ]},
    })});

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, maxScore: 1, subContentId: 's3'}));

    assert.equal(h5p.calls[0].args.totalinteractions, 2);
});

test('an interactive video inside a presentation counts its tasks and its summary', () => {
    const h5p = setup({'cid-5': course({
        library: 'H5P.InteractiveVideo 1.26',
        subContentId: 'video',
        params: {interactiveVideo: {
            assets: {interactions: [
                {action: {library: 'H5P.TrueFalse 1.8', subContentId: 'v1', params: {}}},
                {action: {library: 'H5P.Text 1.1', subContentId: 'v2', params: {}}},
            ]},
            summary: {task: {params: {summaries: [{summary: ['a'], subContentId: 'vs1'}]}}},
        }},
    })});

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, maxScore: 1, subContentId: 'vs1'}));

    assert.equal(h5p.calls[0].args.totalinteractions, 2);
});

test('content types without a handler are not counted on a presentation slide', () => {
    const h5p = setup({'cid-5': course(
        {library: 'H5P.AdvancedText 1.1', subContentId: 't1', params: {}},
        {library: 'H5P.TrueFalse 1.8', subContentId: 'q1', params: {}}
    )});

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, maxScore: 1, subContentId: 't1'}));
    assert.equal(h5p.calls.length, 0);

    h5p.answer(xapi({verb: 'answered', contentId: 5, score: 1, maxScore: 1, subContentId: 'q1'}));
    assert.equal(h5p.calls[0].args.totalinteractions, 1);
});
