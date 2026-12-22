import { test } from 'node:test';
import assert from 'node:assert/strict';
import { drag, fit } from '../../resources/js/timeline.js';

// 08:20 to 09:00, 09:00 to 09:30, 14:30 to 15:15
const blocks = [{ index: 0, start: 500, end: 540 }, { index: 1, start: 540, end: 570 }, { index: 2, start: 870, end: 915 }];
const move = (index, part, delta) => drag(blocks, index, part, delta, 420, 1080);

test('a block moves in steps of five minutes', () => {
    assert.deepEqual(move(2, 'move', -32), [{ index: 2, start: 840, end: 885 }]);
    assert.deepEqual(move(2, 'move', 2), []);
});

test('a block stops at its neighbours and at the ends of the timeline', () => {
    assert.deepEqual(move(2, 'move', -900), [{ index: 2, start: 570, end: 615 }]);
    assert.deepEqual(move(0, 'move', -900), [{ index: 0, start: 420, end: 460 }]);
    assert.deepEqual(move(0, 'move', 60), []);
    assert.deepEqual(move(2, 'end', 900), [{ index: 2, start: 870, end: 1080 }]);
});

test('an edge two blocks share moves for both and leaves each some time', () => {
    assert.deepEqual(move(0, 'end', 10), [{ index: 0, start: 500, end: 550 }, { index: 1, start: 550, end: 570 }]);
    assert.deepEqual(move(1, 'start', -300), [{ index: 1, start: 505, end: 570 }, { index: 0, start: 500, end: 505 }]);
});

test('an edge lands on five minutes even when the time was typed', () => {
    assert.deepEqual(drag([{ index: 0, start: 497, end: 540 }], 0, 'start', 6, 420, 1080), [{ index: 0, start: 505, end: 540 }]);
});

test('a day that runs to midnight ends at 23:59', () => {
    assert.deepEqual(drag([{ index: 0, start: 1200, end: 1260 }], 0, 'end', 400, 420, 1440), [{ index: 0, start: 1200, end: 1439 }]);
});

test('a new block is an hour or what is left of the gap', () => {
    assert.deepEqual(fit(700, 570, 870), [690, 750]);
    assert.deepEqual(fit(572, 570, 870), [570, 630]);
    assert.deepEqual(fit(865, 570, 870), [855, 870]);
    assert.deepEqual(fit(502, 500, 510), [500, 510]);
});
