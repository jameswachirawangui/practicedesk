<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Client;
use App\Models\Engagement;
use App\Models\Firm;
use App\Models\Grade;
use App\Models\ServiceLine;
use App\Models\Timesheet;
use App\Models\User;
use App\Support\FirmSetup;
use App\Support\Tenant;
use App\Support\Week;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Two made-up firms. Every name, client and figure here is invented. */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'demo-practice-2027';

    public function run(): void
    {
        if (app()->isProduction() && ! config('practicedesk.demo')) {
            throw new RuntimeException('Demo data has a public password, so it only loads in production where DEMO_MODE=true.');
        }
        mt_srand(7);
        $this->firm('Mlima Demo Advisory', 'mlima', '#0B4F5C', 'mlima.example', [
            ['Amina Wekesa', 'partner', 'Partner', null], ['Daniel Kiprop', 'manager', 'Manager', 0], ['Grace Naliaka', 'manager', 'Manager', 0],
            ['Brian Mutiso', 'staff', 'Senior', 1], ['Faith Chebet', 'staff', 'Senior', 2], ['Kevin Odhiambo', 'staff', 'Associate', 1], ['Mercy Atieno', 'staff', 'Associate', 2],
        ], [
            ['TWG', 'Twiga Example Foods Ltd', 'Food processing'], ['BAH', 'Bahari Sample Logistics', 'Transport'], ['UZI', 'Uzi Demo Textiles', 'Manufacturing'],
            ['JUA', 'Jua Kali Sample Sacco', 'Financial services'], ['MAJ', 'Maji Safi Example Trust', 'Not for profit'],
        ], [
            // client, service, name, manager, team, fee, budget, due in days, stage, share of budget used and progress per phase
            [0, 'Statutory audit', 'Year-end audit 2026', 1, [1, 3, 5], 1450000, 320, 38, 'fieldwork', [[1.1, 100], [1.25, 90], [.62, 40], [0, 0], [0, 0]]],
            [1, 'Statutory audit', 'Year-end audit 2026', 1, [1, 3, 5], 980000, 210, 61, 'fieldwork', [[.9, 100], [.85, 90], [.2, 25], [0, 0], [0, 0]]],
            [2, 'Tax compliance', 'Corporate tax return 2026', 2, [2, 4, 6], 260000, 60, 12, 'review', [[1, 100], [1.02, 100], [.5, 45], [0, 0]]],
            [3, 'Advisory', 'Loan book review', 2, [2, 4], 1100000, 150, 24, 'fieldwork', [[1, 100], [.55, 60], [0, 0], [0, 0]]],
            [4, 'Statutory audit', 'Donor project audit', 2, [2, 4, 6], 540000, 140, 80, 'planning', [[.6, 60], [0, 0], [0, 0], [0, 0], [0, 0]]],
            [0, 'Bookkeeping', 'Monthly accounts, second half', 1, [3, 5], 420000, 130, 15, 'fieldwork', [[.6, 0], [.55, 0], [0, 0]]],
        ]);
        $this->firm('Harbour Demo & Partners', 'harbour', '#7A1F3D', 'harbour.example', [
            ['Joseph Example', 'partner', 'Partner', null], ['Lucy Sample', 'manager', 'Manager', 0], ['Peter Testcase', 'staff', 'Associate', 1],
        ], [['KOR', 'Korongo Sample Hotels', 'Hospitality']], [
            [0, 'Advisory', 'Cost review', 1, [1, 2], 700000, 100, 30, 'fieldwork', [[1, 100], [.4, 40], [0, 0], [0, 0]]],
        ]);
    }

    private function firm(string $name, string $slug, string $color, string $mail, array $people, array $clients, array $work): void
    {
        $firm = Firm::create(compact('name', 'slug', 'color'));
        [$first, $last] = [null, null];
        $email = fn ($n) => strtolower(strtok($n, ' ')).'@'.$mail;
        FirmSetup::starter($firm, $people[0][0], $email($people[0][0]));

        Tenant::as($firm, function () use ($people, $clients, $work, $email) {
            $grades = Grade::pluck('id', 'name');
            $users = [];
            foreach ($people as [$n, $role, $grade, $boss]) {
                $u = User::updateOrCreate(['email' => $email($n)], ['name' => $n, 'role' => $role, 'grade_id' => $grades[$grade], 'manager_id' => $boss === null ? null : $users[$boss]->id, 'weekly_hours' => 40, 'active' => true, 'password' => self::PASSWORD]);
                $u->forceFill(['created_at' => now()->subYear()])->save();
                $users[] = $u->load('grade');
            }
            $cs = array_map(fn ($c) => Client::create(['code' => $c[0], 'name' => $c[1], 'industry' => $c[2], 'active' => true]), $clients);

            // Pour each phase's hours into people's weeks, newest work last.
            $weeks = [];
            for ($w = Week::current()->previous(), $i = 0; $i < 9; $i++, $w = $w->previous()) {
                array_unshift($weeks, $w);
            }
            $load = [];
            foreach ($work as $n => [$c, $service, $title, $manager, $team, $fee, $budget, $due, $stage, $done]) {
                $line = ServiceLine::where('name', $service)->first();
                $e = Engagement::create(['client_id' => $cs[$c]->id, 'service_line_id' => $line->id, 'partner_id' => $users[0]->id, 'manager_id' => $users[$manager]->id,
                    'code' => $cs[$c]->code.'-'.now()->format('y').'-'.str_pad((string) (1 + collect($work)->take($n)->where(0, $c)->count()), 2, '0', STR_PAD_LEFT),
                    'name' => $title, 'period_end' => '2026-12-31', 'due_on' => today()->addDays($due), 'fee' => $fee, 'stage' => $stage]);
                $e->team()->sync(array_map(fn ($t) => $users[$t]->id, $team));
                foreach ($line->phases as $i => $ph) {
                    $hours = round($budget * $ph['share'] / 100 * 4) / 4;
                    $phase = $e->phases()->create(['name' => $ph['name'], 'budget_hours' => $hours, 'position' => $i, 'progress' => $done[$i][1]]);
                    $left = round($hours * $done[$i][0] * 4) / 4;
                    for ($guard = 0; $left > 0 && $guard < 2000; $guard++) {
                        // Mostly the junior people, a little of the manager.
                        $u = $users[$team[mt_rand(0, 9) < 2 ? 0 : mt_rand(min(1, count($team) - 1), count($team) - 1)]];
                        $wk = $weeks[min(8, max(0, (int) round($i * 1.8 + mt_rand(1, 6))))];
                        $day = $wk->days()[mt_rand(0, 4)]->format('Y-m-d');
                        $h = min($left, mt_rand(4, 14) / 4);
                        if (($load[$u->id][$wk->key()][$day]['sum'] ?? 0) + $h > 8) {
                            continue;
                        }
                        $load[$u->id][$wk->key()][$day]['sum'] = ($load[$u->id][$wk->key()][$day]['sum'] ?? 0) + $h;
                        $load[$u->id][$wk->key()][$day]['work'][$phase->id] = ($load[$u->id][$wk->key()][$day]['work'][$phase->id] ?? 0) + $h;
                        $left -= $h;
                    }
                }
            }
            $lastWeek = Week::current()->previous()->key();
            foreach ($users as $k => $u) {
                foreach ($weeks as $wk) {
                    $isLast = $wk->key() === $lastWeek;
                    // Last week shows every state: waiting, approved and, for one person, missing.
                    $status = ! $isLast || $u->isPartner() || $u->isManager() ? 'approved' : ($k === count($users) - 1 ? 'draft' : 'submitted');
                    $sheet = Timesheet::create(['user_id' => $u->id, 'week_start' => $wk->key(), 'status' => $status,
                        'submitted_at' => $status === 'draft' ? null : $wk->start->addDays(4)->setTime(17, 10),
                        'reviewed_by' => $status === 'approved' ? ($u->manager_id ?? $u->id) : null, 'reviewed_at' => $status === 'approved' ? $wk->start->addDays(7)->setTime(9, 30) : null]);
                    foreach ($wk->days() as $i => $d) {
                        $day = $load[$u->id][$wk->key()][$d->format('Y-m-d')] ?? ['sum' => 0, 'work' => []];
                        $rows = array_map(fn ($id, $h) => ['phase_id' => $id, 'hours' => $h], array_keys($day['work']), $day['work']);
                        if ($i < 5 && 8 - $day['sum'] >= 1) {
                            $rows[] = ['internal' => $day['sum'] > 0 ? 'admin' : ['admin', 'training', 'bizdev'][mt_rand(0, 2)], 'hours' => $day['sum'] > 0 ? min(1.5, 8 - $day['sum']) : 4];
                        }
                        $sheet->entries()->createMany(array_map(fn ($r) => $r + ['user_id' => $u->id, 'worked_on' => $d->format('Y-m-d'), 'charge_rate' => $u->grade->charge_rate, 'cost_rate' => $u->grade->cost_rate], $rows));
                    }
                }
            }
            Activity::create(['user_id' => $users[0]->id, 'summary' => 'Loaded the demo data']);
        });
    }
}
