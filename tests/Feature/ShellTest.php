<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_shell_has_header_footer_and_breadcrumbs(): void
    {
        $user = User::factory()->president()->create(['name' => 'Maria Santos']);

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('EXTRACK')
            ->assertSee('Maria Santos')
            ->assertSee($user->role->label())
            ->assertSee('© '.date('Y'), false)
            ->assertSee('Bohol Island State University')
            ->assertSee('Terms and Conditions')
            ->assertSee('href="'.route('terms').'"', false)
            ->assertSee('No other BISU systems yet');
    }

    public function test_breadcrumbs_show_on_nested_pages_and_hide_a_lone_crumb(): void
    {
        $this->actingAs(User::factory()->president()->create());

        $this->get(route('users.create'))->assertOk()
            ->assertSee('aria-label="Breadcrumb"', false)
            ->assertSee('aria-current="page"', false);

        $this->get('/dashboard')->assertOk()->assertDontSee('aria-label="Breadcrumb"', false);
    }

    public function test_sidebar_matches_role(): void
    {
        $campus = Campus::factory()->create();

        $this->actingAs(User::factory()->president()->create())->get('/dashboard')
            ->assertSee('Users')
            ->assertSee('Reference data')
            ->assertSee('Activity log')
            ->assertSee('Settings')
            ->assertDontSee('Add completed service');

        $this->actingAs(User::factory()->extensionDirector($campus)->create())->get('/dashboard')
            ->assertSee('Dashboard')
            ->assertSee('Repository')
            ->assertSee('Map')
            ->assertSee('Add completed service')
            ->assertSee('href="'.route('services.create').'"', false)
            ->assertDontSee('Users')
            ->assertDontSee('Reference data')
            ->assertDontSee('Activity log');

        $this->actingAs(User::factory()->campusDirector($campus)->create())->get('/dashboard')
            ->assertSee('Repository')
            ->assertDontSee('Add completed service')
            ->assertDontSee('Users');
    }

    public function test_notifications_mark_as_read(): void
    {
        $user = User::factory()->president()->create();
        $other = User::factory()->president()->create();
        $this->notify($user, 'Main Campus published Coastal clean-up (MAIN-2026-001).');
        $this->notify($user, 'A second notice.');
        $this->notify($other, 'Not yours.');

        $this->actingAs($user)->get('/dashboard')
            ->assertSee('Main Campus published Coastal clean-up (MAIN-2026-001).')
            ->assertSee('2 unread')
            ->assertSee('Mark all as read')
            ->assertDontSee('Not yours.');

        $this->actingAs($user)->from('/dashboard')
            ->post(route('notifications.read'))
            ->assertRedirect('/dashboard');

        $this->assertSame(0, $user->fresh()->unreadNotifications()->count());
        $this->assertSame(1, $other->fresh()->unreadNotifications()->count());

        $this->actingAs($user)->get('/dashboard')->assertDontSee('2 unread');
    }

    public function test_marking_notifications_needs_sign_in(): void
    {
        $this->post(route('notifications.read'))->assertRedirect('/login');
    }

    public function test_status_flash_shows_as_toast(): void
    {
        $user = User::factory()->president()->create();

        $this->actingAs($user)->withSession(['status' => 'User updated.'])->get('/dashboard')
            ->assertSee('data-toast', false)
            ->assertSee('User updated.');
    }

    public function test_guest_pages_use_the_university_shell_without_the_sidebar(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('EXTRACK')
            ->assertSee('Terms and Conditions')
            ->assertDontSee('Activity log')
            ->assertDontSee('Mark all as read');

        $this->get('/terms')->assertDontSee('blah')->assertSee('Data Privacy Act of 2012')->assertSee('waiting for BISU');
        $this->get('/terms')->assertOk()->assertSee('Terms and Conditions');
    }

    public function test_no_external_font_or_cdn_links(): void
    {
        $user = User::factory()->president()->create();

        $pages = [
            $this->actingAs($user)->get('/dashboard')->getContent(),
            $this->actingAs($user)->get('/users')->getContent(),
        ];
        auth()->logout();
        $pages[] = $this->get('/login')->getContent();

        foreach ($pages as $html) {
            foreach (['fonts.googleapis', 'fonts.gstatic', 'fonts.bunny', 'unpkg', 'cdnjs', 'jsdelivr'] as $host) {
                $this->assertStringNotContainsString($host, $html);
            }
        }
    }

    public function test_notification_links_stay_inside_the_app(): void
    {
        $user = User::factory()->president()->create();
        $appUrl = rtrim(config('app.url'), '/');
        $this->notify($user, 'Script link.', 'javascript:alert(1)');
        $this->notify($user, 'Data link.', 'data:text/html,<script>alert(1)</script>');
        $this->notify($user, 'Protocol-relative link.', '//evil.example/x');
        $this->notify($user, 'Backslash link.', '/\\evil.example/x');
        $this->notify($user, 'Other host.', 'https://evil.example/services/1');
        $this->notify($user, 'Own record.', '/services/1');
        $this->notify($user, 'Own absolute.', $appUrl.'/services/2');

        $html = $this->actingAs($user)->get('/dashboard')->assertOk()
            ->assertSee('Script link.')            // the item still shows, just without a link
            ->assertSee('href="/services/1"', false)
            ->assertSee('href="'.e($appUrl.'/services/2').'"', false)
            ->getContent();

        foreach (['javascript:', 'data:text/html', 'evil.example'] as $bad) {
            $this->assertStringNotContainsString($bad, $html);
        }
    }

    private function notify(User $user, string $message, ?string $url = null): void
    {
        DatabaseNotification::create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\Test',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => array_filter(['message' => $message, 'url' => $url]),
        ]);
    }
}
