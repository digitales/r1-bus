<?php

namespace App\Livewire;

use App\Enums\Direction;
use App\Enums\Slot;
use App\School\SchoolCalendar;
use App\School\SchoolStore;
use App\Services\BusStore;
use App\Services\DeviceToken;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Component;

class Overview extends Component
{
    public function render(SchoolStore $school, BusStore $buses, DeviceToken $token): View
    {
        $now = CarbonImmutable::now(config('bus.timezone'));
        $today = $now->startOfDay();
        $settings = $school->settings();
        $calendar = $settings === null ? null : new SchoolCalendar($settings, $school->events());
        $schoolDay = $calendar?->nextSchoolDay($today);
        $periods = $this->periods($calendar, $schoolDay);

        // Once today's last period is done, the next school day is more use.
        if ($periods !== [] && end($periods)['end']->lte($now)) {
            $schoolDay = $calendar->nextSchoolDay($today->addDay());
            $periods = $this->periods($calendar, $schoolDay);
        }

        return view('livewire.overview', [
            'todo' => $this->todo($school, $buses, $schoolDay !== null),
            'today' => $today,
            'schoolDay' => $schoolDay,
            'periods' => $periods,
            'schoolStops' => $settings?->stops ?? [],
            'r1Url' => route('r1.show', ['token' => $token->current()]),
            'services' => [
                ['School email reading', filled(config('services.openrouter.key')), 'On, using '.config('services.openrouter.model'), 'Off. OPENROUTER_API_KEY is not set on the server.'],
                ['Email forwarding', filled(config('school.inbound_secret')), 'On', 'Off. SCHOOL_INBOUND_SECRET is not set on the server. Pasting an email still works.'],
                ['TfL key', filled(config('services.tfl.app_key')), 'Set', 'Not set. Bus times work, but TfL may limit them. Add TFL_APP_KEY on the server.'],
            ],
        ]);
    }

    /**
     * The blocks of the timeline as they fall on this day.
     */
    private function periods(?SchoolCalendar $calendar, ?CarbonImmutable $day): array
    {
        if ($calendar === null || $day === null) {
            return [];
        }

        return array_values(array_filter($calendar->plan($day)->segments($day, $day->addDay()), fn (array $segment) => $segment['key'] !== null));
    }

    /**
     * What is waiting for a person, most urgent first.
     *
     * @return list<array{text: string, action: string, route: string}>
     */
    private function todo(SchoolStore $school, BusStore $buses, bool $hasSchoolDay): array
    {
        $emails = collect($school->emails())->countBy('status');
        $todo = [];

        if ($count = $emails->get('review')) {
            $todo[] = ['text' => $count.' school '.Str::plural('email', $count).' to check before '.($count === 1 ? 'it goes' : 'they go').' on the reader', 'action' => 'Check', 'route' => 'emails'];
        }

        if ($count = $emails->get('failed')) {
            $todo[] = ['text' => $count.' school '.Str::plural('email', $count).' could not be read', 'action' => 'See why', 'route' => 'emails'];
        }

        if (! $hasSchoolDay) {
            $todo[] = ['text' => 'No school days ahead, so the reader has nothing to show. Add the term dates', 'action' => 'Add dates', 'route' => 'reader'];
        }

        $missing = count(Slot::cases()) * count(Direction::cases()) - collect($buses->stops())->flatten()->count();

        if ($missing > 0) {
            $todo[] = ['text' => $missing.' of the R1\'s 4 stops '.($missing === 1 ? 'is' : 'are').' not set', 'action' => 'Set stops', 'route' => 'r1.stops'];
        }

        return $todo;
    }
}
