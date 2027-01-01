<?php

namespace App\Support;

use App\Models\Firm;
use App\Models\Grade;
use App\Models\ServiceLine;
use App\Models\User;

/** What a new firm starts with. All of it can be changed in Settings. */
class FirmSetup
{
    public const SERVICES = [
        'Statutory audit' => ['Planning' => 15, 'Interim work' => 20, 'Final fieldwork' => 40, 'Review' => 15, 'Reporting' => 10],
        'Tax compliance' => ['Information gathering' => 20, 'Computation' => 45, 'Review' => 20, 'Filing' => 15],
        'Bookkeeping' => ['Posting' => 55, 'Reconciliations' => 30, 'Review' => 15],
        'Advisory' => ['Scoping' => 15, 'Analysis' => 50, 'Draft report' => 25, 'Presentation' => 10],
    ];

    // Starting figures only. Each firm must put in its own.
    public const GRADES = ['Partner' => [12000, 5200], 'Manager' => [7000, 2900], 'Senior' => [4200, 1600], 'Associate' => [2400, 850]];

    public static function starter(Firm $firm, string $partner, string $email): User
    {
        return Tenant::as($firm, function () use ($partner, $email) {
            foreach (self::GRADES as $name => [$charge, $cost]) {
                Grade::create(['name' => $name, 'charge_rate' => $charge, 'cost_rate' => $cost]);
            }
            foreach (self::SERVICES as $name => $phases) {
                ServiceLine::create(['name' => $name, 'phases' => collect($phases)->map(fn ($share, $n) => ['name' => $n, 'share' => $share])->values()->all()]);
            }

            return User::create(['name' => $partner, 'email' => $email, 'role' => 'partner', 'grade_id' => Grade::where('name', 'Partner')->value('id'), 'weekly_hours' => 40, 'active' => true]);
        });
    }
}
