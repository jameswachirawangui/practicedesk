<?php

namespace Tests\Feature;

use App\Ai\NameMask;
use App\Models\AiDraft;
use App\Models\Client;
use App\Models\Engagement;
use App\Models\Phase;
use App\Models\TimeEntry;
use App\Support\Tenant;
use App\Support\Week;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiDraftTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'sk-test-abcdefghijklmnopqrstuvwxyz1234';

    private function on(object $f, array $more = []): void
    {
        $f->firm->forceFill(['ai_enabled' => true, 'ai_key' => self::KEY, ...$more])->save();
    }

    private function hours(float ...$h): array
    {
        return array_combine(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], array_pad($h, 7, 0));
    }

    private function answer(array $lines, array $assumptions = [], array $unclear = [], string $status = 'completed'): array
    {
        return ['status' => $status, 'usage' => ['total_tokens' => 900], 'output' => [
            ['type' => 'reasoning', 'summary' => []],
            ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(compact('lines', 'assumptions', 'unclear'))]]],
        ]];
    }

    private function ask($user, string $text = 'Monday stock count at Alpha')
    {
        return $this->actingAs($user)->postJson('/time/draft', ['week' => Week::current()->key(), 'text' => $text]);
    }

    public function test_it_suggests_hours_and_saves_nothing(): void
    {
        $f = $this->firm('Alpha');
        $this->on($f);
        Http::fake(['*/responses' => Http::response($this->answer([['ref' => "p{$f->phase->id}", 'hours' => $this->hours(8, 4.1), 'note' => 'Stock count']], ['Took a full day as 8 hours']))]);
        $this->ask($f->staff)->assertOk()->assertJson(['lines' => [['phase_id' => $f->phase->id, 'title' => 'Alpha client', 'hours' => [8, 4, null], 'note' => 'Stock count']], 'assumptions' => ['Took a full day as 8 hours']]);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer '.self::KEY) && $r['store'] === false);
        Tenant::as($f->firm, function () {
            $this->assertSame(0, TimeEntry::count());
            $this->assertSame([1, 900], [AiDraft::count(), (int) AiDraft::value('tokens')]);
        });
    }

    public function test_wrong_answers_never_get_through(): void
    {
        [$f, $other] = [$this->firm('Alpha'), $this->firm('Beta')];
        $this->on($f);
        Http::fake(['*/responses' => Http::response($this->answer([
            ['ref' => "p{$other->phase->id}", 'hours' => $this->hours(5), 'note' => ''],
            ['ref' => 'p999999', 'hours' => $this->hours(5), 'note' => ''],
            ['ref' => 'iholiday', 'hours' => $this->hours(5), 'note' => ''],
            ['ref' => 'itraining', 'hours' => $this->hours(-3, 20), 'note' => ''],
            ['ref' => 'iadmin', 'hours' => $this->hours(2, 9), 'note' => ''],
        ]))]);
        $d = $this->ask($f->staff)->assertOk()->json();
        $this->assertSame(['training', 'admin'], array_column($d['lines'], 'internal'));
        $this->assertEquals([null, 20, null, null, null, null, null], $d['lines'][0]['hours']);
        $this->assertEquals([2, null, null, null, null, null, null], $d['lines'][1]['hours']);
        $this->assertStringContainsString('more than 24 hours', $d['unclear'][0]);
    }

    public function test_only_work_the_person_may_record_is_sent(): void
    {
        $f = $this->firm('Alpha');
        $this->on($f, ['ai_hide_clients' => false]);
        Tenant::as($f->firm, function () use ($f) {
            $e = Engagement::create([...$f->e->only('client_id', 'service_line_id', 'partner_id', 'manager_id'), 'code' => 'X', 'name' => 'Secret deal', 'due_on' => today(), 'fee' => 777777, 'stage' => 'planning']);
            Phase::create(['engagement_id' => $e->id, 'name' => 'Work', 'budget_hours' => 5]);
        });
        Http::fake(['*/responses' => Http::response($this->answer([]))]);
        $this->ask($f->staff)->assertOk();
        Http::assertSent(fn (Request $r) => str_contains($r['input'], 'Alpha client') && ! str_contains($r->body(), 'Secret deal') && ! str_contains($r->body(), '100000') && ! str_contains($r->body(), $f->staff->email));
    }

    public function test_client_names_are_replaced_and_put_back(): void
    {
        $f = $this->firm('Alpha');
        $this->on($f);
        Tenant::as($f->firm, fn () => $f->client->update(['name' => 'Twiga Foods Ltd']) && $f->e->update(['name' => 'Twiga year-end']));
        Http::fake(['*/responses' => Http::response($this->answer([['ref' => "p{$f->phase->id}", 'hours' => $this->hours(3), 'note' => 'Visited CLIENT-1 stores']]))]);
        $this->ask($f->staff, 'Jumatatu nilienda TWIGA, then Twiga Foods Ltd again')->assertOk()->assertJsonPath('lines.0.note', 'Visited Twiga Foods Ltd stores')->assertJsonPath('lines.0.title', 'Twiga Foods Ltd');
        Http::assertSent(fn (Request $r) => stripos($r->body(), 'twiga') === false && substr_count($r['input'], 'CLIENT-1') === 4);
    }

    public function test_a_shared_first_word_is_not_guessed(): void
    {
        $m = new NameMask(collect(['Kenya Tea Co', 'Kenya Coffee Co', 'Jua Ltd']));
        $this->assertSame('Kenya visit, CLIENT-2, CLIENT-3 and Juan', $m->hide('Kenya visit, kenya coffee co, jua and Juan'));
    }

    public function test_it_is_off_until_a_partner_turns_it_on(): void
    {
        $f = $this->firm('Alpha');
        Http::fake();
        $this->ask($f->staff)->assertStatus(503);
        $this->get('/time')->assertDontSee('Describe your week');
        Http::assertNothingSent();
        foreach ([$f->staff, $f->manager] as $u) {
            $this->actingAs($u)->put('/settings/ai', ['ai_enabled' => 1, 'ai_key' => self::KEY, 'ai_monthly_limit' => 5])->assertForbidden();
        }
        $this->actingAs($f->partner)->put('/settings/ai', ['ai_enabled' => 1, 'ai_monthly_limit' => 5])->assertSessionHasErrors('ai_key');
    }

    public function test_the_key_is_checked_encrypted_and_never_shown(): void
    {
        $f = $this->firm('Alpha');
        Http::fakeSequence('*/models/*')->push([], 401)->push(['id' => 'x']);
        $form = ['ai_enabled' => 1, 'ai_hide_clients' => 1, 'ai_key' => self::KEY, 'ai_monthly_limit' => 50];
        $this->actingAs($f->partner)->put('/settings/ai', $form)->assertSessionHasErrors('ai_key');
        $this->put('/settings/ai', $form)->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('sk-test', DB::table('firms')->where('id', $f->firm->id)->value('ai_key'));
        foreach (['/settings', '/activity', '/time'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('sk-test');
        }
        $this->get('/settings')->assertSee('ending in 1234');
        $this->get('/activity')->assertSee('Changed AI settings: turned on, new key');
        $this->get('/time')->assertSee('Describe your week');
        $this->assertFalse((bool) $this->firm('Beta')->firm->fresh()->aiReady());
        $this->actingAs($f->partner)->put('/settings/ai', ['remove_key' => 1, 'ai_enabled' => 1, 'ai_monthly_limit' => 50]);
        $this->assertNull($f->firm->fresh()->ai_key);
        $this->assertFalse($f->firm->fresh()->ai_enabled);
    }

    public function test_a_key_that_cannot_be_read_does_not_break_the_app(): void
    {
        $f = $this->firm('Alpha');
        $this->on($f);
        DB::table('firms')->where('id', $f->firm->id)->update(['ai_key' => 'unreadable']);
        $this->actingAs($f->partner->fresh())->get('/time')->assertOk()->assertDontSee('Describe your week');
        $this->get('/settings')->assertOk();
    }

    public function test_the_monthly_limit_holds_and_failures_do_not_count(): void
    {
        $f = $this->firm('Alpha');
        $this->on($f, ['ai_monthly_limit' => 1]);
        Http::fakeSequence('*/responses')->push(['error' => ['code' => 'insufficient_quota']], 429)->push(['error' => []], 401)
            ->push($this->answer([], [], [], 'incomplete'))->push(['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'refusal', 'refusal' => 'No']]]]])
            ->push($this->answer([]));
        foreach (['run out of credit', 'did not accept', 'could not make a draft', 'could not make a draft'] as $words) {
            $this->assertStringContainsString($words, $this->ask($f->staff)->assertStatus(503)->json('message'));
        }
        $this->ask($f->staff)->assertOk();
        $this->assertStringContainsString('used all its AI drafts', $this->ask($f->staff)->assertStatus(503)->json('message'));
        Http::assertSentCount(5);
    }

    public function test_it_refuses_submitted_weeks_and_demo_sites(): void
    {
        $f = $this->firm('Alpha');
        $this->on($f);
        Http::fake();
        $this->actingAs($f->staff)->putJson('/time', $this->week([$this->line($f->phase->id, [4])]));
        $this->post('/time/submit', ['week' => Week::current()->key()]);
        $this->ask($f->staff)->assertUnprocessable();
        config(['practicedesk.demo' => true]);
        $this->ask($f->manager)->assertStatus(503);
        $this->actingAs($f->partner)->put('/settings/ai', ['ai_key' => self::KEY, 'ai_monthly_limit' => 5])->assertForbidden();
        Http::assertNothingSent();
    }
}
