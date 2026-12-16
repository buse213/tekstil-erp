<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:50'],
        ]);

        return view('audit', [
            'users' => User::orderBy('name')->get(),
            'logs' => AuditLog::with('user')
                ->when($filters['user_id'] ?? null, fn ($query, $userId) => $query->where('user_id', $userId))
                ->when($filters['search'] ?? null, fn ($query, $search) => $query->where('description', 'like', "%$search%"))
                ->latest('id')
                ->take(100)
                ->get(),
        ]);
    }
}
