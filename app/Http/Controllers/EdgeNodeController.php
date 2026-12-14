<?php

namespace App\Http\Controllers;

use App\Models\EdgeNode;
use App\Models\Provider;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EdgeNodeController extends Controller
{
    public function index(): View
    {
        return view('nodes.index', [
            'nodes' => EdgeNode::query()->with('provider')->orderBy('name')->get(),
            'providers' => Provider::query()->count(),
        ]);
    }

    public function create(): View|RedirectResponse
    {
        if (! Provider::query()->exists()) {
            return redirect()->route('providers.create')->with('warn', 'Add a provider first: the place where this node runs.');
        }

        return view('nodes.form', ['node' => new EdgeNode(['weight' => 100, 'priority' => 1, 'state' => 'active']),
            'providers' => Provider::query()->orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $node = new EdgeNode($this->validated($request, null));
        $token = $node->issueToken();
        $node->save();
        Audit::log('node.created', $node->name);

        return redirect()->route('nodes.show', $node)->with('token', $token)
            ->with('ok', "Node {$node->name} added. Install the agent with the token below.")
            ->with('warn', $this->syncAllDns());
    }

    public function show(EdgeNode $node): View
    {
        return view('nodes.show', [
            'node' => $node->load('provider'),
            'token' => session('token'),
            'controlUrl' => config('cdn.edge.control_url'),
            'image' => config('cdn.edge.image'),
        ]);
    }

    public function edit(EdgeNode $node): View
    {
        return view('nodes.form', ['node' => $node, 'providers' => Provider::query()->orderBy('name')->get()]);
    }

    public function update(Request $request, EdgeNode $node): RedirectResponse
    {
        $node->update($this->validated($request, $node));
        Audit::log('node.updated', $node->name, ['state' => $node->state]);

        return redirect()->route('nodes.show', $node)->with('ok', "Node {$node->name} saved.")->with('warn', $this->syncAllDns());
    }

    public function token(EdgeNode $node): RedirectResponse
    {
        $token = $node->issueToken();
        $node->save();
        Audit::log('node.token_rotated', $node->name);

        return redirect()->route('nodes.show', $node)->with('token', $token)
            ->with('ok', 'New token issued. The old one stopped working; update the agent.');
    }

    public function destroy(EdgeNode $node): RedirectResponse
    {
        $node->delete();
        Audit::log('node.deleted', $node->name);

        return redirect()->route('nodes.index')->with('ok', "Node {$node->name} deleted.")->with('warn', $this->syncAllDns());
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?EdgeNode $node): array
    {
        $request->merge(['name' => strtolower(trim((string) $request->input('name')))]);

        return $request->validate([
            'provider_id' => 'required|exists:providers,id',
            'name' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/D', Rule::unique('edge_nodes')->ignore($node)],
            'location' => 'nullable|string|max:120',
            // A node may wait for its address (a load balancer that does not exist yet): until
            // it has one, DNS does not hand it out.
            'ipv4' => ['nullable', 'ipv4'],
            'ipv6' => ['nullable', 'ipv6'],
            'weight' => 'required|integer|min:1|max:1000',
            'priority' => 'required|integer|min:1|max:100',
            'state' => ['required', Rule::in(array_keys(EdgeNode::STATES))],
        ]);
    }
}
