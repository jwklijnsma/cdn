<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Models\Site;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TlsController extends Controller
{
    public function show(Site $site): View
    {
        $site->load('records', 'certificates');
        $hosts = collect($site->proxiedHosts())->mapWithKeys(fn ($host) => [
            $host => $site->certificates->first(fn (Certificate $c) => ! $c->isExpired() && $c->covers($host)),
        ]);

        return view('sites.tls', ['site' => $site, 'hosts' => $hosts]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        $request->merge(['origin_host' => strtolower(trim((string) $request->input('origin_host'))) ?: null]);
        $data = $request->validate([
            'origin_scheme' => ['required', Rule::in(['http', 'https'])],
            'origin_port' => 'nullable|integer|min:1|max:65535',
            'origin_host' => ['nullable', 'string', 'max:253', 'regex:/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D'],
        ]);
        $data['origin_tls_verify'] = $request->boolean('origin_tls_verify');
        $data['force_https'] = $request->boolean('force_https');
        $site->update($data);
        Audit::log('site.tls', $site->domain, $data);

        return back()->with('ok', 'SSL/TLS and origin settings saved.');
    }

    public function store(Request $request, Site $site): RedirectResponse
    {
        $data = $request->validate([
            'label' => 'required|string|max:120',
            'cert_pem' => 'required|string|max:65536',
            'key_pem' => 'required|string|max:16384',
        ]);

        // Keep only real PEM blocks: this text is written to disk on every edge node.
        preg_match_all('/-----BEGIN CERTIFICATE-----[A-Za-z0-9+\/=\s]+-----END CERTIFICATE-----/', $data['cert_pem'], $blocks);
        $chain = array_map(fn ($b) => trim(preg_replace('/\s*\R\s*/', "\n", $b)), $blocks[0]);
        $leaf = $chain === [] ? false : @openssl_x509_read($chain[0]);
        if ($leaf === false) {
            throw ValidationException::withMessages(['cert_pem' => 'This is not a PEM certificate.']);
        }
        $key = @openssl_pkey_get_private($data['key_pem']);
        if ($key === false) {
            throw ValidationException::withMessages(['key_pem' => 'This is not an unencrypted PEM private key.']);
        }
        if (! openssl_x509_check_private_key($leaf, $key)) {
            throw ValidationException::withMessages(['key_pem' => 'The private key does not belong to this certificate.']);
        }
        openssl_pkey_export($key, $keyPem);

        $info = openssl_x509_parse($leaf);
        preg_match_all('/DNS:([^,\s]+)/', (string) ($info['extensions']['subjectAltName'] ?? ''), $san);
        $names = $san[1] ?: array_filter([(string) ($info['subject']['CN'] ?? '')]);
        $domains = array_values(array_unique(array_filter(array_map('strtolower', $names),
            fn ($n) => $n === $site->domain || str_ends_with($n, '.'.$site->domain))));
        if ($domains === []) {
            throw ValidationException::withMessages(['cert_pem' => "The certificate has no name under {$site->domain}."]);
        }
        if ((int) $info['validTo_time_t'] < time()) {
            throw ValidationException::withMessages(['cert_pem' => 'The certificate has expired.']);
        }

        $certificate = $site->certificates()->create([
            'label' => $data['label'],
            'cert_pem' => implode("\n", $chain)."\n",
            'key_pem' => $keyPem,
            'domains' => $domains,
            'not_after' => now()->setTimestamp((int) $info['validTo_time_t']),
            'fingerprint' => openssl_x509_fingerprint($leaf, 'sha256'),
        ]);
        Audit::log('cert.uploaded', $site->domain, ['domains' => $domains, 'fingerprint' => $certificate->fingerprint]);

        return back()->with('ok', 'Certificate stored for '.implode(', ', $domains).'.');
    }

    public function destroy(Site $site, Certificate $certificate): RedirectResponse
    {
        $certificate->delete();
        Audit::log('cert.deleted', $site->domain, ['fingerprint' => $certificate->fingerprint]);

        return back()->with('ok', 'Certificate deleted.');
    }
}
