<?php

namespace App\Http\Controllers;

use App\Models\Engagement;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\Performance;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer;

/** Every report is one table. The screen, the PDF and the spreadsheet all show the same rows. */
class ReportController extends Controller
{
    private const NAMES = ['engagements' => 'Engagement performance', 'people' => 'People and utilisation', 'time' => 'Time detail'];

    public function show(Request $request)
    {
        $report = $request->validate(['report' => ['nullable', Rule::in(array_keys(self::NAMES))]])['report'] ?? 'engagements';

        return view('reports', $this->build($request, $report) + ['names' => self::NAMES]);
    }

    public function export(Request $request, string $report, string $format)
    {
        $data = $this->build($request, $report);
        $file = str($data['name'].' '.$data['from']->format('Y-m-d').' to '.$data['to']->format('Y-m-d'))->replace(' ', '-').'.'.$format;
        record_activity("Exported {$data['name']} as ".strtoupper($format));

        return $format === 'pdf' ? $this->pdf($data, $file) : $this->xlsx($data, $file);
    }

    private function build(Request $request, string $report): array
    {
        $d = $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from'], ['to.after_or_equal' => 'The end date must be after the start date.']);
        $from = CarbonImmutable::parse($d['from'] ?? today()->startOfMonth()->subMonths(2));
        $to = CarbonImmutable::parse($d['to'] ?? today());
        $me = $request->user();
        $table = $this->{$report.'Report'}($me, $from, $to);

        return $table + ['report' => $report, 'name' => self::NAMES[$report], 'from' => $from, 'to' => $to, 'firm' => Tenant::firm(), 'by' => $me->name];
    }

    /** Column kinds: text, hours, money, percent. */
    private function engagementsReport(User $me, $from, $to): array
    {
        $list = Engagement::runBy($me)->with('client', 'manager', 'phases', 'team.grade')
            ->where(fn ($q) => $q->where('stage', '!=', 'complete')->orWhereHas('phases.entries', fn ($t) => $t->whereBetween('worked_on', [$from->toDateString(), $to->toDateString()])))
            ->orderBy('code')->get();
        $perf = Performance::forAll($list);
        $columns = ['Code' => 'text', 'Client' => 'text', 'Engagement' => 'text', 'Manager' => 'text', 'Budget' => 'hours', 'Used' => 'hours', 'Forecast' => 'hours', 'Fee' => 'money', 'Recovery' => 'percent'];
        if ($me->isPartner()) {
            $columns['Margin'] = 'percent';
        }
        $columns['Status'] = 'text';

        return ['columns' => $columns, 'note' => 'Totals since each engagement began. Lists open engagements, and finished ones with time in these dates.',
            'rows' => $list->map(function ($e) use ($perf, $me) {
                $p = $perf[$e->id];

                return [$e->code, $e->client->name, $e->name, $e->manager->name, $p->budget, $p->used, round($p->forecast, 2), $e->fee, $p->recovery,
                    ...($me->isPartner() ? [$p->margin] : []), Performance::LABELS[$p->health]];
            })->all()];
    }

    private function peopleReport(User $me, $from, $to): array
    {
        $sum = fn ($q) => $q->whereBetween('worked_on', [$from->toDateString(), $to->toDateString()]);
        $hours = $sum(TimeEntry::query())->groupBy('user_id')->selectRaw("user_id,
            sum(case when phase_id is not null then hours else 0 end) as client,
            sum(case when internal = 'leave' then hours else 0 end) as leave_h,
            sum(hours) as total, sum(case when phase_id is not null then hours * charge_rate else 0 end) as value")->get()->keyBy('user_id');
        $weeks = ($from->diffInDays($to) + 1) / 7;
        $people = User::inFirm()->with('grade')->when(! $me->isPartner(), fn ($q) => $q->where(fn ($w) => $w->where('manager_id', $me->id)->orWhere('id', $me->id)))
            ->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $hours->keys()))->orderBy('name')->get();

