<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EdgeNode;
use App\Services\Edge\EdgeConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EdgeController extends Controller
{
    /**
     * One call per agent interval: the agent reports its state and gets back what changed.
     * The configuration and certificates are only sent when the node runs another version.
     */
    public function sync(Request $request, EdgeConfig $config): JsonResponse
    {
        /** @var EdgeNode $node */
        $node = $request->attributes->get('edge_node');
        $data = $request->validate([
            'agent_version' => 'nullable|string|max:32',
            'applied_version' => 'nullable|string|max:64',
            'nginx_ok' => 'nullable|boolean',
            'error' => 'nullable|string|max:4000',
            'purge_ack' => 'nullable|integer|min:0',
        ]);

        $ack = (int) ($data['purge_ack'] ?? 0);
        $purges = $config->purges($ack);
        $node->forceFill([
            'last_seen_at' => now(),
            'agent_version' => $data['agent_version'] ?? null,
            'applied_version' => $data['applied_version'] ?? null,
            'nginx_ok' => $data['nginx_ok'] ?? null,
            'last_error' => ($data['error'] ?? '') !== '' ? $data['error'] : null,
            'last_purge_id' => min($ack, $purges['latest']),
        ])->save();

        $built = $config->build();
        $changed = ($data['applied_version'] ?? null) !== $built['version'];

        return response()->json([
            'version' => $built['version'],
            'interval' => (int) config('cdn.edge.interval'),
            'changed' => $changed,
            'nginx' => $changed ? $built['nginx'] : null,
            'certs' => $changed ? (object) $built['certs'] : null,
            'purge' => $purges['pending'],
            'purge_latest' => $purges['latest'],
        ])->header('Cache-Control', 'no-store'); // the answer can hold private keys
    }
}
