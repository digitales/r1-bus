<?php

use App\School\ScreenImage;

function pictureOf(array $screen): GdImage
{
    return imagecreatefromstring(app(ScreenImage::class)->png($screen + ['mode' => 'week', 'heading' => 'Week of 5 October', 'subheading' => 'Reception']));
}

function isBlack(GdImage $picture, int $x, int $y): bool
{
    return (imagecolorat($picture, $x, $y) & 0xFF) === 0;
}

/** Rows of the picture where the left edge of an early finish bar is black, below the header. */
function barRows(GdImage $picture): int
{
    return count(array_filter(range(60, 719), fn (int $y) => isBlack($picture, 11, $y)));
}

it('has a black header and nothing else to start with', function () {
    $picture = pictureOf([]);

    expect(isBlack($picture, 2, 2))->toBeTrue()
        ->and(isBlack($picture, 2, 59))->toBeTrue()
        ->and(isBlack($picture, 2, 60))->toBeFalse()
        ->and(barRows($picture))->toBe(0);
});

it('puts an early finish in a black bar', function () {
    $row = ['label' => 'Fri 9', 'text' => 'School finishes 13:45', 'detail' => null];

    expect(barRows(pictureOf(['rows' => [['style' => 'alert'] + $row]])))->toBeGreaterThan(30)
        ->and(barRows(pictureOf(['rows' => [['style' => 'bold'] + $row]])))->toBe(0);
});

it('never leaves the early finish out when there is too much to fit', function () {
    $rows = array_fill(0, 25, ['label' => 'Wed 7', 'text' => str_repeat('a long thing to bring ', 5), 'detail' => str_repeat('more ', 40), 'style' => 'plain']);
    $rows[] = ['label' => 'Fri 9', 'text' => 'School finishes 13:45', 'detail' => null, 'style' => 'alert'];
    $topic = ['text' => str_repeat('counting ', 20), 'detail' => str_repeat('again ', 40)];
    $topics = array_map(fn (string $key) => ['key' => $key, 'label' => $key] + $topic, ['book', 'phonics', 'maths']);

    expect(barRows(pictureOf(['rows' => $rows, 'topics' => $topics])))->toBeGreaterThan(30);
});

it('puts half-width neighbours side by side and gives a lone one the page', function (array $halves, bool $divided) {
    $topics = array_map(fn (string $key) => ['key' => $key, 'label' => 'Maths', 'text' => 'Counting'], ['book', 'phonics', 'maths']);
    $modules = array_map(fn (string $key) => ['id' => $key, 'half' => in_array($key, $halves, true), 'shown' => true], ['book', 'phonics', 'maths']);
    $picture = pictureOf(['topics' => $topics, 'modules' => $modules]);
    $divider = array_filter(range(60, 700), fn (int $y) => isBlack($picture, 240, $y) && isBlack($picture, 241, $y) && ! isBlack($picture, 236, $y) && ! isBlack($picture, 245, $y));

    expect(count($divider) > 40)->toBe($divided);
})->with([
    'none' => [[], false],
    'first two' => [['book', 'phonics'], true],
    'last two' => [['phonics', 'maths'], true],
    'not neighbours' => [['book', 'maths'], false],
]);

it('draws the parts in the order given', function () {
    $row = ['label' => 'Fri 9', 'text' => 'School finishes 13:45', 'detail' => null, 'style' => 'alert'];
    $topics = [['key' => 'book', 'label' => 'Book', 'text' => 'A made-up book']];
    $first = fn (array $order) => min(array_filter(range(60, 719), fn (int $y) => isBlack(pictureOf([
        'rows' => [$row], 'topics' => $topics, 'modules' => array_map(fn (string $id) => ['id' => $id, 'half' => false, 'shown' => true], $order),
    ]), 11, $y)));

    expect($first(['dates', 'book']))->toBeLessThan(120)
        ->and($first(['book', 'dates']))->toBeGreaterThan(160);
});

