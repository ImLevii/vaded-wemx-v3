<?php

use Livewire\Volt\Component;

new class extends Component
{
    public $enable_registrations;

    public $require_address;

    public $block_reserved_usernames;

    public $block_spam_emails;

    public $blocked_email_domains;

    public $lastModifiedTimestamps;

    public function mount()
    {
        $this->enable_registrations = (bool) settings('enable_registrations', true);
        $this->require_address = settings('require_address', false) == '1' ? true : false;
        $this->block_reserved_usernames = (bool) settings('block_reserved_usernames', true);
        $this->block_spam_emails = \App\Support\SpamEmail::enabled();
        $this->blocked_email_domains = (string) settings('blocked_email_domains', '');
        $this->lastModifiedTimestamps = \App\Models\Setting::whereIn('key', ['enable_registrations', 'require_address', 'block_reserved_usernames', 'block_spam_emails', 'blocked_email_domains'])->pluck('updated_at', 'key');
    }

    public function saveChanges()
    {
        \App\Models\Setting::actions()->updateApplicationAuthenticationSettingsAsAdmin([
            'enable_registrations' => $this->enable_registrations,
            'require_address' => $this->require_address,
            'block_reserved_usernames' => $this->block_reserved_usernames,
            'block_spam_emails' => (bool) $this->block_spam_emails,
            'blocked_email_domains' => (string) $this->blocked_email_domains,
        ]);
        $this->blocked_email_domains = (string) settings('blocked_email_domains', '');

        $this->dispatch('alert', 'success', 'Settings saved successfully.');
    }

    public function resetToDefault()
    {
        $this->enable_registrations = true;
        $this->require_address = false;
        $this->block_reserved_usernames = true;
        $this->block_spam_emails = true;
        $this->blocked_email_domains = '';

        $this->dispatch('alert', 'success', 'Settings reset to default.');
    }
}

?>

<div>
    <x-admin::settings.page-form title="Authentication">

            <div class="mb-4">
                <h3 class="card-title">Enable Registrations</h3>
                <p class="card-subtitle">
                    Do you want to enable user registrations on your application?
                </p>
                <div class="row g-2">
                    <div class="col-auto">
                        <div class="mb-2">
                            <label class="form-check form-switch form-switch-lg">
                                <input class="form-check-input" type="checkbox" wire:model="enable_registrations" value="1">
                                <span class="form-check-label form-check-label">
                                    Enable
                                </span>
                            </label>
                        </div>
                        <small class="form-hint">
                            Last modified {{ isset($lastModifiedTimestamps['enable_registrations']) ? $lastModifiedTimestamps['enable_registrations']->diffForHumans() : 'Never' }}
                        </small>
                    </div>
                    @error('enable_registrations')
                        <x-admin::form.error :message="$message" />
                    @enderror
                </div>
            </div>

            <div class="mb-4">
                <h3 class="card-title">Require Address</h3>
                <p class="card-subtitle">
                    Do you want to require users to provide their address if its not provided or incomplete?
                </p>
                <div class="row g-2">
                    <div class="col-auto">
                        <div class="mb-2">
                            <label class="form-check form-switch form-switch-lg">
                                <input class="form-check-input" type="checkbox" wire:model="require_address" value="1">
                                <span class="form-check-label form-check-label">
                                    Enable
                                </span>
                            </label>
                        </div>
                        <small class="form-hint">
                            Last modified {{ isset($lastModifiedTimestamps['require_address']) ? $lastModifiedTimestamps['require_address']->diffForHumans() : 'Never' }}
                        </small>
                    </div>
                    @error('require_address')
                        <x-admin::form.error :message="$message" />
                    @enderror
                </div>
            </div>

            <div class="mb-4">
                <h3 class="card-title">Block Reserved Usernames</h3>
                <p class="card-subtitle">
                    Prevent users from registering with usernames listed in the reserved usernames config.
                </p>
                <div class="row g-2">
                    <div class="col-auto">
                        <div class="mb-2">
                            <label class="form-check form-switch form-switch-lg">
                                <input class="form-check-input" type="checkbox" wire:model="block_reserved_usernames" value="1">
                                <span class="form-check-label form-check-label">
                                    Enable
                                </span>
                            </label>
                        </div>
                        <small class="form-hint">
                            Last modified {{ isset($lastModifiedTimestamps['block_reserved_usernames']) ? $lastModifiedTimestamps['block_reserved_usernames']->diffForHumans() : 'Never' }}
                        </small>
                    </div>
                    @error('block_reserved_usernames')
                        <x-admin::form.error :message="$message" />
                    @enderror
                </div>
            </div>

            <div class="mb-4">
                <h3 class="card-title">Block Spam Emails</h3>
                <p class="card-subtitle">
                    Reject throwaway addresses at registration, email changes and admin user creation: disposable inbox providers,
                    dot-stuffed Gmail addresses (e.g. <code>uf.o.yas.eg.u6.2@gmail.com</code>) and a second account on the same Gmail inbox
                    (Gmail ignores dots and <code>+tags</code>).
                </p>
                <div class="row g-2">
                    <div class="col-auto">
                        <div class="mb-2">
                            <label class="form-check form-switch form-switch-lg">
                                <input class="form-check-input" type="checkbox" wire:model="block_spam_emails" value="1">
                                <span class="form-check-label form-check-label">
                                    Enable
                                </span>
                            </label>
                        </div>
                        <small class="form-hint">
                            Last modified {{ isset($lastModifiedTimestamps['block_spam_emails']) ? $lastModifiedTimestamps['block_spam_emails']->diffForHumans() : 'Never' }}
                        </small>
                    </div>
                    @error('block_spam_emails')
                        <x-admin::form.error :message="$message" />
                    @enderror
                </div>
            </div>

            <div class="mb-4">
                <h3 class="card-title">Extra Blocked Email Domains</h3>
                <p class="card-subtitle">
                    One domain per line. Added to the built-in disposable list ({{ count(config('spam-emails.disposable_domains', [])) }} providers); subdomains are blocked too.
                </p>
                <textarea class="form-control font-monospace" rows="5" wire:model="blocked_email_domains" placeholder="spamdomain.com&#10;another-temp-mail.net"></textarea>
                @error('blocked_email_domains')
                    <x-admin::form.error :message="$message" />
                @enderror
            </div>

        <x-slot:footerActions>
                <button type="button" class="btn btn-1 btn-danger" wire:click="resetToDefault" wire:confirm="Are you sure you want to reset metrics to default?">
                    Reset to Default
                </button>
        </x-slot:footerActions>
    </x-admin::settings.page-form>
</div>
