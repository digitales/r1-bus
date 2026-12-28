<?php

namespace App\Livewire;

use App\Enums\Device;
use App\Enums\Direction;
use App\Enums\Slot;
use App\Livewire\Concerns\PicksMoment;
use App\School\SchoolCalendar;
use App\School\SchoolStore;
use App\Services\Devices;
use App\Services\StopList;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Component;

class Overview extends Component
{
    use PicksMoment;

    public function render(SchoolStore $school, StopList $stops, Devices $devices): View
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
            'todo' => $this->todo($school, $stops, $devices, $schoolDay !== null),
            'hasReader' => $devices->has(Device::Reader),
            'hasR1' => $devices->has(Device::R1),
            'today' => $today,
            'schoolDay' => $schoolDay,
            'periods' => $periods,
            'schoolStops' => $settings?->stops ?? [],
            'at' => $this->at(),
            'live' => $this->isNow(),
            'services' => [
                ['School email reading', filled(config('services.openrouter.key')), 'On, using '.config('services.openrouter.model'), 'Off. OPENROUTER_API_KEY is not set on the server.'],
                ['Email forwarding', filled(config('school.inbound_address')) && (filled(config('school.postmark_secret')) || filled(config('school.inbound_secret'))), 'On', 'Not fully set up. POSTMARK_INBOUND_SECRET or SCHOOL_INBOUND_ADDRESS is not set on the server. Pasting an email still works.'],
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
    private function todo(SchoolStore $school, StopList $stops, Devices $devices, bool $hasSchoolDay): array
    {
        $emails = collect($school->emails())->countBy('status');
        $todo = [];

        if ($count = $emails->get('review')) {
            $todo[] = ['text' => $count.' school '.Str::plural('email', $count).' to check before '.($count === 1 ? 'it goes' : 'they go').($devices->has(Device::Reader) ? ' on the X4 Pro' : ' on your dashboard'), 'action' => 'Check', 'route' => 'emails'];
        }

        if ($count = $emails->get('failed')) {
            $todo[] = ['text' => $count.' school '.Str::plural('email', $count).' could not be read', 'action' => 'See why', 'route' => 'emails'];
        }

        if (! $hasSchoolDay) {
            $todo[] = ['text' => 'No school days ahead. Add the term dates to see what each day needs', 'action' => 'Add dates', 'route' => 'school'];
        }

        $missing = count(Slot::cases()) * count(Direction::cases()) - count(Arr::flatten($stops->assigned()));

        if ($missing > 0 && $devices->has(Device::R1)) {
            $todo[] = ['text' => $missing.' of the R1\'s 4 stops '.($missing === 1 ? 'is' : 'are').' not set', 'action' => 'Choose stops', 'route' => 'r1'];
        }

        return $todo;
    }
}
