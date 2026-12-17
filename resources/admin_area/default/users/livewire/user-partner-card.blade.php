<?php

use Livewire\Volt\Component;
use App\Models\User;

/*
 * Partner status: admin dashboard only. Partners are exempt from order suspension/termination
 * (scheduler and manual) and from account suspension. See User::isPartner().
 */
new class extends Component
{
    public $user;

    public $note = '';

    public function mount(User $user)
    {
        $this->user = $user;
        $this->note = (string) ($user->partnerInfo()['note'] ?? '');
    }

    public function setPartner(bool $partner)
    {
        abort_if(!auth()->user()->hasPerm('admin.users.update'), 403);

        $this->resetErrorBag();

        $this->user = User::actions()->setPartnerAsAdmin([
            'user_id' => $this->user->id,
            'partner' => $partner,
            'note' => $partner ? ($this->note ?: null) : null,
        ]);

        if (! $partner) {
            $this->note = '';
        }

        $this->dispatch('alert', 'success', $partner ? 'Partner status saved.' : 'Partner status removed.');
        $this->dispatch('user-updated');
    }
}

?>

<div class="card mb-3 vh-partner-card {{ $user->isPartner() ? 'is-partner' : '' }}">
    <div class="card-header">
        <h3 class="card-title d-flex align-items-center gap-2">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon text-purple"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 3a12 12 0 0 0 8.5 3a12 12 0 0 1 -8.5 15a12 12 0 0 1 -8.5 -15a12 12 0 0 0 8.5 -3" /><path d="M9 12l2 2l4 -4" /></svg>
            Partner
        </h3>
        <div class="card-actions">
            @if($user->isPartner())
                <span class="badge bg-purple text-white">Active</span>
            @else
                <span class="badge bg-secondary-lt">Off</span>
            @endif
        </div>
    </div>
    <div class="card-body">
        <p class="text-secondary mb-3">
            Partner accounts are protected: their orders are never suspended or terminated (by the system for being past due, or manually),
            and the account can't be suspended. Only administrators can change this.
        </p>

        @if($user->isPartner())
            @php($info = $user->partnerInfo())
            <div class="mb-3 small text-secondary">
                Partner since
                <strong>{{ !empty($info['since']) ? \Illuminate\Support\Carbon::parse($info['since'])->format(settings('date_format', 'd M Y H:i')) : 'unknown' }}</strong>
                @if(!empty($info['by']) && ($by = \App\Models\User::find($info['by'])))
                    · set by <strong>{{ $by->username }}</strong>
                @endif
            </div>
        @endif

        <div class="mb-3">
            <x-admin::form.label for="partner_note" label="Note (optional)" />
            <x-admin::form.input type="text" wire:model="note" id="partner_note" name="partner_note" placeholder="e.g. YouTube partner, sponsored server" maxlength="255" />
            @error('note')
                <x-admin::form.error message="{{ $message }}" />
            @enderror
        </div>

        <div class="d-flex justify-content-end gap-2">
            @if($user->isPartner())
                <button type="button" class="btn" wire:click="setPartner(true)">Save note</button>
                <button type="button" class="btn btn-outline-danger" wire:click="setPartner(false)"
                        wire:confirm="Remove Partner status? This user's orders will be suspended and terminated like any customer's when they are past due.">
                    Remove Partner
                </button>
            @else
                <button type="button" class="btn btn-purple" wire:click="setPartner(true)"
                        wire:confirm="Make this user a Partner? Their orders will no longer be suspended or terminated.">
                    Make Partner
                </button>
            @endif
        </div>
    </div>
</div>
