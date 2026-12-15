<?php

namespace App\Http\Middleware;

use App\Models\EdgeNode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Edge agents sign in with their node token (Authorization: Bearer ...). */
class AuthenticateEdge
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();
        $node = strlen($token) >= 32 && strlen($token) <= 128
            ? EdgeNode::query()->where('token_hash', hash('sha256', $token))->first()
            : null;
        if ($node === null) {
            return response()->json(['error' => 'unknown node token'], 401);
        }
        if ($node->state === 'disabled') {
            return response()->json(['error' => 'node is disabled'], 403);
        }
        $request->attributes->set('edge_node', $node);

        return $next($request);
    }
}
