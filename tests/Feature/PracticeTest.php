<?php

namespace Tests\Feature;

use App\Models\Engagement;
use App\Models\Firm;
use App\Models\Grade;
use App\Models\Phase;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Support\Brand;
use App\Support\Performance;
use App\Support\Tenant;
use App\Support\Week;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PracticeTest extends TestCase
{
    use RefreshDatabase;

    private function save($f, $user, array $hours = [4, 4], ?Week $week = null)
    {
        return $this->actingAs($user)->putJson('/time', $this->week([$this->line($f->phase->id, $hours)], $week));
    }

    // ---- Firms are kept apart

    public function test_no_firm_means_no_records(): void
    {
        $this->firm('Alpha');
        $this->assertSame(0, Engagement::count());
    }

    public function test_one_firm_cannot_reach_another_firms_records(): void
    {
        [$a, $b] = [$this->firm('Alpha'), $this->firm('Beta')];
        $this->save($b, $b->staff)->assertOk();
        $this->post('/time/submit', ['week' => Week::current()->key()]);
        $sheet = Tenant::as($b->firm, fn () => Timesheet::first());

        $this->actingAs($a->partner);
        foreach (["/engagements/{$b->e->id}", "/engagements/{$b->e->id}/edit", "/clients/{$b->client->id}/edit", "/people/{$b->staff->id}/edit", "/approvals/{$sheet->id}"] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post("/approvals/{$sheet->id}", ['decision' => 'approved'])->assertNotFound();
        $this->post("/people/{$b->staff->id}/link")->assertNotFound();
        foreach (['/', '/engagements', '/clients', '/people', '/reports', '/reports?report=people', '/reports?report=time', '/activity', '/approvals'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Beta client')->assertDontSee('beta.example');
        }
        $this->putJson('/time', $this->week([$this->line($b->phase->id, [1])]))->assertUnprocessable();
    }

    public function test_another_firms_ids_are_refused_in_forms(): void
    {
        [$a, $b] = [$this->firm('Alpha'), $this->firm('Beta')];
        $form = ['client_id' => $b->client->id, 'service_line_id' => $b->e->service_line_id, 'name' => 'X', 'partner_id' => $b->partner->id, 'manager_id' => $b->manager->id, 'due_on' => '2027-01-31', 'fee' => 1, 'stage' => 'planning', 'team' => [$b->staff->id], 'phases' => [['name' => 'A', 'budget_hours' => 1]]];
        $this->actingAs($a->partner)->post('/engagements', $form)->assertSessionHasErrors(['client_id', 'service_line_id', 'partner_id', 'manager_id', 'team.0']);
        // Naming another firm's phase makes a new phase here and leaves theirs alone.
        $mine = [...$form, 'client_id' => $a->client->id, 'service_line_id' => $a->e->service_line_id, 'partner_id' => $a->partner->id, 'manager_id' => $a->manager->id, 'team' => [$a->staff->id], 'phases' => [['id' => $b->phase->id, 'name' => 'Taken', 'budget_hours' => 9]]];
        $this->put("/engagements/{$a->e->id}", $mine)->assertSessionHasNoErrors();
        $this->assertSame('Work', Tenant::as($b->firm, fn () => $b->phase->fresh()->name));
    }

    // ---- Roles

    public function test_staff_cannot_open_management_pages_or_see_money(): void
    {
        $f = $this->firm('Alpha');
        $this->actingAs($f->staff);
        foreach (['/approvals', '/clients', '/reports', '/people', '/settings', '/activity', '/engagements/new', "/engagements/{$f->e->id}/edit"] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get("/engagements/{$f->e->id}")->assertOk()->assertDontSee('Fee')->assertDontSee('100,000')->assertDontSee('Forecast margin')->assertDontSee('recovery');
        $this->actingAs($f->other)->get("/engagements/{$f->e->id}")->assertForbidden();
    }

    public function test_managers_see_fees_but_never_costs_or_firm_settings(): void
    {
        $f = $this->firm('Alpha');
        $this->actingAs($f->manager)->get("/engagements/{$f->e->id}")->assertOk()->assertSee('100,000')->assertDontSee('Forecast margin');
        $this->get('/reports')->assertOk()->assertDontSee('Margin');
        foreach (['/people', '/settings', '/activity'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_managers_cannot_run_someone_elses_engagement(): void
    {
        $f = $this->firm('Alpha');
        Tenant::as($f->firm, fn () => $f->e->update(['manager_id' => $f->partner->id]));
        $this->actingAs($f->manager)->get("/engagements/{$f->e->id}/edit")->assertForbidden();
        $this->post("/engagements/{$f->e->id}/progress", ['progress' => [$f->phase->id => 50], 'stage' => 'review'])->assertForbidden();
    }

    // ---- Time

    public function test_time_is_saved_twice_without_duplicates_and_keeps_the_rate(): void
    {
        $f = $this->firm('Alpha');
        $this->save($f, $f->staff, [8, 7.5])->assertOk()->assertJson(['total' => 15.5]);
        $this->save($f, $f->staff, [8, 0, 1.25])->assertOk()->assertJson(['total' => 9.25]);
        Tenant::as($f->firm, function () {
            $this->assertSame(1, Timesheet::count());
            $this->assertSame(2, TimeEntry::count());
            Grade::where('name', 'Associate')->update(['charge_rate' => 9999]);
            $this->assertEquals(2400, TimeEntry::value('charge_rate'));
        });
    }

    public function test_impossible_time_is_refused(): void
    {
        $f = $this->firm('Alpha');
        $this->save($f, $f->staff, [25])->assertUnprocessable();
        $this->save($f, $f->staff, [-1])->assertUnprocessable();
        $this->save($f, $f->staff, [1.1])->assertUnprocessable();
        $two = $this->week([$this->line($f->phase->id, [13]), $this->line(null, [12], 'admin')]);
        $this->putJson('/time', $two)->assertUnprocessable();
        $twice = $this->week([$this->line($f->phase->id, [1]), $this->line($f->phase->id, [2])]);
        $this->putJson('/time', $twice)->assertUnprocessable();
        $this->save($f, $f->other)->assertUnprocessable();
    }

    public function test_submitted_time_is_locked_until_sent_back(): void
    {
        $f = $this->firm('Alpha');
        $week = ['week' => Week::current()->key()];
        $this->actingAs($f->staff)->post('/time/submit', $week)->assertSessionHasErrors();
        $this->save($f, $f->staff)->assertOk();
        $this->post('/time/submit', $week)->assertSessionHasNoErrors();
        $this->save($f, $f->staff, [1])->assertUnprocessable();
        $sheet = Tenant::as($f->firm, fn () => Timesheet::first());

        $this->actingAs($f->manager)->post("/approvals/{$sheet->id}", ['decision' => 'returned'])->assertSessionHasErrors('review_note');
        $this->post("/approvals/{$sheet->id}", ['decision' => 'returned', 'review_note' => 'Tuesday is wrong'])->assertSessionHasNoErrors();
        $this->actingAs($f->staff)->get('/time')->assertSee('Tuesday is wrong');
        $this->save($f, $f->staff, [1])->assertOk();
        $this->post('/time/submit', $week);
        $this->actingAs($f->manager)->post("/approvals/{$sheet->id}", ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->post("/approvals/{$sheet->id}", ['decision' => 'returned', 'review_note' => 'x'])->assertSessionHasErrors();
        $this->actingAs($f->partner)->post("/approvals/{$sheet->id}", ['decision' => 'returned', 'review_note' => 'Reopened'])->assertSessionHasNoErrors();
    }

    public function test_managers_approve_only_their_own_team_and_never_themselves(): void
    {
        $f = $this->firm('Alpha');
        $this->save($f, $f->manager)->assertOk();
        $this->post('/time/submit', ['week' => Week::current()->key()]);
        $own = Tenant::as($f->firm, fn () => Timesheet::first());
        $this->post("/approvals/{$own->id}", ['decision' => 'approved'])->assertForbidden();

        $this->actingAs($f->other)->putJson('/time', $this->week([$this->line(null, [3], 'training')]))->assertOk();
        $this->post('/time/submit', ['week' => Week::current()->key()]);
        $theirs = Tenant::as($f->firm, fn () => Timesheet::where('user_id', $f->other->id)->first());
        $this->actingAs($f->manager)->get("/approvals/{$theirs->id}")->assertForbidden();
        $this->actingAs($f->partner)->post("/approvals/{$theirs->id}", ['decision' => 'approved'])->assertSessionHasNoErrors();
    }

    public function test_a_finished_engagement_takes_no_new_time(): void
    {
        $f = $this->firm('Alpha');
        Tenant::as($f->firm, fn () => $f->e->update(['stage' => 'complete']));
        $this->save($f, $f->staff)->assertUnprocessable();
    }

    public function test_a_phase_with_time_on_it_cannot_be_removed(): void
    {
        $f = $this->firm('Alpha');
        $this->save($f, $f->staff)->assertOk();
        $form = ['client_id' => $f->client->id, 'service_line_id' => $f->e->service_line_id, 'name' => 'Changed', 'partner_id' => $f->partner->id, 'manager_id' => $f->manager->id, 'due_on' => '2027-01-31', 'fee' => 1, 'stage' => 'planning', 'team' => [$f->staff->id], 'phases' => [['name' => 'New', 'budget_hours' => 1]]];
        $this->actingAs($f->partner)->put("/engagements/{$f->e->id}", $form)->assertSessionHasErrors('phases');
        Tenant::as($f->firm, function () use ($f) {
            $this->assertSame('Audit', $f->e->fresh()->name);
            $this->assertSame(1, Phase::count());
        });
    }

    // ---- The forecast

    public function test_forecast_comes_from_work_done(): void
    {
        $f = $this->firm('Alpha');
        $this->save($f, $f->staff, [8, 4]);
        $see = fn () => Tenant::as($f->firm, fn () => Performance::of($f->e->fresh()));
        // 12 of 20 hours used and no progress given: expect the budget.
        $this->assertEquals([20.0, 'watch'], [$see()->forecast, $see()->health]);
        // Only 40% done after 12 hours: heading for 30, which is 10 over.
        $this->actingAs($f->manager)->post("/engagements/{$f->e->id}/progress", ['progress' => [$f->phase->id => 40], 'stage' => 'fieldwork']);
        $p = $see();
        $this->assertEqualsWithDelta(30, $p->forecast, .001);
        $this->assertSame(['over', 'Heading for 10 hours over budget'], [$p->health, $p->reason]);
        // All 30 hours at an associate's 2,400 are worth 72,000 against a 100,000 fee, and cost 850 each.
        $this->assertEqualsWithDelta(100000 / 72000, $p->recovery, .0001);
        $this->assertEqualsWithDelta(1 - 30 * 850 / 100000, $p->margin, .0001);
        $this->post("/engagements/{$f->e->id}/progress", ['progress' => [$f->phase->id => 100], 'stage' => 'fieldwork']);
        $this->assertEquals([12.0, 'on_track'], [$see()->forecast, $see()->health]);
    }

    // ---- Accounts

    public function test_deactivated_people_cannot_sign_in_or_stay_signed_in(): void
    {
        $f = $this->firm('Alpha');
        $login = ['email' => $f->staff->email, 'password' => 'correct-horse-9'];
        $this->post('/login', $login)->assertRedirect('/');
        $this->get('/')->assertOk();
        $f->staff->update(['active' => false]);
        auth()->forgetGuards();
        $this->get('/')->assertRedirect('/login');
        $this->post('/login', $login)->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_password_links_work_once(): void
    {
        $f = $this->firm('Alpha');
        $link = $this->actingAs($f->partner)->post("/people/{$f->staff->id}/link")->assertRedirect()->getSession()->get('link');
        auth()->logout();
        $this->get($link)->assertOk();
        $path = strtok($link, '?');
        $new = ['email' => $f->staff->email, 'password' => 'a-new-secret-77', 'password_confirmation' => 'a-new-secret-77'];
        $this->post($path, [...$new, 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post($path, $new)->assertRedirect('/');
        $this->assertAuthenticatedAs($f->staff);
        auth()->logout();
        $this->post($path, $new)->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    public function test_the_last_partner_cannot_be_removed(): void
    {
        $f = $this->firm('Alpha');
        $row = ['name' => 'Pat', 'email' => $f->partner->email, 'role' => 'staff', 'grade_id' => $f->partner->grade_id, 'weekly_hours' => 40, 'active' => 1];
        $this->actingAs($f->partner)->put("/people/{$f->partner->id}", $row)->assertSessionHasErrors('role');
    }

    public function test_guessing_passwords_is_slowed_down(): void
    {
        $this->firm('Alpha');
        foreach (range(1, 5) as $i) {
            $this->post('/login', ['email' => 'staff@alpha.example', 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'staff@alpha.example', 'password' => 'wrong'])->assertTooManyRequests();
    }

    // ---- Brand, settings and reports

    public function test_text_is_readable_on_any_brand_colour(): void
    {
        foreach (['#FFFFFF', '#000000', '#FFD84D', '#0B4F5C', '#7A1F3D', '#808080', '#00FF66', '#FF6600'] as $hex) {
            $c = Brand::colors($hex);
            $this->assertGreaterThanOrEqual(4.5, Brand::contrast($c['accent'], $c['on']), "$hex button");
            $this->assertGreaterThanOrEqual(4.5, Brand::contrast($c['text'], '#FFFFFF'), "$hex link");
            $this->assertGreaterThanOrEqual(4.5, Brand::contrast($c['dark_text'], '#16262C'), "$hex dark link");
        }
    }

    public function test_a_firm_can_change_its_brand_and_only_with_safe_files(): void
    {
        Storage::fake();
        $f = $this->firm('Alpha');
        $this->actingAs($f->partner)->put('/settings/brand', ['name' => 'Alpha LLP', 'color' => '#7a1f3d', 'logo' => UploadedFile::fake()->create('x.svg', 2, 'image/svg+xml')])->assertSessionHasErrors('logo');
        $this->put('/settings/brand', ['name' => 'Alpha LLP', 'color' => 'red;}body{'])->assertSessionHasErrors('color');
        $this->put('/settings/brand', ['name' => 'Alpha LLP', 'color' => '#7a1f3d', 'logo' => UploadedFile::fake()->image('logo.png', 200, 50)])->assertSessionHasNoErrors();
        $this->get('/brand/alpha/logo')->assertOk();
        auth()->logout();
        $this->get('/f/alpha')->assertOk()->assertSee('Alpha LLP')->assertSee('#7A1F3D');
        $this->assertSame('#0B4F5C', $this->firm('Beta')->firm->fresh()->color);
    }

    public function test_service_phases_must_add_up(): void
    {
        $f = $this->firm('Alpha');
        $this->actingAs($f->partner)->put('/settings/services', ['services' => [['name' => 'Due diligence', 'phases' => "Plan 20\nWork 70"]]])->assertSessionHasErrors('services');
        $this->put('/settings/services', ['services' => [['name' => 'Due diligence', 'phases' => "Plan 20\nWork: 80%"]]])->assertSessionHasNoErrors();
    }

    public function test_reports_download_and_formulas_stay_text(): void
    {
        $f = $this->firm('Alpha');
        $line = [...$this->line($f->phase->id, [2]), 'note' => '=HYPERLINK("http://bad.example")'];
        $this->actingAs($f->staff)->putJson('/time', $this->week([$line]))->assertOk();
        $q = '?from='.today()->subDays(7)->format('Y-m-d').'&to='.today()->addDays(7)->format('Y-m-d');
        foreach (['engagements', 'people', 'time'] as $r) {
            $pdf = $this->actingAs($f->partner)->get("/reports/$r/pdf$q")->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
            $path = tempnam(sys_get_temp_dir(), 'x');
            file_put_contents($path, $this->get("/reports/$r/xlsx$q")->assertOk()->streamedContent());
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path));
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringNotContainsString('<f>', $sheet);
            if ($r === 'time') {
                $this->assertStringContainsString('HYPERLINK', $sheet);
            }
        }
    }

    public function test_pages_send_protective_headers(): void
    {
        $this->get('/login')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Content-Security-Policy');
    }

    public function test_a_firm_can_be_created_from_the_command_line(): void
    {
        $this->artisan('firm:create', ['name' => 'Gamma Co', 'partner' => 'Gigi', 'email' => 'gigi@gamma.example'])->assertSuccessful();
        $this->assertSame(1, Firm::where('slug', 'gamma-co')->count());
        $this->artisan('firm:create', ['name' => 'Gamma Co', 'partner' => 'Gigi', 'email' => 'gigi@gamma.example'])->assertFailed();
        $this->artisan('demo:reset')->assertFailed();
    }
}
