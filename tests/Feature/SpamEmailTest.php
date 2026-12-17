<?php

namespace Tests\Feature;

use App\Actions\UserActions;
use App\Models\Setting;
use App\Models\User;
use App\Support\SpamEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SpamEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.installed' => true, 'app.license_key' => 'WMX-TESTING-KEY', 'queue.default' => 'sync']);
        Cache::put('lcs_checked_at', now(), 21600);
        Mail::fake();
    }

    public function test_detects_dot_stuffed_gmail_and_disposable_domains(): void
    {
        foreach (['uf.o.yas.eg.u6.2@gmail.com', 'U.F.O.yaseg@GoogleMail.com', 'a.b.c.d@gmail.com', 'x.y.zz@gmail.com',
            'someone@mailinator.com', 'someone@sub.yopmail.com'] as $email) {
            $this->assertNotNull(SpamEmail::reason($email), $email);
        }

        foreach (['john.smith@gmail.com', 'john.a.smith@gmail.com', 'johnsmith+shop@gmail.com', 'first.middle.last@company.com',
            'u.f.o.y@outlook.com', 'jamie@example.test'] as $email) {
            $this->assertNull(SpamEmail::reason($email), $email);
        }
    }

    public function test_canonical_gmail_ignores_dots_tags_and_googlemail(): void
    {
        $this->assertSame('johnsmith@gmail.com', SpamEmail::canonical('John.Smith+promo@googlemail.com'));
        $this->assertSame('a.b@example.com', SpamEmail::canonical('A.B@Example.com'));
    }

    public function test_registration_rejects_spam_email(): void
    {
        User::factory()->create(); // reserved/first-user shortcuts only apply to the first account

        $this->register('uf.o.yas.eg.u6.2@gmail.com')->assertHasErrors('email');
        $this->assertFalse(User::where('email', 'uf.o.yas.eg.u6.2@gmail.com')->exists());

        $this->register('jamie@mailinator.com')->assertHasErrors('email');
    }

    public function test_registration_rejects_second_account_on_same_gmail_inbox(): void
    {
        User::factory()->create(['email' => 'jamietaylor@gmail.com']);

        $this->register('jamie.taylor+alt@gmail.com')->assertHasErrors('email');
    }

    public function test_registration_allows_normal_gmail_and_can_be_disabled(): void
    {
        User::factory()->create();
        $this->register('jamie.taylor@gmail.com')->assertHasNoErrors();

        auth()->logout();
        Setting::put('block_spam_emails', false);
        $this->register('uf.o.yas.eg.u6.2@gmail.com', 'secondcustomer')->assertHasNoErrors();
    }

    public function test_admin_extra_blocked_domains(): void
    {
        User::factory()->create();
        Setting::put('blocked_email_domains', "spammy.example\nother.example");

        $this->register('jamie@spammy.example')->assertHasErrors('email');
        $this->assertNull(SpamEmail::reason('jamie@fine.example'));
    }

    public function test_admin_create_rejects_spam_but_existing_spam_user_stays_editable(): void
    {
        try {
            UserActions::createUserAsAdmin(['first_name' => 'Spam', 'username' => 'spammer', 'email' => 'uf.o.yas.eg.u6.2@gmail.com']);
            $this->fail('spam email was accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
        }

        $user = User::factory()->create(['email' => 'uf.o.yas.eg.u6.2@gmail.com']);
        UserActions::updateUserAsAdmin(['user_id' => $user->id, 'email' => $user->email, 'first_name' => 'Renamed']);
        $this->assertSame('Renamed', $user->fresh()->first_name);
    }

    public function test_admin_users_list_flags_spam_accounts(): void
    {
        $admin = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
        $spammer = User::factory()->create(['email' => 'uf.o.yas.eg.u6.2@gmail.com']);

        $this->actingAs($admin)->withSession(['admin_reauthenticated_at' => now()->toDateTimeString()])
            ->get(route('admin.users.index'))->assertOk()->assertSee('Spam?');

        $this->actingAs($admin)->withSession(['admin_reauthenticated_at' => now()->toDateTimeString()])
            ->get(route('admin.users.edit', $spammer))->assertOk()->assertSee('Possible spam account');
    }

    public function test_authentication_settings_save_spam_options(): void
    {
        $this->actingAs(User::factory()->create(['status' => 'active', 'email_verified_at' => now()]));

        Volt::test('admin_area.default.settings.livewire.authentication')
            ->assertSee('Block Spam Emails')
            ->set('block_spam_emails', false)
            ->set('blocked_email_domains', "Spammy.example, @other.example\nspammy.example")
            ->call('saveChanges')->assertHasNoErrors();

        $this->assertFalse(SpamEmail::enabled());
        $this->assertSame("spammy.example\nother.example", settings('blocked_email_domains'));
    }

    private function register(string $email, string $username = 'newcustomer')
    {
        return Volt::test(client_view_path('auth.livewire.register-form'))
            ->set('first_name', 'Jamie')->set('last_name', 'Taylor')
            ->set('username', $username)->set('email', $email)
            ->set('password', 'securepassword')->set('password_confirmation', 'securepassword')
            ->call('handleRegistration');
    }
}
