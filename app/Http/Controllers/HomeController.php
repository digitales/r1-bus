<?php

namespace App\Http\Controllers;

use App\School\ScreenLayout;
use App\Weather\MorningWeather;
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

    private const WARNING = ['label' => '19', 'text' => 'Diverted at Example Street', 'detail' => 'Until Fri 15 Jan', 'style' => 'bold'];

    private const TRAINS = [
        'mode' => 'trains',
        'heading' => 'To Cambridge',
        'subheading' => 'From London Kings Cross',
        'trains' => [
            ['time' => '09:09', 'status' => 'On time', 'on_time' => true, 'cancelled' => false, 'detail' => 'Platform 9, arrives 10:01', 'destination' => 'Cambridge'],
            ['time' => '09:24', 'status' => 'Expected 09:31', 'on_time' => false, 'cancelled' => false, 'detail' => 'Platform 4, arrives 10:22', 'destination' => 'Ely'],
            ['time' => '09:39', 'status' => 'Cancelled', 'on_time' => false, 'cancelled' => true, 'detail' => '', 'destination' => 'Cambridge'],
            ['time' => '09:54', 'status' => 'On time', 'on_time' => true, 'cancelled' => false, 'detail' => 'Platform 10, arrives 10:46', 'destination' => 'Kings Lynn'],
        ],
        'source' => 'Powered by National Rail',
        'updated' => '08:50',
    ];

    /** The admin's timeline for the same day, in minutes from midnight. */
    private const TIMELINE = [
        ['start' => 420, 'end' => 500, 'view' => null, 'label' => 'What today needs'],
        ['start' => 500, 'end' => 525, 'view' => 'buses', 'label' => 'To Holborn'],
        ['start' => 525, 'end' => 555, 'view' => 'trains', 'label' => 'To Cambridge'],
        ['start' => 555, 'end' => 870, 'view' => null, 'label' => 'School week'],
        ['start' => 870, 'end' => 930, 'view' => 'buses', 'label' => 'To Angel'],
        ['start' => 930, 'end' => 1080, 'view' => null, 'label' => 'What is next'],
    ];

    public function __invoke(): View
    {
        return view('home', [
            'day' => [
                ['time' => '07:30', 'caption' => 'Before the first bus, what today needs. Coats included.', 'screen' => [
                    'heading' => 'Today',
                    'subheading' => 'Thursday 14 January',
                    'rows' => [
                        ['label' => 'Rain', 'text' => 'Likely from 14:00, take coats', 'detail' => 'Feels like 6 to 9°C', 'style' => 'bold'],
                        ['label' => 'Thu 14', 'text' => 'PE kit', 'style' => 'plain'],
                    ],
                    'source' => MorningWeather::CREDIT,
                    'footer' => 'First buses 08:20',
                    'updated' => '07:30',
                ]],
                ['time' => '08:24', 'caption' => 'On the way out, the next buses from your stop, and a warning if one is diverted.', 'screen' => self::OUT + ['rows' => [self::WARNING], 'updated' => '08:24']],
                ['time' => '08:50', 'caption' => 'After drop-off, the train to work. Or the lack of one.', 'screen' => self::TRAINS],
                ['time' => '11:00', 'caption' => 'With nothing to catch, the school week takes over.', 'screen' => ScreenLayout::EXAMPLE],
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
            'timeline' => self::TIMELINE,
            'bus' => self::OUT,
            'week' => ScreenLayout::EXAMPLE,
        ]);
    }
}
