<?php

use App\School\SchoolYear;

/**
 * A made-up school year, and the start of the next.
 */
function schoolYear(int $year = 2026, array $closed = []): SchoolYear
{
    return new SchoolYear($year, [
        ['start' => '2027-09-02', 'end' => '2027-10-22'],
        ['start' => '2026-09-02', 'end' => '2026-10-23'],
        ['start' => '2026-11-02', 'end' => '2026-12-18'],
        ['start' => '2027-01-04', 'end' => '2027-02-12'],
        ['start' => '2027-02-22', 'end' => '2027-03-25'],
        ['start' => '2027-04-12', 'end' => '2027-07-21'],
        ['start' => '', 'end' => ''],
    ], $closed, ['2027-05-03' => 'Early May bank holiday', '2026-12-25' => 'Christmas Day']);
}

function kindOf(SchoolYear $year, string $date): ?string
{
    return collect($year->months())->pluck('days')->flatten(1)->firstWhere('date', $date)['kind'];
}

it('names the terms and the holidays between them', function () {
    $terms = schoolYear()->terms();

    expect(array_column($terms, 'name'))->toBe(['Autumn 1', 'Autumn 2', 'Spring 1', 'Spring 2', 'Summer term'])
        ->and(array_column($terms, 'index'))->toBe([1, 2, 3, 4, 5])
        ->and(array_map(fn (array $term) => $term['holiday']['name'], $terms))->toBe(['Half term', 'Christmas holiday', 'Half term', 'Easter holiday', 'Summer holiday'])
        ->and($terms[0]['holiday']['start']->format('Y-m-d'))->toBe('2026-10-26')
        ->and($terms[0]['holiday']['end']->format('Y-m-d'))->toBe('2026-10-30')
        ->and($terms[1]['holiday']['days'])->toBe(10);
});

it('says what each day is', function (string $date, ?string $kind) {
    expect(kindOf(schoolYear(closed: ['2026-11-20', '2027-05-03']), $date))->toBe($kind);
})->with([
    'before the first term' => ['2026-09-01', null],
    'first day' => ['2026-09-02', 'term'],
    'weekend' => ['2026-09-05', null],
    'last day' => ['2026-10-23', 'term'],
    'half term' => ['2026-10-26', 'holiday'],
    'day off' => ['2026-11-20', 'off'],
    'bank holiday in a term' => ['2027-05-03', 'bank'],
    'bank holiday in a holiday' => ['2026-12-25', 'holiday'],
    'summer' => ['2027-08-31', 'holiday'],
]);

it('counts school days without weekends and days off', function () {
    // 38 weekdays in the first half of autumn.
    expect(schoolYear()->terms()[0]['days'])->toBe(38)
        ->and(schoolYear(closed: ['2026-10-12', '2026-10-17'])->terms()[0]['days'])->toBe(37);
});

it('leaves a gap blank when a term is missing', function () {
    $year = new SchoolYear(2026, [['start' => '2026-09-02', 'end' => '2026-10-23'], ['start' => '2027-04-12', 'end' => '2027-05-28']], [], []);

    expect(kindOf($year, '2027-01-11'))->toBeNull()
        ->and($year->terms()[0]['holiday'])->toBeNull()
        // May is too early to be sure the summer has started.
        ->and($year->terms()[1]['holiday'])->toBeNull();
});

it('lays out twelve months from September', function () {
    $months = schoolYear()->months();

    expect(array_column($months, 'name'))->toHaveCount(12)
        ->and($months[0]['name'])->toBe('September 2026')
        ->and($months[0]['blanks'])->toBe(1)
        ->and($months[11]['name'])->toBe('August 2027')
        ->and($months[5]['days'])->toHaveCount(28);
});
