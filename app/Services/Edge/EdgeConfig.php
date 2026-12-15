<?php

namespace App\Services\Edge;

use App\Models\Certificate;
use App\Models\PurgeRequest;
use App\Models\Site;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/** Everything an edge node needs: the nginx configuration, the certificates and pending purges. */
class EdgeConfig
{
    /** Purges older than this are not replayed to a node that was away. */
    private const PURGE_WINDOW_HOURS = 24;

    /** @return array{version: string, nginx: string, certs: array<string, array{cert: string, key: string}>} */
    public function build(): array
    {
        $hosts = [];
        $certs = [];
        $sites = Site::query()->where('status', 'active')->with(['records', 'certificates'])->orderBy('id')->get();
        foreach ($sites as $site) {
            foreach ($site->proxiedHosts() as $host) {
                $origins = $site->records->where('proxied', true)
                    ->filter(fn ($r) => $r->host() === $host)->pluck('content')->values()->all();
                $cert = $site->certificates->filter(fn (Certificate $c) => ! $c->isExpired() && $c->covers($host))
                    ->sortByDesc('not_after')->first();
                $entry = [
                    'host' => $host, 'epoch' => $site->cache_epoch, 'origins' => $origins,
                    'scheme' => $site->origin_scheme, 'port' => $site->origin_port, 'origin_host' => $site->origin_host,
                    'tls_verify' => $site->origin_tls_verify, 'force_https' => $site->force_https,
                    'cache' => $site->cache_enabled, 'cache_ttl' => $site->cache_ttl, 'cert' => $cert?->id,
                ];
                try {
                    NginxConfig::render([$entry]); // one bad host must not take the others down
                } catch (InvalidArgumentException $e) {
                    Log::warning("edge: skipping {$host}: {$e->getMessage()}");

                    continue;
                }
                $hosts[] = $entry;
                if ($cert !== null) {
                    $certs[(string) $cert->id] = ['cert' => $cert->cert_pem, 'key' => $cert->key_pem];
                }
            }
        }
        ksort($certs);
        $nginx = NginxConfig::render($hosts);

        return [
            'version' => hash('sha256', $nginx."\0".json_encode($certs)),
            'nginx' => $nginx,
            'certs' => $certs,
        ];
    }

    /**
     * The purges an agent has not handled yet. The cursor comes from the agent itself: several
     * agents can share one node (the replicas of a Kubernetes edge), each with its own cache.
     *
     * @return array{latest: int, pending: list<array{id: int, keys: list<string>}>}
     */
    public function purges(int $after): array
    {
        $pending = PurgeRequest::query()->where('kind', 'urls')
            ->where('id', '>', $after)
            ->where('created_at', '>=', now()->subHours(self::PURGE_WINDOW_HOURS))
            ->orderBy('id')->limit(200)->get(['id', 'keys'])
            ->map(fn (PurgeRequest $p) => ['id' => $p->id, 'keys' => $p->keys ?? []])->all();

        return ['latest' => (int) PurgeRequest::query()->max('id'), 'pending' => $pending];
    }
}
