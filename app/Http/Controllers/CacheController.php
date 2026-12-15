<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Audit;
use App\Services\Edge\NginxConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CacheController extends Controller
{
    public function show(Site $site): View
    {
        return view('sites.caching', [
            'site' => $site,
            'purges' => $site->purges()->with('user')->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        $data = $request->validate(['cache_ttl' => 'required|integer|min:1|max:31536000']);
        $data['cache_enabled'] = $request->boolean('cache_enabled');
        $site->update($data);
        Audit::log('site.caching', $site->domain, $data);

        return back()->with('ok', 'Caching saved. The edge nodes pick it up within seconds.');
    }

    public function purge(Request $request, Site $site): RedirectResponse
    {
        if ($request->input('kind') === 'all') {
            // A new epoch changes every cache key at once; the old objects simply age out.
            $site->increment('cache_epoch');
            $site->purges()->create(['user_id' => $request->user()->id, 'kind' => 'all']);
            Audit::log('cache.purged_all', $site->domain);

            return back()->with('ok', 'Everything is purged. The edge nodes fetch fresh copies from now on.');
        }

        $request->validate(['urls' => 'required|string|max:20000']);
        $urls = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $request->input('urls'))))));
        if (count($urls) > 100) {
            throw ValidationException::withMessages(['urls' => 'Purge at most 100 URLs at a time, or purge everything.']);
        }
        $site->load('records');
        $hosts = $site->proxiedHosts();
        $keys = [];
        foreach ($urls as $url) {
            $parts = parse_url($url);
            $host = strtolower((string) ($parts['host'] ?? ''));
            if (! $parts || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ! in_array($host, $hosts, true)) {
                throw ValidationException::withMessages(['urls' => "Not a proxied URL of this site: {$url}"]);
            }
            $uri = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
            foreach (['http', 'https'] as $scheme) {
                $keys[] = NginxConfig::cacheKeyHash($site->cache_epoch, $scheme, $host, $uri);
            }
        }
        $site->purges()->create(['user_id' => $request->user()->id, 'kind' => 'urls', 'urls' => $urls, 'keys' => $keys]);
        Audit::log('cache.purged_urls', $site->domain, ['count' => count($urls)]);

        return back()->with('ok', count($urls).' URL(s) queued for purge on every edge node.');
    }
}
