<?php

namespace Tests\Feature;

use App\Actions\Scans\AddScanPage;
use App\Models\Department;
use App\Models\ScanSession;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

class PhoneScanTest extends TestCase
{
    use RefreshDatabase;
    use ServiceFixtures;

    private const IN_USE = 'This link is already in use on another phone.';

    private const EXPIRED = 'This link has expired. Make a new QR code on the computer.';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->setUpReferenceData();
    }

    private function director(): User
    {
        return User::factory()->extensionDirector($this->balilihan)->create();
    }

    /** @return array{0: ScanSession, 1: string} the session and its plain token */
    private function scan(?User $user = null, array $attributes = []): array
    {
        $token = Str::random(48);
        $session = ScanSession::factory()->withToken($token)->create(['user_id' => ($user ?? $this->director())->id] + $attributes);

        return [$session, $token];
    }

    private function photo(int $width = 300, int $height = 200, string $name = 'page.jpg'): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 90, 160));
        ob_start();
        imagejpeg($image);
        $bytes = (string) ob_get_clean();

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    private function png(int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($image);

        return UploadedFile::fake()->createWithContent('wide.png', (string) ob_get_clean());
    }

    /** Opens the link as a phone would and returns the cookie it keeps. */
    private function claim(string $token, ScanSession $session): array
    {
        $response = $this->get("/scan/{$token}")->assertOk();
        $cookie = $response->getCookie("scan_device_{$session->id}");
        $this->assertNotNull($cookie);

        return ["scan_device_{$session->id}" => $cookie->getValue()];
    }

    /** The phone's cookies, also on JSON requests. */
    private function phone(array $cookies): static
    {
        return $this->withCookies($cookies)->withCredentials();
    }

    private function addPage(string $token, array $cookies, ?string $pageId = null, ?UploadedFile $photo = null)
    {
        return $this->phone($cookies)->postJson("/scan/{$token}/pages", [
            'photo' => $photo ?? $this->photo(),
            'page_id' => $pageId ?? (string) Str::uuid(),
        ]);
    }

    public function test_uploader_starts_a_scan_and_gets_a_qr_code_and_link(): void
    {
        config(['extrack.scan.phone_url' => 'http://192.168.1.20:8000/']);

        $response = $this->actingAs($this->director())->postJson('/scans')->assertOk();

        $this->assertStringContainsString('<svg', $response->json('qr'));
        $this->assertStringStartsWith('http://192.168.1.20:8000/scan/', $response->json('url'));
        $this->assertFalse($response->json('localhost'));

        $token = Str::after($response->json('url'), '/scan/');
        $this->assertSame(48, strlen($token));
        $this->assertDatabaseMissing('scan_sessions', ['token_hash' => $token]);
        $this->assertDatabaseHas('scan_sessions', ['id' => $response->json('id'), 'token_hash' => hash('sha256', $token)]);
    }

    public function test_the_phone_names_the_kind_of_document_being_scanned(): void
    {
        $director = $this->director();
        $url = $this->actingAs($director)->postJson(route('scans.store'), ['kind' => 'attendance'])->assertOk()->json('url');
        $this->get(str_replace(config('extrack.scan.phone_url'), '', $url))->assertOk()->assertSee('<h1>Attendance sheet</h1>', false);

        $plain = $this->actingAs($director)->postJson(route('scans.store'))->assertOk()->json('url');
        $this->assertStringNotContainsString('?', $plain);
        $this->get(str_replace(config('extrack.scan.phone_url'), '', $plain).'?for=nonsense')->assertOk()->assertSee('<h1>Accomplishment report</h1>', false);

        $this->actingAs($director)->postJson(route('scans.store'), ['kind' => 'photo'])->assertUnprocessable();
    }

    public function test_localhost_address_is_flagged(): void
    {
        config(['extrack.scan.phone_url' => 'http://localhost:8000']);

        $this->actingAs($this->director())->postJson('/scans')->assertOk()->assertJson(['localhost' => true]);
    }

    public function test_campus_director_cannot_start_a_scan(): void
    {
        $user = User::factory()->campusDirector($this->balilihan)->create();

        $this->actingAs($user)->postJson('/scans')->assertForbidden();
    }

    public function test_department_uploader_cannot_start_a_scan_for_another_departments_record(): void
    {
        $mine = Department::create(['campus_id' => $this->balilihan->id, 'code' => 'MINE', 'name' => 'Mine']);
        $theirs = Department::create(['campus_id' => $this->balilihan->id, 'code' => 'THEIRS', 'name' => 'Theirs']);
        $user = User::factory()->departmentUploader($mine)->create();
        $service = Service::factory()->for($this->balilihan)->create(['department_id' => $theirs->id]);

        $this->actingAs($user)->postJson('/scans', ['service_id' => $service->id])->assertForbidden();
    }

    public function test_uploader_can_start_a_scan_for_a_record_they_can_edit(): void
    {
        $user = $this->director();
        $service = Service::factory()->for($this->balilihan)->create();

        $this->actingAs($user)->postJson('/scans', ['service_id' => $service->id])->assertOk();
        $this->assertDatabaseHas('scan_sessions', ['user_id' => $user->id, 'service_id' => $service->id]);
    }

    public function test_first_phone_claims_the_link_and_a_second_device_is_refused(): void
    {
        [$session, $token] = $this->scan();

        $this->get("/scan/{$token}")->assertOk()->assertSee('Take a photo of page 1');
        $this->assertNotNull($session->fresh()->claimed_at);

        $this->get("/scan/{$token}")->assertStatus(409)->assertSee(self::IN_USE);
        $this->postJson("/scan/{$token}/pages", ['photo' => $this->photo(), 'page_id' => (string) Str::uuid()])->assertStatus(409);
    }

    public function test_unknown_token_is_a_404(): void
    {
        $this->get('/scan/'.Str::random(48))->assertNotFound();
    }

    public function test_link_not_opened_within_15_minutes_expires(): void
    {
        [, $token] = $this->scan();

        $this->travel(16)->minutes();

        $this->get("/scan/{$token}")->assertStatus(409)->assertSee(self::EXPIRED);
    }

    public function test_phone_stops_sending_pages_an_hour_after_claiming(): void
    {
        [$session, $token] = $this->scan();
        $cookies = $this->claim($token, $session);

        $this->travel(61)->minutes();

        $this->addPage($token, $cookies)->assertStatus(409);
    }

    public function test_phone_adds_pages_and_status_counts_them(): void
    {
        $user = $this->director();
        [$session, $token] = $this->scan($user);

        $this->actingAs($user)->getJson("/scans/{$session->id}")->assertOk()->assertJson(['state' => 'waiting', 'pages' => 0]);

        $cookies = $this->claim($token, $session);
        $this->addPage($token, $cookies)->assertOk();
        $this->addPage($token, $cookies)->assertOk();

        $this->actingAs($user)->getJson("/scans/{$session->id}")->assertOk()->assertJson(['state' => 'connected', 'pages' => 2]);
        $this->assertCount(2, Storage::disk('local')->files($session->directory()));
    }

    public function test_repeated_page_id_does_not_add_a_second_page(): void
    {
        [$session, $token] = $this->scan();
        $cookies = $this->claim($token, $session);
        $pageId = (string) Str::uuid();

        $this->addPage($token, $cookies, $pageId)->assertOk();
        $this->addPage($token, $cookies, $pageId)->assertOk();

        $this->assertSame(1, $session->fresh()->pageCount());
        $this->assertCount(1, Storage::disk('local')->files($session->directory()));
    }

    public function test_non_image_upload_is_refused_with_a_clear_message(): void
    {
        [$session, $token] = $this->scan();
        $cookies = $this->claim($token, $session);
        $notPhoto = UploadedFile::fake()->createWithContent('scan.jpg', 'this is not an image at all');

        $this->addPage($token, $cookies, null, $notPhoto)
            ->assertStatus(422)
            ->assertJsonPath('errors.photo.0', 'That file is not a photo.');

        $this->assertSame(0, $session->fresh()->pageCount());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_page_limit_is_30(): void
    {
        [$session, $token] = $this->scan();
        $cookies = $this->claim($token, $session);
        $limit = config('extrack.scan.max_pages');
        $this->assertSame(30, $limit);

        $session->update(['pages' => array_map(fn ($i) => ['page_id' => (string) Str::uuid(), 'file' => "p{$i}.jpg"], range(1, $limit))]);

        $this->addPage($token, $cookies)->assertStatus(422)->assertJsonValidationErrors('photo');
        $this->assertSame($limit, $session->fresh()->pageCount());
    }

    public function test_phone_removes_a_page(): void
    {
        [$session, $token] = $this->scan();
        $cookies = $this->claim($token, $session);
        $first = (string) Str::uuid();
        $second = (string) Str::uuid();
        $this->addPage($token, $cookies, $first)->assertOk();
        $this->addPage($token, $cookies, $second)->assertOk();

        $this->phone($cookies)->deleteJson("/scan/{$token}/pages/{$second}")->assertOk();

        $session->refresh();
        $this->assertSame(1, $session->pageCount());
        $this->assertSame($first, $session->pages[0]['page_id']);
        $this->assertCount(1, Storage::disk('local')->files($session->directory()));
    }

    public function test_finish_stops_further_pages(): void
    {
        $user = $this->director();
        [$session, $token] = $this->scan($user);
        $cookies = $this->claim($token, $session);
        $this->addPage($token, $cookies)->assertOk();

        $this->phone($cookies)->postJson("/scan/{$token}/finish")->assertOk();

        $this->addPage($token, $cookies)->assertStatus(409);
        $this->phone($cookies)->get("/scan/{$token}")->assertOk()->assertSee('Sent. You can put your phone away.');
        $this->actingAs($user)->getJson("/scans/{$session->id}")->assertJson(['state' => 'finished', 'pages' => 1]);
    }

    public function test_cancel_expires_the_link_and_deletes_pages(): void
    {
        $user = $this->director();
        [$session, $token] = $this->scan($user);
        $cookies = $this->claim($token, $session);
        $this->addPage($token, $cookies)->assertOk();

        $this->actingAs($user)->deleteJson("/scans/{$session->id}")->assertOk();

        $this->assertSame('cancelled', $session->fresh()->status);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->phone($cookies)->get("/scan/{$token}")->assertStatus(409)->assertSee(self::EXPIRED);
        $this->addPage($token, $cookies)->assertStatus(409);
    }

    public function test_status_is_hidden_from_other_users(): void
    {
        [$session] = $this->scan();
        $other = User::factory()->extensionDirector($this->calape)->create();

        $this->actingAs($other)->getJson("/scans/{$session->id}")->assertNotFound();
        $this->actingAs($other)->deleteJson("/scans/{$session->id}")->assertNotFound();
    }

    public function test_consumed_link_says_it_was_saved(): void
    {
        [$session, $token] = $this->scan(null, ['status' => 'consumed', 'consumed_at' => now()]);

        $this->get("/scan/{$token}")->assertStatus(409)->assertSee('This scan has been saved to the record.');
    }

    public function test_form_may_use_only_own_open_or_finished_sessions_with_pages(): void
    {
        $user = $this->director();
        $page = [['page_id' => (string) Str::uuid(), 'file' => 'a.jpg']];
        [$session] = $this->scan($user, ['pages' => $page]);

        $this->assertTrue($session->isUsableByForm($user, null));
        $this->assertFalse($session->isUsableByForm(User::factory()->extensionDirector($this->calape)->create(), null));
        $this->assertFalse($session->isUsableByForm($user, Service::factory()->for($this->balilihan)->create()));
        $this->assertFalse(ScanSession::factory()->create(['user_id' => $user->id])->isUsableByForm($user, null));

        $this->travel(25)->hours();
        $this->assertFalse($session->fresh()->isUsableByForm($user, null));
    }

    public function test_prune_removes_old_sessions_and_their_files(): void
    {
        [$old] = $this->scan(null, ['pages' => [['page_id' => 'x', 'file' => 'a.jpg']]]);
        Storage::disk('local')->put($old->directory().'/a.jpg', 'x');
        $old->forceFill(['created_at' => now()->subHours(25)])->save();

        [$fresh] = $this->scan(null, ['pages' => [['page_id' => 'y', 'file' => 'b.jpg']]]);
        Storage::disk('local')->put($fresh->directory().'/b.jpg', 'y');

        [$cancelled] = $this->scan(null, ['status' => 'cancelled']);
        Storage::disk('local')->put($cancelled->directory().'/c.jpg', 'z');

        Storage::disk('local')->put('scans/9999/orphan.jpg', 'o');

        $this->artisan('extrack:prune-scans')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($fresh);
        $this->assertModelExists($cancelled);
        $this->assertSame([$fresh->directory().'/b.jpg'], Storage::disk('local')->allFiles());
    }

    public function test_pages_are_normalised_to_jpeg_within_2400_px(): void
    {
        [$session, $token] = $this->scan();
        $cookies = $this->claim($token, $session);

        $this->addPage($token, $cookies, null, $this->png(3000, 1000))->assertOk();

        $file = $session->fresh()->pages[0]['file'];
        $bytes = Storage::disk('local')->get($session->directory().'/'.$file);
        $info = getimagesizefromstring($bytes);
        $this->assertSame(IMAGETYPE_JPEG, $info[2]);
        $this->assertSame([2400, 800], [$info[0], $info[1]]);
    }

    public function test_a_scan_of_the_most_pages_allowed_fits_the_file_limit_even_when_they_are_heavy(): void
    {
        [$session, $token] = $this->scan();
        $cookies = $this->claim($token, $session);

        // Fine texture from edge to edge: heavier than a page full of handwriting.
        $small = imagecreatetruecolor(340, 480);
        mt_srand(7);
        for ($y = 0; $y < 480; $y++) {
            for ($x = 0; $x < 340; $x++) {
                $grey = 255 - mt_rand(0, 90);
                imagesetpixel($small, $x, $y, imagecolorallocate($small, $grey, $grey, $grey));
            }
        }
        $page = imagecreatetruecolor(1700, 2400);
        imagecopyresampled($page, $small, 0, 0, 0, 0, 1700, 2400, 340, 480);
        ob_start();
        imagejpeg($page, null, 90);
        $photo = UploadedFile::fake()->createWithContent('page.jpg', (string) ob_get_clean());

        $this->addPage($token, $cookies, null, $photo)->assertOk();

        $stored = Storage::disk('local')->size($session->directory().'/'.$session->fresh()->pages[0]['file']);
        $this->assertLessThan(config('extrack.files.max_mb') * 1024 * 1024 / config('extrack.scan.max_pages'), $stored);
    }

    public function test_status_stays_finished_after_the_phone_hour_while_pages_are_usable(): void
    {
        $user = $this->director();
        [$session, $token] = $this->scan($user);
        $cookies = $this->claim($token, $session);
        $this->addPage($token, $cookies)->assertOk();

        $this->travel(61)->minutes();
        $this->actingAs($user)->getJson("/scans/{$session->id}")->assertJson(['state' => 'finished', 'pages' => 1]);

        $this->travel(25)->hours();
        $this->actingAs($user)->getJson("/scans/{$session->id}")->assertJson(['state' => 'expired']);
    }

    public function test_unclaimed_session_past_15_minutes_without_pages_is_expired(): void
    {
        $user = $this->director();
        [$session] = $this->scan($user);

        $this->travel(16)->minutes();

        $this->actingAs($user)->getJson("/scans/{$session->id}")->assertJson(['state' => 'expired']);
    }

    public function test_huge_image_is_refused_before_decoding(): void
    {
        [$session, $token] = $this->scan();
        $cookies = $this->claim($token, $session);
        $ihdr = pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0);
        $png = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr));

        $this->addPage($token, $cookies, null, UploadedFile::fake()->createWithContent('huge.png', $png))
            ->assertStatus(422)
            ->assertJsonPath('errors.photo.0', 'That file is not a photo.');
    }

    public function test_page_cannot_land_in_a_session_cancelled_meanwhile(): void
    {
        [$session] = $this->scan();
        $stale = ScanSession::find($session->id);
        $session->update(['status' => 'cancelled']);

        $this->expectException(ValidationException::class);

        app(AddScanPage::class)->handle($stale, $this->photo(), (string) Str::uuid());
    }

    public function test_cancelling_a_consumed_scan_leaves_it_consumed(): void
    {
        $user = $this->director();
        [$session] = $this->scan($user, ['status' => 'consumed', 'consumed_at' => now()]);

        $this->actingAs($user)->deleteJson("/scans/{$session->id}")->assertOk()->assertJson(['state' => 'consumed']);
        $this->assertSame('consumed', $session->fresh()->status);
    }

    public function test_finish_saves_the_pages_the_phone_shows_in_its_order(): void
    {
        [$session, $token] = $this->scan();
        $cookies = $this->claim($token, $session);
        [$one, $two, $three, $removed] = [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid()];

        // Page 2 failed at first and arrived after page 3; the phone never heard that `removed` got through.
        foreach ([$one, $removed, $three, $two] as $id) {
            $this->addPage($token, $cookies, $id)->assertOk();
        }
        $this->phone($cookies)->postJson("/scan/{$token}/finish", ['page_ids' => [$one, $two, $three]])->assertOk()->assertJson(['pages' => 3]);

        $this->assertSame([$one, $two, $three], array_column($session->refresh()->pages, 'page_id'));
    }

    public function test_finish_is_refused_when_a_page_the_phone_shows_never_arrived(): void
    {
        [$session, $token] = $this->scan();
        $cookies = $this->claim($token, $session);
        $this->addPage($token, $cookies, $here = (string) Str::uuid())->assertOk();

        $this->phone($cookies)->postJson("/scan/{$token}/finish", ['page_ids' => [$here, (string) Str::uuid()]])
            ->assertUnprocessable()->assertJsonValidationErrors(['photo' => 'Page 2 did not arrive.']);
        $this->assertSame(ScanSession::OPEN, $session->refresh()->status);
    }

    public function test_pages_keep_the_phones_order_even_before_finishing(): void
    {
        [$session, $token] = $this->scan();
        $cookies = $this->claim($token, $session);
        [$one, $two] = [(string) Str::uuid(), (string) Str::uuid()];

        $this->addPage($token, $cookies, $two)->assertOk();
        $this->phone($cookies)->postJson("/scan/{$token}/pages", ['photo' => $this->photo(), 'page_id' => $one, 'page_ids' => [$one, $two]])->assertOk();

        $this->assertSame([$one, $two], array_column($session->refresh()->pages, 'page_id'));
    }

    public function test_starting_scans_is_limited(): void
    {
        $this->actingAs($this->director());
        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/scans')->assertOk();
        }
        $this->postJson('/scans')->assertTooManyRequests();
    }
}
