<?php

namespace Tests;

use App\Models\Client;
use App\Models\Engagement;
use App\Models\Firm;
use App\Models\Grade;
use App\Models\Phase;
use App\Models\ServiceLine;
use App\Models\User;
use App\Support\FirmSetup;
use App\Support\Tenant;
use App\Support\Week;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function tearDown(): void
    {
        Tenant::set(null);
        parent::tearDown();
    }

    /** A firm with a partner, a manager, one person in their team, one outside it, and an engagement. */
    protected function firm(string $name): object
    {
        $firm = Firm::create(['name' => $name, 'slug' => strtolower($name), 'color' => '#0B4F5C']);
        $partner = FirmSetup::starter($firm, 'Pat Partner', "partner@{$firm->slug}.example");

        return Tenant::as($firm, function () use ($firm, $partner) {
            $grade = fn ($n) => Grade::where('name', $n)->value('id');
            $make = fn ($who, $role, $g, $boss = null) => User::create(['name' => ucfirst($who), 'email' => "$who@{$firm->slug}.example", 'role' => $role, 'grade_id' => $grade($g), 'manager_id' => $boss, 'weekly_hours' => 40, 'active' => true, 'password' => 'correct-horse-9']);
            $partner->update(['password' => 'correct-horse-9']);
            $manager = $make('manager', 'manager', 'Manager');
            $staff = $make('staff', 'staff', 'Associate', $manager->id);
            $other = $make('other', 'staff', 'Associate');
            $client = Client::create(['name' => "$firm->name client", 'code' => 'ABC', 'active' => true]);
            $e = Engagement::create(['client_id' => $client->id, 'service_line_id' => ServiceLine::value('id'), 'partner_id' => $partner->id, 'manager_id' => $manager->id, 'code' => 'ABC-26-01', 'name' => 'Audit', 'due_on' => today()->addMonth(), 'fee' => 100000, 'stage' => 'fieldwork']);
            $e->team()->sync([$manager->id, $staff->id]);
            $phase = Phase::create(['engagement_id' => $e->id, 'name' => 'Work', 'budget_hours' => 20]);

            return (object) compact('firm', 'partner', 'manager', 'staff', 'other', 'client', 'phase', 'e');
        });
    }

    protected function week(array $lines, ?Week $week = null): array
    {
        return ['week' => ($week ?? Week::current())->key(), 'lines' => $lines];
    }

    protected function line(?int $phase, array $hours, ?string $internal = null): array
    {
        return ['phase_id' => $phase, 'internal' => $internal, 'note' => 'n', 'hours' => array_pad($hours, 7, null)];
    }
}
