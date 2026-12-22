<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * The public home page. Its screens are drawn from made-up data in the shape
 * ScreenBuilder returns, so a real stop, time or school never appears on it.
 */
class HomeController extends Controller
{
    private const OUT = [
        'heading' => 'To Holborn',
        'subheading' => 'Angel Station, Stop F',
        'buses' => [
            ['route' => '38', 'destination' => 'Victoria', 'minutes' => 3],
            ['route' => '19', 'destination' => 'Battersea Bridge', 'minutes' => 7],
            ['route' => '341', 'destination' => 'Waterloo', 'minutes' => 12],
            ['route' => '38', 'destination' => 'Victoria', 'minutes' => 15],
        ],
    ];

    private const BACK = [
        'heading' => 'To Angel',
        'subheading' => 'Holborn Station, Stop K',
        'buses' => [
            ['route' => '19', 'destination' => 'Finsbury Park', 'minutes' => 2],
            ['route' => '38', 'destination' => 'Clapton Pond', 'minutes' => 6],
            ['route' => '341', 'destination' => 'Northumberland Park', 'minutes' => 11],
        ],
    ];

    private const WEEK = [
        'heading' => 'Week of 11 January',
        'subheading' => 'Reception',
        'rows' => [
            ['label' => 'Thu 14', 'text' => 'PE kit', 'style' => 'bold'],
            ['label' => 'Fri 15', 'text' => 'School finishes 13:45', 'style' => 'alert'],
            ['label' => 'Fri 15', 'text' => 'Library books back', 'style' => 'plain'],
        ],
        'topics' => [
            ['label' => 'Focus book', 'text' => 'The Gruffalo'],
            ['label' => 'Phonics', 'text' => 'sh, ch, th', 'detail' => 'and tricky words'],
            ['label' => 'Maths', 'text' => 'One more, one less'],
        ],
        'footer' => 'Next buses 14:30',
        'updated' => '11:00',
    ];

    public function __invoke(): View
    {
        return view('home', [
            'day' => [
                ['time' => '07:30', 'caption' => 'Before the first bus, it shows what today needs.', 'screen' => [
                    'heading' => 'Today',
                    'subheading' => 'Thursday 14 January',
                    'rows' => [['label' => 'Thu 14', 'text' => 'PE kit', 'style' => 'plain']],
                    'footer' => 'First buses 08:20',
                    'updated' => '07:30',
                ]],
                ['time' => '08:24', 'caption' => 'On the way out, the next buses from your stop.', 'screen' => self::OUT + ['updated' => '08:24']],
                ['time' => '11:00', 'caption' => 'With no bus to catch, the school week takes over.', 'screen' => self::WEEK],
                ['time' => '15:20', 'caption' => 'After pick-up, the buses back.', 'screen' => self::BACK + ['updated' => '15:20']],
                ['time' => '18:00', 'caption' => 'In the evening, a head start on tomorrow.', 'screen' => [
                    'heading' => 'Tomorrow',
                    'subheading' => 'Friday 15 January',
                    'rows' => [
                        ['label' => 'Fri 15', 'text' => 'School finishes 13:45', 'style' => 'alert'],
                        ['label' => 'Fri 15', 'text' => 'Library books back', 'style' => 'plain'],
                    ],
                    'footer' => 'First buses 08:20',
                    'updated' => '18:00',
                ]],
            ],
            'startsOn' => 1,
            'bus' => self::OUT,
            'week' => self::WEEK,
        ]);
    }
}