        return ['columns' => ['Name' => 'text', 'Grade' => 'text', 'Client hours' => 'hours', 'Internal hours' => 'hours', 'Leave' => 'hours', 'Available' => 'hours', 'Utilisation' => 'percent', 'Value at charge rates' => 'money'],
            'note' => 'Utilisation is client hours divided by contracted hours, less leave.',
            'rows' => $people->map(function ($u) use ($hours, $weeks) {
                $h = $hours->get($u->id);
                $available = max(0, round($u->weekly_hours * $weeks - (float) ($h->leave_h ?? 0), 2));
                $client = (float) ($h->client ?? 0);

                return [$u->name, $u->grade->name, $client, (float) ($h->total ?? 0) - $client - (float) ($h->leave_h ?? 0), (float) ($h->leave_h ?? 0), $available, $available > 0 ? $client / $available : null, (float) ($h->value ?? 0)];
            })->all()];
    }

    private function timeReport(User $me, $from, $to): array
    {
        $entries = TimeEntry::with('user', 'phase.engagement.client', 'timesheet')
            ->whereBetween('worked_on', [$from->toDateString(), $to->toDateString()])
            ->when(! $me->isPartner(), fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('phase.engagement', fn ($e) => $e->where('manager_id', $me->id))
                ->orWhereHas('user', fn ($u) => $u->where('manager_id', $me->id)->orWhere('id', $me->id))))
            ->orderBy('worked_on')->orderBy('user_id')->limit(5001)->get();
        abort_if($entries->count() > 5000, 422, 'That is more than 5,000 entries. Choose a shorter period.');

        return ['columns' => ['Date' => 'text', 'Name' => 'text', 'Client' => 'text', 'Work' => 'text', 'Note' => 'text', 'Hours' => 'hours', 'Status' => 'text'], 'note' => '',
            'rows' => $entries->map(fn ($t) => [$t->worked_on->format('Y-m-d'), $t->user->name, $t->phase?->engagement->client->name ?? 'Internal',
                $t->phase ? $t->phase->engagement->name.', '.$t->phase->name : config('practicedesk.internal')[$t->internal], (string) $t->note, $t->hours, \App\Models\Timesheet::LABELS[$t->timesheet->status]])->all()];
    }

    private function pdf(array $data, string $file)
    {
        $logo = $data['firm']->logo_path && Storage::exists($data['firm']->logo_path) && extension_loaded('gd')
            ? 'data:'.Storage::mimeType($data['firm']->logo_path).';base64,'.base64_encode(Storage::get($data['firm']->logo_path)) : null;
        $cache = storage_path('framework/cache');
        $pdf = new Dompdf((new Options)->setIsRemoteEnabled(false)->setIsPhpEnabled(false)->setChroot([resource_path('fonts')])->setFontDir($cache)->setFontCache($cache)->setDefaultFont('DejaVu Sans'));
        $pdf->loadHtml(view('pdf', $data + ['logo' => $logo])->render());
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();
        $pdf->getCanvas()->page_text(730, 565, 'Page {PAGE_NUM} of {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 7, [0.35, 0.42, 0.45]);

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$file.'"']);
    }

    private function xlsx(array $data, string $file)
    {
        return response()->streamDownload(function () use ($data) {
            $options = new XlsxOptions;
            foreach (array_values($data['columns']) as $i => $kind) {
                $options->setColumnWidth($kind === 'text' ? 26 : 15, $i + 1);
            }
            $w = new Writer($options);
            $w->openToFile('php://output');
            // Text cells are always text, so a note that starts with "=" can't run as a formula.
            $text = fn ($v, $s = null) => new Cell\StringCell((string) $v, $s);
            $c = $data['firm']->colors();
            $w->addRow(new Row([$text($data['firm']->name, (new Style)->setFontBold()->setFontSize(14))]));
            $w->addRow(new Row([$text($data['name'].', '.$data['from']->format('j M Y').' to '.$data['to']->format('j M Y'))]));
            $w->addRow(new Row([$text($data['note'])]));
            $head = (new Style)->setFontBold()->setFontColor(ltrim($c['on'], '#'))->setBackgroundColor(ltrim($c['accent'], '#'));
            $w->addRow(new Row(array_map(fn ($h) => $text($h, $head), array_keys($data['columns']))));
            $formats = ['hours' => (new Style)->setFormat('#,##0.00'), 'money' => (new Style)->setFormat('#,##0'), 'percent' => (new Style)->setFormat('0%')];
            foreach ($data['rows'] as $row) {
                $w->addRow(new Row(array_map(fn ($v, $kind) => match (true) {
                    $v === null => new Cell\EmptyCell(null, null),
                    $kind === 'text' => $text($v),
                    default => new Cell\NumericCell((float) $v, $formats[$kind]),
                }, $row, array_values($data['columns']))));
            }
            $w->close();
        }, $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