it('keeps the early finish and every topic on the page, whatever the layout', function (array $order, bool $half) {
    $long = ['text' => str_repeat('counting ', 20), 'detail' => str_repeat('again ', 40)];
    $picture = pictureOf([
        'rows' => [...array_fill(0, 12, ['label' => 'Wed 7', 'text' => str_repeat('bring this ', 9), 'style' => 'plain']), ['label' => 'Fri 9', 'text' => 'School finishes', 'style' => 'alert']],
        'topics' => array_map(fn (string $key) => ['key' => $key, 'label' => $key] + $long, ['book', 'phonics', 'maths']),
        'modules' => array_map(fn (string $id) => ['id' => $id, 'half' => $half && $id !== 'dates', 'shown' => true], $order),
    ]);
    // Nothing touches the last lines, so nothing was cut off there.
    $last = array_filter(range(0, 479), fn (int $x) => isBlack($picture, $x, 716) || isBlack($picture, $x, 719));

    expect(barRows($picture))->toBeGreaterThan(30)->and($last)->toBe([]);
})->with([[['dates', 'book', 'phonics', 'maths']], [['book', 'dates', 'phonics', 'maths']], [['book', 'phonics', 'maths', 'dates']]])->with([true, false]);

it('copes with emoji, accents and words wider than the screen', function () {
    expect(pictureOf(['topics' => [['key' => 'book', 'label' => 'Book', 'text' => '🎄 '.str_repeat('W', 200)], ['key' => 'maths', 'label' => 'Maths', 'text' => '🎄']], 'message' => 'Café']))->toBeInstanceOf(GdImage::class);
});

it('leaves buses to the reader', function () {
    expect(app(ScreenImage::class)->png(['heading' => 'To Angel', 'subheading' => '', 'buses' => [['route' => '19']]]))->toBeNull();
});

/** Black pixels below the header, as a measure of how large the text is. */
function inkOf(array $screen): int
{
    $picture = pictureOf($screen);
    $ink = 0;

    for ($y = 90; $y < 720; $y += 3) {
        for ($x = 0; $x < 480; $x++) {
            $ink += isBlack($picture, $x, $y) ? 1 : 0;
        }
    }

    return $ink;
}

it('draws larger text for each larger size', function (array $screen) {
    [$standard, $large, $largest] = array_map(fn (string $size) => inkOf(['text_size' => $size] + $screen), ['standard', 'large', 'largest']);

    expect($large)->toBeGreaterThan($standard * 1.1)->and($largest)->toBeGreaterThan($large * 1.1);
})->with([
    'dates' => [['rows' => [['label' => 'Wed 7', 'text' => 'PE kit', 'detail' => 'In the blue bag', 'style' => 'plain']]]],
    'a message' => [['mode' => 'idle', 'message' => 'Nothing extra to bring or remember.']],
]);

it('goes back to the size that fits when a larger one would leave something out', function () {
    $rows = array_fill(0, 18, ['label' => 'Wed 7', 'text' => 'PE kit', 'detail' => null, 'style' => 'plain']);
    $png = fn (string $size) => app(ScreenImage::class)->png(['mode' => 'day', 'heading' => 'Today', 'subheading' => '', 'rows' => $rows, 'text_size' => $size]);

    expect($png('largest'))->toBe($png('standard'));
});

it('keeps an early finish on the page in every size', function (string $size) {
    $long = ['text' => str_repeat('counting ', 20), 'detail' => str_repeat('again ', 40)];

    expect(barRows(pictureOf([
        'text_size' => $size,
        'rows' => [...array_fill(0, 12, ['label' => 'Wed 7', 'text' => str_repeat('bring this ', 9), 'style' => 'plain']), ['label' => 'Fri 9', 'text' => 'School finishes', 'style' => 'alert']],
        'topics' => array_map(fn (string $key) => ['key' => $key, 'label' => $key] + $long, ['book', 'phonics', 'maths']),
    ])))->toBeGreaterThan(30);
})->with(['large', 'largest']);

it('draws larger buses, and never cuts a closed stop off the page', function () {
    $buses = array_fill(0, 3, ['route' => '341', 'destination' => 'A Destination With Quite A Long Name', 'due_at' => 0, 'minutes' => 12]);
    $warning = ['label' => '341', 'text' => 'This stop is closed until further notice', 'detail' => str_repeat('Use the next stop. ', 8), 'style' => 'alert'];
    $picture = pictureOf(['mode' => 'buses', 'text_size' => 'largest', 'buses' => $buses, 'rows' => [$warning, $warning]]);

    // The bars are whole: each ends before the page does.
    expect(barRows($picture))->toBeGreaterThan(200)->and(isBlack($picture, 11, 719))->toBeFalse();
});
