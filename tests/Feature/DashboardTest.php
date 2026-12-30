<?php

namespace Tests\Feature;

use App\Enums\ServiceState;
use App\Models\Campus;
use App\Models\Service;
use App\Models\User;
use App\Services\DashboardStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase, ServiceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReferenceData();
    }

    private function published(Campus $campus, array $overrides = []): Service
    {
        return $this->completeService($campus, ServiceState::Published, $overrides + ['end_date' => '2026-05-10']);
    }

    public function test_totals_count_published_records_in_year_only(): void
    {
        $a = $this->published($this->balilihan, ['beneficiaries' => 40, 'amount_spent' => '1500.50']);
        $a->barangays()->sync([$this->barangay->id]);
        $b = $this->published($this->calape, ['beneficiaries' => 10, 'amount_spent' => null]);
        $b->barangays()->sync([$this->barangay->id, $this->otherBarangay->id]);

        $this->completeService($this->balilihan, ServiceState::Draft, ['end_date' => '2026-05-10', 'beneficiaries' => 999]);
        $this->published($this->balilihan, ['end_date' => '2025-05-10', 'beneficiaries' => 999]);
        $this->published($this->balilihan, ['beneficiaries' => 999])->delete();

        $stats = app(DashboardStats::class)->forYear(2026);

        $this->assertSame(2, $stats['services']);
        $this->assertSame(50, $stats['reached']);
        $this->assertSame(2, $stats['barangays']);
        $this->assertSame(1500.50, $stats['spent']);
        $this->assertSame([1, 1], array_column($stats['by_campus'], 'services'));

        $this->actingAs(User::factory()->president()->create())
            ->get(route('dashboard', ['year' => 2026]))
            ->assertOk()
            ->assertSee('₱1,500.50')
            // The university target leads as the big tile (People reached stays in the campus table); the other three follow.
            ->assertSeeInOrder(['tile is-lead', 'University target', 'Services completed', 'Published, ended in 2026', 'Barangays served', 'Amount spent'], false)
            ->assertSee('Balilihan: 1 service, 40 people reached')
            ->assertSee(e(route('services.index', ['campus_id' => $this->balilihan->id, 'year' => 2026])), false);
    }

    public function test_campus_dashboard_leads_with_services_completed(): void
    {
        $this->published($this->balilihan, ['beneficiaries' => 40]);
        $this->published($this->balilihan, ['beneficiaries' => 10]);

        $this->actingAs(User::factory()->extensionDirector($this->balilihan)->create())
            ->get(route('dashboard', ['year' => 2026]))
            ->assertOk()
            // On a campus the count of finished work leads; the campus target follows as a small tile.
            ->assertSeeInOrder(['tile is-lead', 'Services completed', 'Published, ended in 2026', 'Campus target', 'served', 'Amount spent'], false)
            ->assertDontSee('Across 2 services');
    }

    public function test_campus_dashboard_shows_own_drafts(): void
    {
        $mine = $this->completeService($this->balilihan, ServiceState::Draft, ['title' => 'My unfinished work']);
        $this->completeService($this->calape, ServiceState::Draft, ['title' => 'Other campus draft']);
        $untitled = $this->completeService($this->balilihan, ServiceState::Draft, ['title' => '']);

        $this->actingAs(User::factory()->extensionDirector($this->balilihan)->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Your drafts')
            ->assertSee('My unfinished work')
            ->assertSee('Untitled draft')
            ->assertSee($mine->encoder->name)
            ->assertSee('Add completed service')
            ->assertDontSee('Other campus draft');
    }

    public function test_signed_in_pages_carry_the_campus_gate_drawing(): void
    {
        $this->actingAs(User::factory()->president()->create());

        foreach (['dashboard', 'services.index', 'map.index'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('<div class="shell-art" aria-hidden="true"></div>', false);
        }
    }

    public function test_campus_director_sees_no_add_button(): void
    {
        $this->completeService($this->balilihan, ServiceState::Draft, ['title' => 'Hidden draft']);
        $this->published($this->balilihan, ['title' => 'Public work']);

        $this->actingAs(User::factory()->campusDirector($this->balilihan)->create())
            ->get(route('dashboard', ['year' => 2026]))
            ->assertOk()
            ->assertSee('Public work')
            ->assertDontSee('Your drafts')
            ->assertDontSee('Hidden draft')
            ->assertDontSee('Add completed service');
    }

    public function test_huge_figures_show_compact_with_the_exact_value(): void
    {
        $this->published($this->balilihan, ['beneficiaries' => 123_456_789, 'amount_spent' => '1234566789.05']);

        $this->actingAs(User::factory()->president()->create())
            ->get(route('dashboard', ['year' => 2026]))
            ->assertOk()
            ->assertSee('₱1.23B')
            ->assertSee('₱1,234,566,789.05')
            ->assertSee('123,456,789')
            ->assertSee('title="₱1,234,566,789.05"', false);
    }

    public function test_dashboard_marks_its_figures_for_motion_and_still_prints_the_real_values(): void
    {
        $this->published($this->balilihan, ['beneficiaries' => 1234]);

        $this->actingAs(User::factory()->president()->create())
            ->get(route('dashboard', ['year' => 2026]))
            ->assertOk()
            ->assertSee('data-count>1</span>', false)
            ->assertSee('data-count>Not set</span>', false)
            ->assertSee('data-grow="up" style="height: 100%"', false)
            ->assertSee('data-grow="right" style="width: 100%"', false);
    }

    public function test_president_gets_a_campus_table_with_barangays_and_amount(): void
    {
        $a = $this->published($this->balilihan, ['beneficiaries' => 40, 'amount_spent' => '1500.50']);
        $a->barangays()->sync([$this->barangay->id]);
        $b = $this->published($this->balilihan, ['beneficiaries' => 10, 'amount_spent' => '99.50']);
        $b->barangays()->sync([$this->barangay->id, $this->otherBarangay->id]);

        $rows = collect(app(DashboardStats::class)->forYear(2026)['by_campus'])->keyBy('campus');
        $this->assertSame(['services' => 2, 'reached' => 50, 'barangays' => 2, 'spent' => 1600.0],
            collect($rows['Balilihan'])->only(['services', 'reached', 'barangays', 'spent'])->all());
        $this->assertSame(0, $rows['Calape']['barangays']);

        $this->actingAs(User::factory()->president()->create())->get(route('dashboard', ['year' => 2026]))
            ->assertOk()->assertSee('Campus figures, 2026')->assertSee('₱1,600.00');
    }

    public function test_totals_and_categories_link_to_their_records(): void
    {
        $service = $this->published($this->balilihan);
        $query = ['year' => 2026];

        $this->actingAs(User::factory()->president()->create())->get(route('dashboard', $query))
            ->assertSee('href="'.e(route('services.index', $query)).'" class="tile', false)
            ->assertSee('href="'.e(route('map.index', $query)).'" class="tile', false)
            ->assertSee(e(route('services.index', ['category_id' => $service->category_id] + $query)), false);

        $own = ['campus_id' => $this->balilihan->id] + $query;
        $this->actingAs(User::factory()->campusDirector($this->balilihan)->create())->get(route('dashboard', $query))
            ->assertSee(e(route('services.index', $own)), false)
            ->assertSee(e(route('services.index', ['category_id' => $service->category_id] + $own)), false);
    }

    public function test_campus_user_sees_only_own_campus_figures(): void
    {
        $this->published($this->balilihan, ['beneficiaries' => 40]);
        $this->published($this->calape, ['beneficiaries' => 77]);

        $stats = app(DashboardStats::class)->forYear(2026, $this->balilihan);

        $this->assertSame(1, $stats['services']);
        $this->assertSame(40, $stats['reached']);
    }

    public function test_bad_year_values_fall_back_without_error(): void
    {
        $user = User::factory()->president()->create();

        foreach (['abc', '99999', '-1', '2026.5'] as $bad) {
            $this->actingAs($user)->get(route('dashboard', ['year' => $bad]))->assertOk();
        }
        $this->actingAs($user)->get('/dashboard?year[]=2026')->assertOk();
    }

    public function test_empty_year_reads_sensibly_and_years_list_includes_current(): void
    {
        $this->published($this->balilihan);

        $this->actingAs(User::factory()->president()->create())
            ->get(route('dashboard', ['year' => now()->year + 1]))
            ->assertOk()
            ->assertSee('No published services in '.(now()->year + 1).' yet');

        $years = app(DashboardStats::class)->years();
        $this->assertContains((int) now()->year, $years);
        $this->assertContains(2026, $years);
        $this->assertSame($years, collect($years)->sortDesc()->values()->all());
    }
}
