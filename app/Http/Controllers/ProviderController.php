<?php

namespace App\Http\Controllers;

use App\Models\Provider;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProviderController extends Controller
{
    public function index(): View
    {
        return view('providers.index', ['providers' => Provider::query()->withCount('nodes')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('providers.form', ['provider' => new Provider(['kind' => 'vm'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $provider = Provider::create($this->validated($request, null));
        Audit::log('provider.created', $provider->name);

        return redirect()->route('providers.index')->with('ok', "Provider {$provider->name} added.");
    }

    public function edit(Provider $provider): View
    {
        return view('providers.form', ['provider' => $provider]);
    }

    public function update(Request $request, Provider $provider): RedirectResponse
    {
        $provider->update($this->validated($request, $provider));
        Audit::log('provider.updated', $provider->name);

        return redirect()->route('providers.index')->with('ok', "Provider {$provider->name} saved.");
    }

    public function destroy(Provider $provider): RedirectResponse
    {
        if ($provider->nodes()->exists()) {
            return back()->with('warn', 'Remove the edge nodes of this provider first.');
        }
        $provider->delete();
        Audit::log('provider.deleted', $provider->name);

        return redirect()->route('providers.index')->with('ok', "Provider {$provider->name} deleted.");
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Provider $provider): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('providers')->ignore($provider)],
            'kind' => ['required', Rule::in(array_keys(Provider::KINDS))],
            'vendor' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:2000',
        ]);
    }
}
