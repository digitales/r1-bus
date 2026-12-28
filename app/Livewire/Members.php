<?php

namespace App\Livewire;

use App\Accounts\Households;
use App\Accounts\People;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Who shares this household. Everyone sees the list, the organiser changes it,
 * and the owner of the site also starts and deletes other households.
 */
class Members extends Component
{
    public string $email = '';

    public string $newHousehold = '';

    /** Shown once, because only its hash is kept. */
    #[Locked]
    public ?string $invitation = null;

    #[Locked]
    public ?string $invited = null;

    public ?string $notice = null;

    public function invite(People $people): void
    {
        abort_unless(Auth::user()->organiser, 403);
        $this->start('email');

        $token = $people->invite($this->email, Auth::user()->household);

        if ($token === null) {
            $this->addError('email', count($people->in(Auth::user()->household)) >= People::MAX_IN_HOUSEHOLD
                ? 'A household can have '.People::MAX_IN_HOUSEHOLD.' people.'
                : 'That address cannot be added. It may already be in use here.');

            return;
        }

        $this->show($token, $this->email);
        $this->reset('email');
    }

    public function startHousehold(People $people): void
    {
        abort_unless(Auth::user()->owner, 403);
        $this->start('newHousehold');

        $token = $people->invite($this->newHousehold);

        if ($token === null) {
            $this->addError('newHousehold', 'That address cannot be added. It may already be in use here.');

            return;
        }

        $this->show($token, $this->newHousehold);
        $this->reset('newHousehold');
    }

    public function inviteAgain(People $people, string $id): void
    {
        $person = $this->changeable($people, $id);
        $this->show($people->inviteAgain($person['id']), $person['email']);
    }

    public function remove(People $people, string $id): void
    {
        $person = $this->changeable($people, $id);
        // Without its organiser nobody could look after a household.
        abort_if($person['organiser'], 403);

        $people->remove($person['id']);
        $this->reset('invitation', 'invited');
        $this->notice = "Removed {$person['email']}. They are signed out everywhere.";
    }

    public function deleteHousehold(Households $households, People $people, string $id): void
    {
        abort_unless(Auth::user()->owner && $id !== Auth::user()->household && in_array($id, $households->ids(), true), 403);

        $households->delete($id);
        $this->reset('invitation', 'invited');
        $this->notice = 'Deleted that household, its people and everything it had saved.';
    }

    public function render(People $people, Households $households): View
    {
        $user = Auth::user();

        return view('livewire.members', [
            'user' => $user,
            'people' => $people->in($user->household),
            'others' => $user->owner
                ? collect($households->ids())->reject($user->household)->mapWithKeys(fn (string $id) => [$id => $people->in($id)])->all()
                : [],
        ]);
    }

    /**
     * Someone this user may remove or send a new invitation: another person in
     * the household they organise, or for the owner, any household's organiser.
     */
    private function changeable(People $people, string $id): array
    {
        $user = Auth::user();
        $person = $people->find($id);

        abort_unless($person !== null && $person['id'] !== $user->person && (
            ($user->organiser && $person['household'] === $user->household) || ($user->owner && $person['organiser'])
        ), 403);

        return $person;
    }

    private function start(string $field): void
    {
        $this->reset('invitation', 'invited', 'notice');
        $this->{$field} = trim($this->{$field});
        $this->validate([$field => ['required', 'email', 'max:200']], attributes: [$field => 'email']);
    }

    private function show(string $token, string $email): void
    {
        $this->notice = null;
        $this->invitation = route('join', ['token' => $token]);
        $this->invited = $email;
    }
}
