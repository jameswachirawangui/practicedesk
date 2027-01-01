<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClientController extends Controller
{
    public function index(Request $request)
    {
        $q = (string) $request->string('q')->limit(100, '');
        $like = '%'.addcslashes($q, '%_\\').'%';

        return view('clients.index', ['q' => $q, 'clients' => Client::withCount(['engagements as open_count' => fn ($e) => $e->where('stage', '!=', 'complete')])
            ->when($q, fn ($w) => $w->where(fn ($s) => $s->whereLike('name', $like)->orWhereLike('code', $like)))
            ->orderByDesc('active')->orderBy('name')->paginate(30)->withQueryString()]);
    }

    public function create()
    {
        return view('clients.form', ['client' => new Client(['active' => true])]);
    }

    public function edit(Client $client)
    {
        return view('clients.form', ['client' => $client]);
    }

    public function store(Request $request)
    {
        $client = Client::create($this->validated($request));
        record_activity("Added client {$client->name}");

        return redirect()->route('clients.index')->with('status', "{$client->name} added.");
    }

    public function update(Request $request, Client $client)
    {
        $client->update($this->validated($request, $client));
        record_activity("Updated client {$client->name}");

        return redirect()->route('clients.index')->with('status', 'Changes saved.');
    }

    private function validated(Request $request, ?Client $client = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        return $request->validate([
            'name' => 'required|string|max:160',
            'code' => ['required', 'regex:/^[A-Z0-9]{2,10}$/', Rule::unique('clients')->where('firm_id', Tenant::id())->ignore($client)],
            'industry' => 'nullable|string|max:80', 'contact_name' => 'nullable|string|max:120',
            'email' => 'nullable|email|max:190', 'phone' => 'nullable|string|max:40',
        ], ['code.regex' => 'Use 2 to 10 letters or numbers, with no spaces.', 'code.unique' => 'Another client already has this code.']) + ['active' => $request->boolean('active')];
    }
}
