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
    $topics = array_map(fn (string $label) => ['label' => $label] + $topic, ['Focus book', 'Phonics', 'Maths']);

    expect(barRows(pictureOf(['rows' => $rows, 'topics' => $topics])))->toBeGreaterThan(30);
});

it('draws two topics side by side, and one or three with the first across the page', function (int $count) {
    $topics = array_fill(0, $count, ['label' => 'Maths', 'text' => 'Counting']);
    $divider = count(array_filter(range(60, 400), fn (int $y) => isBlack(pictureOf(['topics' => $topics]), 240, $y) && ! isBlack(pictureOf(['topics' => $topics]), 236, $y)));

    expect($divider > 30)->toBe($count > 1);
})->with([1, 2, 3]);

it('copes with emoji, accents and words wider than the screen', function () {
    expect(pictureOf(['topics' => [['label' => 'Book', 'text' => '🎄 '.str_repeat('W', 200)], ['label' => 'Maths', 'text' => '🎄']], 'message' => 'Café']))->toBeInstanceOf(GdImage::class);
});

it('leaves buses to the reader', function () {
    expect(app(ScreenImage::class)->png(['heading' => 'To Angel', 'subheading' => '', 'buses' => [['route' => '19']]]))->toBeNull();
});
