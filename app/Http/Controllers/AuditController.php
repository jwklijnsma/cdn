<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function __invoke(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $logs = AuditLog::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('action', 'like', "%{$q}%")->orWhere('actor', 'like', "%{$q}%")->orWhere('subject', 'like', "%{$q}%")))
            ->orderByDesc('id')->paginate(50)->withQueryString();

        return view('audit.index', ['logs' => $logs, 'q' => $q]);
    }
}
