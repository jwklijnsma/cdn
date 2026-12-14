<?php

namespace App\Http\Controllers;

use App\Models\EdgeNode;
use App\Models\Site;
use App\Services\Audit;
use App\Services\Dns\DnsSync;
use App\Services\Dns\PowerDnsException;
use App\Support\Validate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SiteController extends Controller
{
    public function index(): View
    {
        $nodes = EdgeNode::query()->get();

        return view('sites.index', [
            'sites' => Site::query()->withCount(['records', 'records as proxied_count' => fn ($q) => $q->where('proxied', true)])
                ->orderBy('domain')->get(),
            'nodes' => $nodes,
            'online' => $nodes->filter(fn (EdgeNode $n) => $n->health() === 'online')->count(),
        ]);
    }

    public function create(): View
    {
        return view('sites.create', ['nameservers' => config('cdn.powerdns.nameservers')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['domain' => rtrim(strtolower(trim((string) $request->input('domain'))), '.')]);
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253', 'unique:sites,domain',
                fn ($attr, $value, $fail) => Validate::domain($value) || $fail('Enter a domain such as example.com.')],
        ]);
        $site = Site::create($data + ['steering' => config('cdn.powerdns.geoip') ? 'geo' : 'all']);
        Audit::log('site.created', $site->domain);

        return redirect()->route('sites.dns', $site)
            ->with('ok', "{$site->domain} added. Add its records, then point the domain at your nameservers.")
            ->with('warn', $this->syncDns($site));
    }

    public function show(Site $site): View
    {
        $site->load('records', 'certificates');

        return view('sites.show', [
            'site' => $site,
            'nameservers' => config('cdn.powerdns.nameservers'),
            'hosts' => $site->proxiedHosts(),
            'nodes' => EdgeNode::query()->takingTraffic()->count(),
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'paused'])]]);
        $site->update($data);
        Audit::log('site.'.$data['status'], $site->domain);

        return back()->with('ok', $data['status'] === 'paused'
            ? 'CDN paused: visitors now go straight to your origin.'
            : 'CDN active again.')->with('warn', $this->syncDns($site));
    }

    public function destroy(Request $request, Site $site, DnsSync $dns): RedirectResponse
    {
        $request->validate(['confirm' => ['required', Rule::in([$site->domain])]], ['confirm.in' => 'Type the domain name to confirm.']);
        $warn = null;
        try {
            $dns->remove($site);
        } catch (PowerDnsException $e) {
            $warn = 'The zone could not be removed from PowerDNS: '.$e->getMessage();
        }
        $site->delete();
        Audit::log('site.deleted', $site->domain);

        return redirect()->route('dashboard')->with('ok', "{$site->domain} deleted.")->with('warn', $warn);
    }
}
