import assert from 'node:assert/strict';
import { test } from 'node:test';
import { nextDay } from '../../resources/js/school-year.js';

// Two school weeks around a half term, with no Friday in the first.
const dates = ['2026-10-19', '2026-10-20', '2026-10-21', '2026-10-22', '2026-11-02', '2026-11-03', '2026-11-06'];

test('sideways goes to the next school day, over weekends and holidays', () => {
    assert.equal(nextDay(dates, '2026-10-20', 'ArrowRight'), '2026-10-21');
    assert.equal(nextDay(dates, '2026-10-22', 'ArrowRight'), '2026-11-02');
    assert.equal(nextDay(dates, '2026-11-02', 'ArrowLeft'), '2026-10-22');
});

test('up and down keep to the weekday', () => {
    assert.equal(nextDay(dates, '2026-10-20', 'ArrowDown'), '2026-11-03');
    assert.equal(nextDay(dates, '2026-11-03', 'ArrowUp'), '2026-10-20');
});

test('stops at the ends', () => {
    assert.equal(nextDay(dates, '2026-10-19', 'ArrowLeft'), null);
    assert.equal(nextDay(dates, '2026-11-06', 'ArrowDown'), null);
});
