<?php

namespace App\Http\Controllers;

use App\Models\EdgeNode;
use App\Models\Site;
use App\Services\Audit;
use App\Services\Dns\DnsSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TrafficController extends Controller
{
    public function show(Site $site, DnsSync $dns): View
    {
        $site->load('records');
        $lua = [];
        try {
            $lua = array_filter($dns->desired($site), fn ($set) => $set['type'] === 'LUA');
        } catch (\InvalidArgumentException) {
            // shown as "no load-balanced names" below
        }

        return view('sites.traffic', [
            'site' => $site,
            'steering' => Site::STEERING,
            'geoip' => (bool) config('cdn.powerdns.geoip'),
            'nodes' => EdgeNode::query()->with('provider')->orderBy('priority')->orderBy('name')->get(),
            'lua' => $lua,
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        $data = $request->validate([
            'steering' => ['required', Rule::in(array_keys(Site::STEERING)),
                fn ($a, $v, $fail) => $v !== 'geo' || config('cdn.powerdns.geoip') || $fail('Geo steering needs a GeoIP database in PowerDNS (CDN_GEOIP).')],
            'proxied_ttl' => 'required|integer|min:10|max:3600',
        ]);
        $site->update($data);
        Audit::log('site.traffic', $site->domain, $data);

        return back()->with('ok', 'Load balancing saved.')->with('warn', $this->syncDns($site));
    }
}
