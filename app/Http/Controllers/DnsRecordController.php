<?php

namespace App\Http\Controllers;

use App\Models\DnsRecord;
use App\Models\Site;
use App\Services\Audit;
use App\Support\Validate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DnsRecordController extends Controller
{
    public function index(Site $site): View
    {
        return view('sites.dns', [
            'site' => $site,
            'records' => $site->records()->orderBy('name')->orderBy('type')->orderBy('id')->get(),
            'types' => Validate::RECORD_TYPES,
            'nameservers' => config('cdn.powerdns.nameservers'),
        ]);
    }

    public function store(Request $request, Site $site): RedirectResponse
    {
        $record = $site->records()->create($this->validated($request, $site, null));
        $this->alignProxy($site, $record);
        Audit::log('dns.created', $record->host(), ['type' => $record->type, 'proxied' => $record->proxied]);

        return back()->with('ok', "{$record->type} record for {$record->host()} added.")->with('warn', $this->syncDns($site));
    }

    public function update(Request $request, Site $site, DnsRecord $record): RedirectResponse
    {
        $record->update($this->validated($request, $site, $record));
        $this->alignProxy($site, $record);
        Audit::log('dns.updated', $record->host(), ['type' => $record->type, 'proxied' => $record->proxied]);

        return back()->with('ok', "{$record->type} record for {$record->host()} saved.")->with('warn', $this->syncDns($site));
    }

    public function destroy(Site $site, DnsRecord $record): RedirectResponse
    {
        $record->delete();
        Audit::log('dns.deleted', $record->host(), ['type' => $record->type]);

        return back()->with('ok', "{$record->type} record for {$record->host()} deleted.")->with('warn', $this->syncDns($site));
    }

    public function sync(Site $site): RedirectResponse
    {
        $warn = $this->syncDns($site);

        return back()->with($warn ? 'warn' : 'ok', $warn ?? 'PowerDNS is up to date.');
    }

    /** The proxy switch belongs to the host name: every address record of a name follows it. */
    private function alignProxy(Site $site, DnsRecord $record): void
    {
        if (in_array($record->type, Validate::PROXIABLE, true)) {
            $site->records()->where('name', $record->name)->whereIn('type', Validate::PROXIABLE)
                ->whereKeyNot($record->id)->update(['proxied' => $record->proxied]);
        }
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Site $site, ?DnsRecord $record): array
    {
        $name = strtolower(trim((string) $request->input('name')));
        $name = rtrim($name, '.');
        if ($name === '' || $name === $site->domain) {
            $name = '@';
        } elseif (str_ends_with($name, '.'.$site->domain)) {
            $name = substr($name, 0, -strlen('.'.$site->domain));
        }
        $type = strtoupper((string) $request->input('type'));
        $content = trim((string) $request->input('content'));
        if (in_array($type, ['CNAME', 'NS', 'MX'], true)) {
            $content = rtrim(strtolower($content), '.');
        }
        $request->merge(['name' => $name, 'type' => $type, 'content' => $content]);

        $data = $request->validate([
            'name' => ['required', 'string', fn ($a, $v, $fail) => Validate::recordName($v) || $fail('Use "@", a label such as "www", or "*" for a wildcard.')],
            'type' => ['required', Rule::in(Validate::RECORD_TYPES)],
            'content' => ['required', 'string', 'max:2048', function ($a, $v, $fail) use ($type) {
                if (in_array($type, Validate::RECORD_TYPES, true) && ($error = Validate::recordContent($type, $v))) {
                    $fail($error);
                }
            }],
            'ttl' => 'required|integer|min:30|max:604800',
            'priority' => [Rule::requiredIf($type === 'MX'), 'nullable', 'integer', 'min:0', 'max:65535'],
            'comment' => 'nullable|string|max:255',
        ]);
        $data['proxied'] = $request->boolean('proxied') && in_array($type, Validate::PROXIABLE, true);
        if (! in_array($type, ['MX', 'SRV'], true)) {
            $data['priority'] = null;
        }

        $siblings = $site->records()->where('name', $name)->when($record, fn ($q) => $q->whereKeyNot($record->id))->get();
        $error = match (true) {
            $data['proxied'] && (str_contains($name, '*') || str_contains($name, '_')) => 'A wildcard or underscore name cannot be proxied.',
            $type === 'NS' && $name === '@' => 'The nameservers of the zone itself are managed by the CDN.',
            $type === 'CNAME' && $name === '@' && ! $data['proxied'] => 'A CNAME at the zone apex only works when it is proxied.',
            $type === 'CNAME' && $siblings->isNotEmpty() => 'A CNAME cannot share its name with other records.',
            $type !== 'CNAME' && $siblings->contains('type', 'CNAME') => 'This name already has a CNAME record.',
            $siblings->contains(fn ($s) => $s->type === $type && $s->content === $content) => 'This record already exists.',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['content' => $error]);
        }

        return $data;
    }
}
