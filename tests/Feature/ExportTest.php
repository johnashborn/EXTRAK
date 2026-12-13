<?php

namespace Tests\Feature;

use App\Enums\DocumentKind;
use App\Enums\ServiceState;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\BeneficiarySector;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Document;
use App\Models\Municipality;
use App\Models\Service;
use App\Models\User;
use App\Services\ReportExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    private function campus(string $name): Campus
    {
        return Campus::create(['name' => $name, 'municipality' => $name]);
    }

    private function municipality(string $name = 'Carmen'): Municipality
    {
        return Municipality::create(['psgc_code' => 'M'.++$this->sequence, 'name' => $name, 'latitude' => 9.8, 'longitude' => 124.1]);
    }

    private function barangay(Municipality $municipality, string $name): Barangay
    {
        return Barangay::create(['psgc_code' => 'B'.++$this->sequence, 'municipality_id' => $municipality->id, 'name' => $name, 'latitude' => 9.8, 'longitude' => 124.1]);
    }

    private function published(Campus $campus, array $attributes = []): Service
    {
        return Service::factory()->published()->for($campus)->create($attributes + [
            'start_date' => '2026-02-01',
            'end_date' => '2026-03-01',
            'beneficiaries' => 100,
            'amount_spent' => '1000.00',
        ]);
    }

    private function csv(string $url, ?User $user = null): string
    {
        return $this->actingAs($user ?? User::factory()->president()->create())->get($url)->assertOk()->getContent();
    }

    public function test_consolidated_respects_filters_and_totals(): void
    {
        $bilar = $this->campus('Bilar');
        $calape = $this->campus('Calape');
        $carmen = $this->municipality();
        $one = $this->barangay($carmen, 'Poblacion');
        $two = $this->barangay($carmen, 'Katipunan');
        $training = Category::create(['name' => 'Training']);

        $a = $this->published($bilar, ['title' => 'Sewing class', 'category_id' => $training->id, 'municipality_id' => $carmen->id, 'beneficiaries' => 1234, 'amount_spent' => '2500.50']);
        $b = $this->published($bilar, ['title' => 'Farm visit', 'category_id' => $training->id, 'municipality_id' => $carmen->id, 'beneficiaries' => 2000, 'amount_spent' => null]);
        $a->barangays()->attach([$one->id, $two->id]);
        $b->barangays()->attach([$two->id]);
        $this->published($calape, ['title' => 'Coastal cleanup', 'beneficiaries' => 9999]);
        Service::factory()->for($bilar)->create(['title' => 'Unfinished draft']);

        $this->actingAs(User::factory()->president()->create())
            ->get(route('exports.consolidated', ['campus_id' => $bilar->id]))
            ->assertOk()
            ->assertSee('Sewing class')
            ->assertSee('Farm visit')
            ->assertDontSee('Coastal cleanup')
            ->assertDontSee('Unfinished draft')
            ->assertSee('Bilar Campus')
            ->assertSee('3,234')           // exact, never 3.2K
            ->assertSee('PHP 2,500.50')
            ->assertSee('<td class="n">Not stated</td>', false)      // the missing amount
            ->assertViewHas('report', fn (array $report) => $report['totals'] === ['services' => 2, 'reached' => 3234, 'barangays' => 2, 'spent' => 2500.5]);
    }

    public function test_consolidated_lists_its_coverage_in_words(): void
    {
        $bilar = $this->campus('Bilar');
        $carmen = $this->municipality('Carmen');
        $sector = BeneficiarySector::create(['name' => 'Farmers', 'position' => 1]);
        $training = Category::create(['name' => 'Training']);
        $service = $this->published($bilar, ['title' => 'Soil talk', 'category_id' => $training->id, 'municipality_id' => $carmen->id]);
        $service->sectors()->attach($sector);

        $this->actingAs(User::factory()->president()->create())
            ->get(route('exports.consolidated', [
                'campus_id' => $bilar->id, 'category_id' => $training->id, 'municipality_id' => $carmen->id,
                'sector_id' => $sector->id, 'year' => 2026, 'q' => 'soil',
            ]))
            ->assertOk()
            ->assertSeeInOrder(['Reporting period', '2026', 'Campus', 'Bilar Campus', 'Category', 'Training', 'Municipality', 'Carmen', 'Beneficiary sector', 'Farmers', 'Search', 'soil', 'Date generated']);
    }

    public function test_consolidated_has_campus_summary_only_for_several_campuses(): void
    {
        $this->published($this->campus('Bilar'), ['title' => 'One']);
        $this->published($this->campus('Calape'), ['title' => 'Two']);

        $this->actingAs(User::factory()->president()->create())
            ->get(route('exports.consolidated'))
            ->assertOk()
            ->assertSee('Summary by campus')
            ->assertSee('Summary by category')
            ->assertSee('All campuses');

        $this->get(route('exports.consolidated', ['campus_id' => Campus::where('name', 'Bilar')->value('id')]))
            ->assertDontSee('Summary by campus');
    }

    public function test_consolidated_with_no_matches_says_so_and_csv_is_still_valid(): void
    {
        $president = User::factory()->president()->create();
        $this->actingAs($president)
            ->get(route('exports.consolidated', ['q' => 'nothing like this']))
            ->assertOk()
            ->assertSee('No published services match these filters');

        $csv = $this->csv(route('exports.consolidated.csv', ['q' => 'nothing like this']), $president);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('"Services completed","0"', $csv);
        $this->assertStringContainsString('"Amount spent (PHP)","0.00"', $csv);
    }

    public function test_consolidated_signers(): void
    {
        $bilar = $this->campus('Bilar');
        $calape = $this->campus('Calape');
        $this->published($bilar);
        $this->published($calape);
        $director = User::factory()->campusDirector($bilar)->create(['name' => 'Dr Dolores Director']);
        User::factory()->president()->create(['name' => 'Dr Pablo President']);
        $uploader = User::factory()->extensionDirector($bilar)->create(['name' => 'Ula Uploader']);

        // A campus filter: prepared by the uploader, noted by that campus's director, approved by the president.
        $this->actingAs($uploader)->get(route('exports.consolidated', ['campus_id' => $bilar->id]))
            ->assertSeeInOrder(['Prepared by', 'Ula Uploader', 'Extension Director', 'Noted by', 'Dr Dolores Director', 'Approved by', 'Dr Pablo President']);

        // Several campuses: no Noted by line.
        $this->get(route('exports.consolidated'))
            ->assertSee('Prepared by')->assertDontSee('Noted by')->assertSee('Approved by');

        // A campus with no director shows the role name on the line.
        $this->get(route('exports.consolidated', ['campus_id' => $calape->id]))
            ->assertSee('Noted by')->assertDontSee('Dr Dolores Director')->assertSee('Campus Director');

        // The director generating it is Prepared by, with no Noted by.
        $this->actingAs($director)->get(route('exports.consolidated', ['campus_id' => $bilar->id]))
            ->assertSee('Prepared by')->assertDontSee('Noted by')->assertSee('Approved by');

        // The president generating it appears once, as Approved by.
        $this->actingAs(User::where('name', 'Dr Pablo President')->first())->get(route('exports.consolidated', ['campus_id' => $bilar->id]))
            ->assertDontSee('Prepared by')->assertDontSee('Noted by')->assertSee('Approved by')
            ->assertSee('Dr Pablo President', false);
        $this->assertSame(1, substr_count($this->get(route('exports.consolidated'))->getContent(), 'Dr Pablo President'));
    }

    public function test_role_labels_come_from_config(): void
    {
        config(['extrack.role_labels.president' => 'Head of University']);
        $this->published($this->campus('Bilar'));

        $this->actingAs(User::factory()->extensionDirector(Campus::first())->create())
            ->get(route('exports.consolidated'))
            ->assertSee('Head of University');
    }

    public function test_consolidated_avoids_n_plus_one_queries(): void
    {
        $bilar = $this->campus('Bilar');
        $carmen = $this->municipality();
        $barangay = $this->barangay($carmen, 'Poblacion');
        $category = Category::create(['name' => 'Training']);
        $sector = BeneficiarySector::create(['name' => 'Farmers', 'position' => 1]);
        $president = User::factory()->president()->create();
        $this->actingAs($president);

        $make = function (int $count) use ($bilar, $carmen, $barangay, $category, $sector) {
            for ($i = 0; $i < $count; $i++) {
                $service = $this->published($this->campus('Campus '.++$this->sequence), ['category_id' => $category->id, 'municipality_id' => $carmen->id]);
                $service->barangays()->attach($barangay);
                $service->sectors()->attach($sector);
            }
        };
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('exports.consolidated'))->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $make(2);
        $few = $count();
        $make(8);
        $many = $count();

        $this->assertSame($few, $many, 'The number of queries must not grow with the number of services.');
    }

    public function test_csv_escapes_formula_cells(): void
    {
        $this->published($this->campus('Bilar'), ['title' => '=HYPERLINK("http://evil","click")', 'partners' => '@cmd']);

        $csv = $this->csv(route('exports.consolidated.csv'));

        $this->assertStringContainsString('"\'=HYPERLINK(""http://evil"",""click"")"', $csv);
        $this->assertStringContainsString('"\'@cmd"', $csv);
        $this->assertStringNotContainsString('"=HYPERLINK', $csv);
    }

    public function test_to_csv_escapes_each_dangerous_prefix_and_keeps_numbers(): void
    {
        $csv = app(ReportExport::class)->toCsv([['=a', '+b', '-c', '@d', "\tf", "\rg", 'plain', 5, -3, null]]);

        $this->assertSame("\xEF\xBB\xBF\"'=a\",\"'+b\",\"'-c\",\"'@d\",\"'\tf\",\"'\rg\",\"plain\",\"5\",\"-3\",\"\"", $csv);
        $this->assertSame("\xEF\xBB\xBF\"a\"\r\n\"b\"", app(ReportExport::class)->toCsv([['a'], ['b']]));
    }

    public function test_csv_has_bom_and_peso_amounts(): void
    {
        $bilar = $this->campus('Bilar');
        $this->published($bilar, ['title' => 'Piña festival', 'amount_spent' => '1234.50', 'beneficiaries' => 4321]);
        $this->published($bilar, ['title' => 'No cost visit', 'amount_spent' => null]);

        $response = $this->actingAs(User::factory()->president()->create())->get(route('exports.consolidated.csv'));
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('EXTRACK Consolidated Report All campuses', $response->headers->get('Content-Disposition'));
        $csv = $response->getContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("\r\n", $csv);
        $this->assertStringNotContainsString("\n\n", $csv);
        $this->assertStringContainsString('"Amount spent (PHP)","1234.50"', $csv);
        $this->assertStringContainsString('"Piña festival"', $csv);
        $this->assertStringContainsString('"4321"', $csv);
        // The missing amount is an empty cell, not 0.00.
        $this->assertMatchesRegularExpression('/"No cost visit"[^\r]*,""[^\r]*/', $csv);
    }

    public function test_service_export_denied_for_hidden_draft(): void
    {
        $draft = Service::factory()->for($this->campus('Calape'))->create(['title' => 'Secret draft']);
        $uploader = User::factory()->extensionDirector($this->campus('Bilar'))->create();

        $this->actingAs($uploader)->get(route('exports.service', $draft))->assertNotFound();
        $this->get(route('exports.service.csv', $draft))->assertNotFound();
    }

    public function test_service_export_denied_for_own_campus_draft(): void
    {
        $bilar = $this->campus('Bilar');
        $draft = Service::factory()->for($bilar)->create(['title' => 'My draft']);

        $this->actingAs(User::factory()->extensionDirector($bilar)->create())
            ->get(route('exports.service', $draft))->assertForbidden();
        $this->get(route('exports.service.csv', $draft))->assertForbidden();
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $service = $this->published($this->campus('Bilar'));

        $this->get(route('exports.consolidated'))->assertRedirect(route('login'));
        $this->get(route('exports.consolidated.csv'))->assertRedirect(route('login'));
        $this->get(route('exports.service', $service))->assertRedirect(route('login'));
        $this->get(route('exports.service.csv', $service))->assertRedirect(route('login'));
    }

    public function test_bad_filter_goes_back_to_the_repository(): void
    {
        $this->actingAs(User::factory()->president()->create())
            ->get(route('exports.consolidated', ['campus_id' => 'abc']))
            ->assertRedirect(route('services.index'));
        $this->get(route('exports.consolidated.csv', ['sort' => 'sideways']))
            ->assertRedirect(route('services.index'));
    }

    public function test_service_report_shows_the_record_and_its_signers(): void
    {
        $bilar = $this->campus('Bilar');
        $carmen = $this->municipality();
        $barangay = $this->barangay($carmen, 'Poblacion');
        $sector = BeneficiarySector::create(['name' => 'Farmers', 'position' => 1]);
        $publisher = User::factory()->extensionDirector($bilar)->create(['name' => 'Ula Uploader']);
        User::factory()->campusDirector($bilar)->create(['name' => 'Dr Dolores Director']);
        User::factory()->president()->create(['name' => 'Dr Pablo President']);
        $service = $this->published($bilar, [
            'title' => 'Soil talk', 'code' => 'BIL-2026-001', 'municipality_id' => $carmen->id, 'published_by' => $publisher->id,
            'narrative' => 'We taught composting.', 'partners' => null, 'description' => null,
            'beneficiaries' => 1500, 'amount_spent' => '12000.00',
        ]);
        $service->barangays()->attach($barangay);
        $service->sectors()->attach($sector);

        $this->actingAs(User::factory()->president()->create())
            ->get(route('exports.service', $service))
            ->assertOk()
            ->assertSee('<title>EXTRACK Accomplishment Report BIL-2026-001</title>', false)
            ->assertSee('Soil talk')
            ->assertSee('BIL-2026-001')
            ->assertSee('Poblacion, Carmen')
            ->assertSee('Mar 1, 2026')
            ->assertSee('1,500')
            ->assertSee('PHP 12,000.00')
            ->assertSee('Farmers')
            ->assertSee('None stated')
            ->assertSee('We taught composting.')
            ->assertSee('Sample layout')
            ->assertDontSee('Planned')
            ->assertSeeInOrder(['Prepared by', 'Ula Uploader', 'Extension Director', 'Noted by', 'Dr Dolores Director', 'Approved by', 'Dr Pablo President']);
    }

    public function test_service_report_shows_the_role_when_nobody_holds_it(): void
    {
        $bilar = $this->campus('Bilar');
        $service = $this->published($bilar, ['code' => 'BIL-2026-002', 'amount_spent' => null]);

        $this->actingAs(User::factory()->president()->create())
            ->get(route('exports.service', $service))
            ->assertSee('<dt>Amount spent</dt><dd>Not stated</dd>', false)
            ->assertSee('Campus Director')
            ->assertSee('University President');
    }

    public function test_service_report_caps_photos_at_six_and_does_not_log_views(): void
    {
        $bilar = $this->campus('Bilar');
        $service = $this->published($bilar, ['code' => 'BIL-2026-003']);
        Document::factory()->count(8)->for($service)->create(['kind' => DocumentKind::Photo, 'mime' => 'image/jpeg']);
        $user = User::factory()->president()->create();

        $before = ActivityLog::count();
        $response = $this->actingAs($user)->get(route('exports.service', $service))->assertOk()->assertSee('and 2 more');
        $this->assertSame(6, substr_count($response->getContent(), 'class="rp-photo"'));
        $this->assertSame($before, ActivityLog::count());
    }

    public function test_service_csv(): void
    {
        $bilar = $this->campus('Bilar');
        $service = $this->published($bilar, ['code' => 'BIL-2026-004', 'title' => '+SUM(1)', 'amount_spent' => '10.00', 'description' => null]);

        $response = $this->actingAs(User::factory()->president()->create())->get(route('exports.service.csv', $service));
        $response->assertOk();
        $this->assertStringContainsString('EXTRACK Accomplishment Report BIL-2026-004.csv', $response->headers->get('Content-Disposition'));
        $csv = $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('"\'+SUM(1)"', $csv);
        $this->assertStringContainsString('"Amount spent (PHP)","10.00"', $csv);
    }

    public function test_export_buttons_carry_filters_and_follow_the_policy(): void
    {
        $bilar = $this->campus('Bilar');
        $published = $this->published($bilar, ['title' => 'Public one']);
        $draft = Service::factory()->for($bilar)->create(['title' => 'Draft one']);
        $uploader = User::factory()->extensionDirector($bilar)->create();

        $this->actingAs($uploader)->get(route('services.index', ['campus_id' => $bilar->id, 'sort' => 'title']))
            ->assertSee(e(route('exports.consolidated', ['campus_id' => $bilar->id, 'sort' => 'title'])), false)
            ->assertSee('Export report');

        $this->get(route('services.show', $published))->assertSee(route('exports.service', $published), false);
        $this->get(route('services.show', $draft))->assertDontSee(route('exports.service', $draft), false);
    }

    public function test_service_csv_for_a_bare_record_has_no_empty_labels(): void
    {
        $service = $this->published($this->campus('Bilar'), [
            'code' => 'BIL-2026-009', 'amount_spent' => null, 'beneficiaries' => null, 'description' => null, 'narrative' => null, 'partners' => null,
        ]);

        $csv = $this->csv(route('exports.service.csv', $service));

        $this->assertStringNotContainsString('Not stated', str_replace('"Dates"', '', preg_replace('/^.*"(Dates|Location|Category|Sectors served)".*$/m', '', $csv)));
        $this->assertStringNotContainsString('"Description"', $csv);
        $this->assertStringNotContainsString('"What was done"', $csv);
        $this->assertStringNotContainsString('"Photos"', $csv);
        $this->assertStringContainsString("\r\n\"Amount spent (PHP)\",\"\"\r\n", $csv);
        $this->assertStringContainsString("\"People reached\",\"\"\r\n", $csv);
        $this->assertSame(1, substr_count($csv, 'Amount spent'));
    }

    public function test_consolidated_search_text_is_escaped_in_the_csv(): void
    {
        $this->published($this->campus('Bilar'), ['title' => 'Plain']);

        $csv = $this->csv(route('exports.consolidated.csv', ['q' => '=1+1']));

        $this->assertStringContainsString('"Search","\'=1+1"', $csv);
    }

    public function test_narrative_is_the_outcome_column_and_shows_under_the_service(): void
    {
        $this->published($this->campus('Bilar'), ['title' => 'Soil talk', 'narrative' => 'Forty farmers learned composting.']);
        $president = User::factory()->president()->create();

        $this->actingAs($president)->get(route('exports.consolidated'))->assertSee('Forty farmers learned composting.');
        $csv = $this->csv(route('exports.consolidated.csv'), $president);
        $this->assertStringContainsString('"Outcome"', $csv);
        $this->assertStringContainsString('"Forty farmers learned composting."', $csv);
    }

    public function test_a_director_exporting_another_campus_still_gets_that_campus_noted_by(): void
    {
        $bilar = $this->campus('Bilar');
        $calape = $this->campus('Calape');
        $this->published($calape);
        User::factory()->campusDirector($calape)->create(['name' => 'Calape Director']);
        $bilarDirector = User::factory()->campusDirector($bilar)->create(['name' => 'Bilar Director']);

        $this->actingAs($bilarDirector)->get(route('exports.consolidated', ['campus_id' => $calape->id]))
            ->assertSeeInOrder(['Prepared by', 'Bilar Director', 'Noted by', 'Calape Director']);
    }

    public function test_service_report_does_not_sign_twice(): void
    {
        $bilar = $this->campus('Bilar');
        $person = User::factory()->campusDirector($bilar)->create(['name' => 'Same Person']);
        $service = $this->published($bilar, ['code' => 'BIL-2026-010', 'published_by' => $person->id]);

        $response = $this->actingAs(User::factory()->president()->create())->get(route('exports.service', $service));

        $response->assertSee('Prepared by')->assertDontSee('Noted by');
        $this->assertSame(1, substr_count($response->getContent(), 'Same Person'));
    }

    public function test_inactive_directors_and_presidents_never_sign(): void
    {
        $bilar = $this->campus('Bilar');
        $service = $this->published($bilar, ['code' => 'BIL-2026-011']);
        User::factory()->campusDirector($bilar)->inactive()->create(['name' => 'Gone Director']);
        User::factory()->president()->inactive()->create(['name' => 'Gone President']);
        $uploader = User::factory()->extensionDirector($bilar)->create();

        $this->actingAs($uploader);
        foreach ([route('exports.service', $service), route('exports.consolidated', ['campus_id' => $bilar->id])] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Gone Director')->assertDontSee('Gone President')
                ->assertSee('Campus Director')->assertSee('University President');
        }
        $this->assertStringNotContainsString('Gone', $this->csv(route('exports.service.csv', $service), $uploader));
    }
}
